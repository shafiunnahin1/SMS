<?php

namespace Tests\Feature\Mobile;

use App\Models\AuditLog;
use App\Models\MobileDevice;
use App\Support\Tenancy;

// D273 RM.1 (mobile-app.md sections 3, 16): own phones, admin over the institution's phones, revocation, the push token
class MobileDeviceTest extends MobileTestCase
{
    public function test_the_list_shows_own_phones_and_never_a_token_or_push_token(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'teacher', ['email' => 't@d.test']);
        $host = $this->hostOf($i);
        $a = $this->phoneToken($i, 't@d.test', self::UUID_A);
        $this->phoneToken($i, 't@d.test', self::UUID_B);
        $this->mobile('PUT', $host, 'devices/current/push-token', $a, ['push_token' => 'fcm-registration-token'])->assertOk();

        $res = $this->mobile('GET', $host, 'devices', $a)->assertOk()->assertJsonCount(2, 'data');
        $this->assertStringNotContainsString('fcm-registration-token', $res->getContent());
        $this->assertStringNotContainsString($a, $res->getContent());
        $this->assertEqualsCanonicalizing([true, false], array_column($res->json('data'), 'is_current'));
        $this->assertEqualsCanonicalizing([true, false], array_column($res->json('data'), 'has_push_token'));
    }

    public function test_only_an_admin_may_list_or_revoke_another_users_phones(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $teacher = $this->user($i, 'teacher', ['email' => 't@d.test']);
        $this->user($i, 'accountant', ['email' => 'c@d.test']);
        $this->user($i, 'admin', ['email' => 'a@d.test']);
        $host = $this->hostOf($i);
        $t = $this->phoneToken($i, 't@d.test', self::UUID_A);
        $c = $this->phoneToken($i, 'c@d.test', self::UUID_B);
        $adm = $this->phoneToken($i, 'a@d.test', '8b3c4d5e-6f7a-4b8c-9d0e-2f3a4b5c6d7e');
        $teacherPhone = Tenancy::as($i, fn () => MobileDevice::where('user_id', $teacher->id)->sole());

        $this->mobile('GET', $host, 'devices?user_id=' . $teacher->id, $c)->assertForbidden();
        $this->mobile('POST', $host, "devices/{$teacherPhone->id}/revoke", $c)->assertForbidden();
        $this->mobile('GET', $host, 'devices?user_id=' . $teacher->id, $adm)->assertOk()->assertJsonCount(1, 'data');
        $this->mobile('POST', $host, "devices/{$teacherPhone->id}/revoke", $adm)->assertOk()->assertJsonPath('data.id', $teacherPhone->id);
        $this->mobile('GET', $host, 'devices', $t)->assertUnauthorized()->assertJsonPath('error', 'device_revoked');
    }

    public function test_a_revoked_phone_is_told_so_keeps_its_row_and_cannot_sign_in_again(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $teacher = $this->user($i, 'teacher', ['email' => 't@d.test']);
        $host = $this->hostOf($i);
        $lost = $this->phoneToken($i, 't@d.test', self::UUID_A);
        $mine = $this->phoneToken($i, 't@d.test', self::UUID_B);
        $this->mobile('PUT', $host, 'devices/current/push-token', $lost, ['push_token' => 'fcm-lost'])->assertOk();
        $lostRow = Tenancy::as($i, fn () => MobileDevice::where('device_uuid', self::UUID_A)->sole());

        $this->mobile('POST', $host, "devices/{$lostRow->id}/revoke", $mine)->assertOk();
        $this->mobile('GET', $host, 'devices', $lost)->assertUnauthorized()->assertJsonPath('error', 'device_revoked');
        $this->mobile('GET', $host, 'devices', $mine)->assertOk();   // the other phone keeps working

        $row = Tenancy::as($i, fn () => MobileDevice::find($lostRow->id));
        $this->assertNotNull($row->revoked_at);
        $this->assertEquals($teacher->id, $row->revoked_by);
        $this->assertNull($row->push_token);
        $this->assertSame(1, Tenancy::as($i, fn () => AuditLog::where('action', 'mobile_device.revoked')->count()));
        $this->mobileLogin($host, 't@d.test', self::UUID_A)->assertUnauthorized()->assertJsonPath('error', 'device_revoked');
        $this->mobileLogin($host, 't@d.test', '9c4d5e6f-7a8b-4c9d-8e0f-3a4b5c6d7e8f')->assertOk();   // the wiped app starts again with a new id
    }

    public function test_another_institutions_phone_is_404(): void
    {
        $a = $this->makeInstitution('dhanmondi');
        $b = $this->makeInstitution('mirpur');
        $this->user($a, 'admin', ['email' => 'a@d.test']);
        $this->user($b, 'teacher', ['email' => 't@m.test']);
        $adm = $this->phoneToken($a, 'a@d.test', self::UUID_A);
        $this->phoneToken($b, 't@m.test', self::UUID_B);
        $theirs = Tenancy::as($b, fn () => MobileDevice::sole());

        $this->mobile('POST', $this->hostOf($a), "devices/{$theirs->id}/revoke", $adm)->assertNotFound();
        $this->mobile('GET', $this->hostOf($a), 'devices?user_id=' . $theirs->user_id, $adm)->assertOk()->assertJsonCount(0, 'data');
        $this->assertNull(Tenancy::as($b, fn () => MobileDevice::find($theirs->id))->revoked_at);
    }

    public function test_the_push_token_is_set_and_cleared_for_the_current_phone_only(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'parent', ['email' => 'p@d.test']);
        $host = $this->hostOf($i);
        $a = $this->phoneToken($i, 'p@d.test', self::UUID_A);
        $this->phoneToken($i, 'p@d.test', self::UUID_B);

        $this->mobile('PUT', $host, 'devices/current/push-token', $a, ['push_token' => 'fcm-a'])->assertOk()->assertJsonPath('data.has_push_token', true);
        $rows = Tenancy::as($i, fn () => MobileDevice::orderBy('id')->get());
        $this->assertSame(['fcm-a', null], $rows->pluck('push_token')->all());
        $this->mobile('PUT', $host, 'devices/current/push-token', $a, ['push_token' => null])->assertOk()->assertJsonPath('data.has_push_token', false);
        $this->mobile('PUT', $host, 'devices/current/push-token', $a, [])->assertUnprocessable();
    }

    public function test_every_role_that_the_app_serves_can_sign_in_and_see_its_phones(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        foreach (['admin', 'accountant', 'teacher', 'parent', 'student', 'institution_staff'] as $n => $role) {
            $this->user($i, $role, ['email' => "{$role}@d.test", 'must_change_password' => false]);
            $token = $this->phoneToken($i, "{$role}@d.test", sprintf('%08d-0000-4000-8000-000000000000', $n + 1));
            $this->mobile('GET', $this->hostOf($i), 'devices', $token)->assertOk()->assertJsonCount(1, 'data');
        }
    }
}
