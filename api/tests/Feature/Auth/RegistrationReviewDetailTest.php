<?php
namespace Tests\Feature\Auth;

use App\Models\Institution;
use App\Services\Auth\ActivationDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D266 follow-up: the Super Admin's institution page shows a public self-registration's review state, so the page can offer
// "approve" / "reject"; only after the mobile is verified can it be approved. Other institutions carry registration = null.
class RegistrationReviewDetailTest extends TestCase
{
    use RefreshDatabase;
    private const CENTRAL = 'admin.schoolapp.com';
    private ActivationDelivery $delivery;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth_policy.activation.public_signup_enabled' => true]);
        $this->delivery = new class extends ActivationDelivery {
            public array $messages = [];
            public function available(): bool { return true; }
            public function deliver(string $channel, string $contact, string $code, array $tracking): bool
            {
                $this->messages[] = compact('channel', 'contact', 'code', 'tracking');
                return true;
            }
        };
        app()->instance(ActivationDelivery::class, $this->delivery);
    }

    private function signup(string $slug): array
    {
        return $this->api('POST', self::CENTRAL, 'public/institutions', null, ['name' => 'Review fixture', 'slug' => $slug, 'institution_type' => 'school',
            'principal' => ['name' => 'Principal fixture', 'contact' => ['channel' => 'phone', 'value' => '+8801712345679'],
                'password' => 'Private-secret-42', 'password_confirmation' => 'Private-secret-42']])->assertCreated()->json('data');
    }

    public function test_public_signup_shows_its_review_state_from_pending_to_approved(): void
    {
        $state = $this->signup('review-school'); $id = $state['institution_id'];
        $super = $this->makeUser(null, 'super_admin');
        $detail = fn () => $this->api('GET', self::CENTRAL, "super/institutions/$id", $super)->assertOk()->json('data.registration');

        $this->assertSame(['review_status' => 'pending', 'contact_verified' => false], $detail());
        $this->api('POST', self::CENTRAL, "public/institutions/$id/verify", null,
            ['public_id' => $state['public_id'], 'code' => $this->delivery->messages[0]['code']])->assertOk();
        $this->assertSame(['review_status' => 'pending', 'contact_verified' => true], $detail());

        $this->api('POST', self::CENTRAL, "super/institutions/$id/approve-registration", $super, ['decision' => 'approve'])->assertOk();
        $this->assertSame(['review_status' => 'approved', 'contact_verified' => false], $detail());   // the request is consumed now
        $this->assertSame('active', Institution::findOrFail($id)->status);
    }

    public function test_rejection_shows_as_rejected_and_the_detail_never_carries_the_code_or_password(): void
    {
        $state = $this->signup('review-reject'); $id = $state['institution_id'];
        $super = $this->makeUser(null, 'super_admin');
        $this->api('POST', self::CENTRAL, "super/institutions/$id/approve-registration", $super, ['decision' => 'reject', 'reason' => 'Fixture reason'])->assertOk();
        $body = $this->api('GET', self::CENTRAL, "super/institutions/$id", $super)->assertOk();
        $this->assertSame('rejected', $body->json('data.registration.review_status'));
        $this->assertStringNotContainsString($this->delivery->messages[0]['code'], $body->getContent());
        $this->assertStringNotContainsString('Private-secret-42', $body->getContent());
    }

    public function test_an_institution_without_a_public_registration_has_none(): void
    {
        $i = $this->makeInstitution('plain-school');
        $super = $this->makeUser(null, 'super_admin');
        $this->api('GET', self::CENTRAL, "super/institutions/{$i->id}", $super)->assertOk()->assertJsonPath('data.registration', null);
    }
}
