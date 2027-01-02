<?php

namespace Tests\Feature\Files;

use App\Models\User;
use App\Services\Uploads\{LinkFile, LinkFileException};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http, Log, Storage};
use Tests\TestCase;

/** D394 (3) UPL.3: a file brought from a link; made-up addresses, nothing leaves this machine */
class LinkFileTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = "\x89PNG\r\n\x1A\nsynthetic";
    private array $dns = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->dns = ['files.example.org' => ['93.184.216.34'], 'drive.usercontent.google.com' => ['142.250.1.1'], 'inside.example.org' => ['10.0.0.5'], 'mixed.example.org' => ['93.184.216.34', '127.0.0.1']];
        $dns = &$this->dns;
        $this->app->bind(LinkFile::class, fn () => new class($dns) extends LinkFile {
            public function __construct(private array $dns) {}
            protected function addresses(string $host): array { return $this->dns[$host] ?? []; }
        });
    }

    private function get2(string $url, array $types = ['png', 'pdf'], int $max = 2): array { return app(LinkFile::class)->fetch($url, $types, $max); }
    private function refusal(string $url, array $types = ['png', 'pdf'], int $max = 2): string
    {
        try { $this->get2($url, $types, $max); } catch (LinkFileException $e) { return $e->error; }
        return 'taken';
    }

    public function test_it_connects_to_the_checked_address_and_names_the_file_by_what_it_is(): void
    {
        $seen = null;
        Http::fake(function ($request, $options) use (&$seen) { $seen = $options; return Http::response(self::PNG, 200, ['Content-Type' => 'text/html', 'Content-Disposition' => 'attachment; filename="../notes one.exe"']); });
        $file = $this->get2('https://files.example.org/x?y=1');
        $this->assertSame(['notes one.png', 'image/png', self::PNG], array_values($file));
        $this->assertSame(['files.example.org:443:93.184.216.34'], $seen['curl'][CURLOPT_RESOLVE]);
        $this->assertSame([false, ''], [$seen['allow_redirects'], $seen['proxy']]);
    }

    public function test_addresses_that_are_not_allowed_are_never_called(): void
    {
        Http::fake();
        $this->assertSame('link_https', $this->refusal('http://files.example.org/a.png'));
        $this->assertSame('link_https', $this->refusal('file:///etc/passwd'));
        foreach (['https://127.0.0.1/a', 'https://2130706433/a', 'https://0x7f.1/a', 'https://[::1]/a', 'https://localhost/a', 'https://files.example.org:8443/a', 'https://u:p@files.example.org/a',
            'https://inside.example.org/a', 'https://mixed.example.org/a', "https://files.example.org/a\r\nX: y"] as $url) $this->assertSame('link_not_allowed', $this->refusal($url), $url);
        $this->assertSame('link_unreachable', $this->refusal('https://nowhere.example.org/a.png'));
        Http::assertNothingSent();
        foreach (['10.1.2.3', '100.64.0.1', '127.0.0.1', '169.254.169.254', '172.31.0.1', '192.168.1.1', '198.18.0.1', '224.0.0.1', '255.255.255.255', '0.0.0.0', '::1', '::ffff:10.0.0.1'] as $ip) $this->assertFalse(LinkFile::isPublic($ip), $ip);
        $this->assertTrue(LinkFile::isPublic('93.184.216.34'));
    }

    public function test_every_redirect_is_checked_again(): void
    {
        Http::fake(['files.example.org/in' => Http::response('', 302, ['Location' => 'https://inside.example.org/secret']), 'files.example.org/plain' => Http::response('', 301, ['Location' => 'http://files.example.org/a.png']),
            'files.example.org/ok' => Http::response('', 307, ['Location' => '/a.png']), 'files.example.org/a.png' => Http::response(self::PNG), 'files.example.org/loop' => Http::response('', 302, ['Location' => '/loop']),
            'files.example.org/odd' => Http::response('', 302, ['Location' => 'https://files.example.org:99999999/x']),
            'files.example.org/google' => Http::response('', 302, ['Location' => 'https://accounts.google.com/v3/signin'])]);
        $this->assertSame('link_not_allowed', $this->refusal('https://files.example.org/in'));
        $this->assertSame('link_https', $this->refusal('https://files.example.org/plain'));
        $this->assertSame('a.png', $this->get2('https://files.example.org/ok')['name']);
        $this->assertSame('link_login', $this->refusal('https://files.example.org/google'));
        $this->assertSame('link_unreachable', $this->refusal('https://files.example.org/odd'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'inside') || str_starts_with($r->url(), 'http://'));
        $this->assertSame('link_unreachable', $this->refusal('https://files.example.org/loop'));
    }

    public function test_a_page_another_type_or_a_big_file_is_refused(): void
    {
        Http::fake(['*/page.csv' => Http::response(' <!doctype html><p>Sign in</p>'), '*/private' => Http::response('', 403), '*/gone' => Http::response('', 404), '*/a.gif' => Http::response('GIF89a'),
            '*/big.pdf' => Http::response('%PDF-' . str_repeat('x', 1048576)), '*/rows.csv' => Http::response("name,phone\nরাফি,1\n"), '*/book' => Http::response("PK\x03\x04[Content_Types].xml xl/workbook.xml", 200, ['Content-Disposition' => "attachment; filename*=UTF-8''%E0%A6%A4%E0%A6%BE%E0%A6%B2%E0%A6%BF%E0%A6%95%E0%A6%BE.xlsx"])]);
        $at = 'https://files.example.org/';
        $this->assertSame('link_not_file', $this->refusal($at . 'page.csv', ['csv']));
        $this->assertSame('link_login', $this->refusal($at . 'private'));
        $this->assertSame('link_unreachable', $this->refusal($at . 'gone'));
        $this->assertSame('link_type', $this->refusal($at . 'a.gif'));
        $this->assertSame('link_too_big', $this->refusal($at . 'big.pdf', ['pdf'], 1));
        $this->assertSame('big.pdf', $this->get2($at . 'big.pdf', ['pdf'], 2)['name']);
        $this->assertSame('rows.csv', $this->get2($at . 'rows.csv', ['csv', 'xlsx'])['name']);
        $this->assertSame('তালিকা.xlsx', $this->get2($at . 'book', ['csv', 'xlsx'])['name']);
    }

    public function test_a_shared_google_drive_file_is_asked_for_directly(): void
    {
        Http::fake(fn () => Http::response('%PDF-1.4', 200, ['Content-Disposition' => 'attachment; filename="plan.pdf"']));
        foreach (['https://drive.google.com/file/d/AbC_1-2/view?usp=sharing', 'https://drive.google.com/open?id=AbC_1-2', 'https://drive.google.com/uc?export=download&id=AbC_1-2'] as $url) $this->assertSame('plan.pdf', $this->get2($url)['name']);
        Http::assertSentCount(3);
        Http::assertNotSent(fn ($r) => $r->url() !== 'https://drive.usercontent.google.com/download?id=AbC_1-2&export=download&confirm=t');
    }

    public function test_any_signed_in_person_on_the_own_host_ten_times_a_minute_and_nothing_is_kept_or_logged(): void
    {
        Http::fake(fn () => Http::response(self::PNG));
        Storage::fake('private'); Storage::fake('public');
        $lines = [];
        Log::listen(function ($m) use (&$lines) { $lines[] = $m->message . json_encode($m->context); });
        [$a, $b] = [$this->makeInstitution('alpha'), $this->makeInstitution('beta')];
        $body = ['url' => 'https://files.example.org/private-name.png', 'max_mb' => 2, 'types' => ['png']];
        $this->api('POST', $this->hostOf($a), 'uploads/from-link', null, $body)->assertStatus(401);
        foreach (['admin', 'teacher', 'accountant', 'parent', 'student'] as $role) {
            $people[$role] = $this->asTenant($a, fn () => $this->makeUser($a, $role));
            $this->api('POST', $this->hostOf($a), 'uploads/from-link', $people[$role], $body)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        }
        $writer = $this->makeUser(null, 'content_writer');
        $this->api('POST', config('tenancy.central_domains')[0], 'uploads/from-link', $writer, $body)->assertOk();
        $user = $people['admin'];
        $this->api('POST', $this->hostOf($b), 'uploads/from-link', $user, $body)->assertStatus(403);
        $this->api('POST', $this->hostOf($a), 'uploads/from-link', $user, ['types' => ['exe']] + $body)->assertStatus(422)->assertJsonValidationErrors('types.0');
        $no = $this->api('POST', $this->hostOf($a), 'uploads/from-link', $user, ['url' => 'https://inside.example.org/private-name.png'] + $body)->assertStatus(422)->assertJsonPath('error', 'link_not_allowed');
        $this->assertStringNotContainsString('inside', $no->getContent());
        for ($i = 0; $i < 12; $i++) $last = $this->api('POST', $this->hostOf($a), 'uploads/from-link', $user, $body);
        $last->assertStatus(429);
        foreach (['private', 'public'] as $disk) foreach (Storage::disk($disk)->allFiles() as $f) $this->assertStringNotContainsString('synthetic', (string) Storage::disk($disk)->get($f), $f);
        $this->assertStringNotContainsString('private-name', implode("\n", $lines));
    }
}
