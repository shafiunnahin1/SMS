<?php
namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** D293 IMG.1: signed private links (photos, attachments) reach Laravel and are checked there; nginx sends /storage/ to Laravel when no public file matches. */
class PrivateFileLinkTest extends TestCase
{
    public function test_a_signed_private_link_is_served_and_a_tampered_or_expired_one_is_refused(): void
    {
        Storage::fake('private');
        Storage::disk('private')->put('institutions/1/users/2/avatar-x.jpg', 'PHOTO');
        $url = URL::temporarySignedRoute('storage.private', now()->addMinutes(5), ['path' => 'institutions/1/users/2/avatar-x.jpg'], false);
        $this->assertStringStartsWith('/storage/', $url);
        $this->get($url)->assertOk();
        $this->assertSame('PHOTO', $this->get($url)->streamedContent());
        $this->get(str_replace('avatar-x', 'avatar-y', $url))->assertForbidden();
        $this->get('/storage/institutions/1/users/2/avatar-x.jpg')->assertForbidden();
        $this->travel(6)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_nginx_sends_storage_links_to_laravel_before_the_static_file_rule(): void
    {
        $conf = file_get_contents(dirname(base_path()).'/infra/nginx.conf');
        $storage = strpos($conf, 'location ^~ /storage/ {');
        $static = strpos($conf, 'location ~* \.(js|css|png|jpg');
        $this->assertNotFalse($storage);
        $this->assertNotFalse($static);
        $this->assertLessThan($static, $storage);
        $block = substr($conf, $storage, strpos($conf, '}', $storage) - $storage);
        $this->assertStringContainsString('try_files $uri @laravel;', $block);
        $this->assertMatchesRegularExpression('/location @laravel \{\s*include \/etc\/nginx\/snippets\/laravel-fastcgi\.conf;\s*\}/', $conf);

        // the compose file no longer answers every /storage/ link from the public disk alone
        $compose = file_get_contents(dirname(base_path()).'/docker-compose.prod.yml');
        $this->assertStringNotContainsString('alias /var/www/api/storage/app/public/', $compose);
        $this->assertStringContainsString('ln -sfn /var/www/api/storage/app/public /var/www/api/public/storage', $compose);
    }
}
