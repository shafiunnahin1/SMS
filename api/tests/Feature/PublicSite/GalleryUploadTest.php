<?php

namespace Tests\Feature\PublicSite;

use App\Models\{GalleryAlbum, GalleryItem, Institution, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// D364 GAL.1: photos are re-encoded (EXIF/GPS removed), shrunk and named by UUID; the type, size and album limits; a hidden album is
// not public; a deleted photo's files are gone; another institution's album is 404. Synthetic data only.
class GalleryUploadTest extends TestCase
{
    use RefreshDatabase;

    private function site(string $slug): array
    {
        Storage::fake('public');
        $i = $this->makeInstitution($slug);
        $i->forceFill(['settings' => ['public_site' => ['enabled' => true]], 'enabled_modules' => ['public_site' => true]])->save();
        return [$i->fresh(), $this->hostOf($i), $this->makeUser($i, 'admin')];
    }

    private function album(string $host, User $admin, array $data = ['title' => 'Sports day']): int
    {
        return $this->api('POST', $host, 'admin/site/albums', $admin, $data)->assertCreated()->json('data.id');
    }

    /** a JPEG carrying an EXIF block with a marker text, as a phone photo carries its place */
    private function photo(int $w = 2000, int $h = 1000): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start(); imagejpeg($im); $jpg = ob_get_clean(); imagedestroy($im);
        $exif = "Exif\0\0GPS-SECRET-PLACE";
        return UploadedFile::fake()->createWithContent('IMG_0001.jpg', substr($jpg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpg, 2) . 'APPENDED');
    }

    public function test_photo_is_reencoded_shrunk_and_named_by_uuid(): void
    {
        [$i, $host, $admin] = $this->site('gal-a');
        $id = $this->album($host, $admin);
        $this->assertStringContainsString('GPS-SECRET-PLACE', $this->photo()->get());
        $r = $this->api('POST', $host, "admin/site/albums/{$id}/items", $admin, ['photo' => $this->photo(), 'caption' => 'Race'])->assertCreated()->assertJsonPath('data.caption', 'Race');
        $path = Tenancy::as($i, fn () => GalleryItem::firstOrFail()->file_path);
        $this->assertMatchesRegularExpression("#^institutions/{$i->id}/site/gallery/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\.jpg$#", $path);
        $this->assertStringNotContainsString('IMG_0001', $r->getContent());
        $full = Storage::disk('public')->get($path); $thumb = Storage::disk('public')->get(str_replace('.jpg', '-thumb.jpg', $path));
        foreach ([$full, $thumb] as $b) { $this->assertStringNotContainsString('GPS-SECRET', $b); $this->assertStringNotContainsString('APPENDED', $b); }
        $this->assertSame([1600, 800], array_slice(getimagesizefromstring($full), 0, 2));
        $this->assertSame([400, 200], array_slice(getimagesizefromstring($thumb), 0, 2));
    }

    public function test_wrong_type_size_and_a_full_album_are_refused(): void
    {
        [$i, $host, $admin] = $this->site('gal-b');
        $id = $this->album($host, $admin);
        $url = "admin/site/albums/{$id}/items";
        $this->api('POST', $host, 'admin/site/albums', $admin, ['title' => ''])->assertStatus(422);
        $this->api('POST', $host, $url, $admin, [])->assertStatus(422);
        $this->api('POST', $host, $url, $admin, ['photo' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;')])->assertStatus(422);
        $this->api('POST', $host, $url, $admin, ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertStatus(422);
        $this->api('POST', $host, $url, $admin, ['photo' => UploadedFile::fake()->image('big.jpg')->size(3073)])->assertStatus(422)->assertJsonValidationErrors('photo');
        Tenancy::as($i, function () use ($id) { foreach (range(1, 199) as $n) GalleryItem::create(['album_id' => $id, 'file_path' => "x/{$n}.jpg", 'sort_order' => $n]); });
        $this->api('POST', $host, $url, $admin, ['photo' => $this->photo(50, 50)])->assertCreated();
        $before = count(Storage::disk('public')->allFiles());
        $this->api('POST', $host, $url, $admin, ['photo' => $this->photo(50, 50)])->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->assertCount($before, Storage::disk('public')->allFiles(), 'a refused photo leaves no file');
    }

    public function test_only_public_albums_with_photos_are_public(): void
    {
        [$i, $host, $admin] = $this->site('gal-c');
        $open = $this->album($host, $admin); $empty = $this->album($host, $admin, ['title' => 'Empty']); $hidden = $this->album($host, $admin, ['title' => 'Hidden', 'is_public' => false]);
        foreach ([$open, $open, $hidden] as $a) $this->api('POST', $host, "admin/site/albums/{$a}/items", $admin, ['photo' => $this->photo(80, 60), 'caption' => "c{$a}"])->assertCreated();
        $r = $this->api('GET', $host, 'public/gallery')->assertOk()->assertJsonCount(1, 'data.albums')->assertJsonPath('data.albums.0.id', $open)->assertJsonPath('data.albums.0.count', 2)->assertJsonCount(2, 'data.latest');
        $this->assertSame(['id', 'title', 'description', 'count', 'cover_url'], array_keys($r->json('data.albums.0')));
        $this->api('GET', $host, "public/gallery/{$open}")->assertOk()->assertJsonCount(2, 'data.items');
        $this->api('GET', $host, "public/gallery/{$hidden}")->assertNotFound();
        $this->api('PUT', $host, "admin/site/albums/{$open}", $admin, ['is_public' => false])->assertOk();
        $this->api('GET', $host, 'public/gallery')->assertJsonCount(0, 'data.albums')->assertJsonCount(0, 'data.latest');
        $this->api('PUT', $host, "admin/site/albums/{$open}", $admin, ['is_public' => true])->assertOk();
        $i->forceFill(['settings' => ['public_site' => ['enabled' => false]]])->save();
        $this->api('GET', $host, 'public/gallery')->assertNotFound();
        $this->api('GET', $host, "public/gallery/{$open}")->assertNotFound();
    }

    public function test_caption_order_and_deleting_removes_the_files(): void
    {
        [$i, $host, $admin] = $this->site('gal-d');
        $id = $this->album($host, $admin); $other = $this->album($host, $admin, ['title' => 'Second']);
        $items = array_map(fn () => $this->api('POST', $host, "admin/site/albums/{$id}/items", $admin, ['photo' => $this->photo(60, 60)])->json('data.id'), range(1, 3));
        $this->assertCount(6, Storage::disk('public')->allFiles());
        $this->api('PUT', $host, "admin/site/album-items/{$items[0]}", $admin, ['caption' => 'First'])->assertOk()->assertJsonPath('data.caption', 'First');
        $this->api('PUT', $host, "admin/site/albums/{$id}/items/order", $admin, ['ids' => array_reverse($items)])->assertOk();
        $this->assertSame(array_reverse($items), array_column($this->api('GET', $host, "public/gallery/{$id}")->json('data.items'), 'id'));
        $this->assertSame([$other, $id], array_column($this->api('GET', $host, 'admin/site/albums', $admin)->json('data'), 'id'), 'a new album comes first');
        $this->api('PUT', $host, 'admin/site/albums/order', $admin, ['ids' => [$id, $other]])->assertOk()->assertJsonPath('data.0.id', $id);
        $this->api('DELETE', $host, "admin/site/album-items/{$items[1]}", $admin)->assertOk();
        $this->assertCount(4, Storage::disk('public')->allFiles());
        $this->api('DELETE', $host, "admin/site/albums/{$id}", $admin)->assertOk();
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([0, 1], Tenancy::as($i, fn () => [GalleryItem::count(), GalleryAlbum::count()]));
    }

    public function test_other_institution_and_other_roles_are_kept_out(): void
    {
        [, $host, $admin] = $this->site('gal-e');
        $id = $this->album($host, $admin);
        $item = $this->api('POST', $host, "admin/site/albums/{$id}/items", $admin, ['photo' => $this->photo(60, 60)])->json('data.id');
        $files = Storage::disk('public')->allFiles();
        $o = $this->makeInstitution('gal-f');
        $o->forceFill(['settings' => ['public_site' => ['enabled' => true]], 'enabled_modules' => ['public_site' => true]])->save();
        $oh = $this->hostOf($o); $oa = $this->makeUser($o, 'admin');
        $this->api('GET', $oh, "public/gallery/{$id}")->assertNotFound();
        $this->api('GET', $oh, 'public/gallery')->assertJsonCount(0, 'data.albums');
        $this->api('PUT', $oh, "admin/site/albums/{$id}", $oa, ['title' => 'x'])->assertNotFound();
        $this->api('POST', $oh, "admin/site/albums/{$id}/items", $oa, ['photo' => $this->photo(60, 60)])->assertNotFound();
        $this->api('PUT', $oh, "admin/site/album-items/{$item}", $oa, ['caption' => 'x'])->assertNotFound();
        $this->api('DELETE', $oh, "admin/site/album-items/{$item}", $oa)->assertNotFound();
        $this->api('DELETE', $oh, "admin/site/albums/{$id}", $oa)->assertNotFound();
        $this->assertSame($files, Storage::disk('public')->allFiles());
        $this->api('GET', $host, 'admin/site/albums')->assertUnauthorized();
        $this->api('GET', $host, 'admin/site/albums', $this->makeUser(Institution::where('slug', 'gal-e')->first(), 'teacher'))->assertForbidden();
    }
}
