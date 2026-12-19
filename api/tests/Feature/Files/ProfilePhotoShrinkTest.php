<?php

namespace Tests\Feature\Files;

use App\Models\{Batch, Program, Student};
use App\Support\{ProfilePhoto, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Queue, Storage};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// D355 (PHOTO.2): every profile photo is saved by the server as JPEG, at most 1024 px on its longest side and at most 300 KB;
// a photo up to 10 MB is accepted and shrunk without asking the person to resize it.
class ProfilePhotoShrinkTest extends TestCase
{
    use RefreshDatabase;

    /** A noisy picture (noise does not compress, so the file is large) */
    private function bigPhoto(string $name, int $w, int $h, bool $png = false): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        mt_srand(7);
        for ($y = 0; $y < $h; $y += 2) for ($x = 0; $x < $w; $x += 2) {
            imagefilledrectangle($im, $x, $y, $x + 1, $y + 1, imagecolorallocate($im, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
        $path = tempnam(sys_get_temp_dir(), 'pp');
        $png ? imagepng($im, $path) : imagejpeg($im, $path, 98);
        imagedestroy($im);
        return new UploadedFile($path, $name, $png ? 'image/png' : 'image/jpeg', null, true);
    }

    private function assertShrunk(string $bytes): void
    {
        $this->assertLessThanOrEqual(ProfilePhoto::MAX_BYTES, strlen($bytes));
        $info = getimagesizefromstring($bytes);
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertLessThanOrEqual(ProfilePhoto::MAX_SIDE, max($info[0], $info[1]));
    }

    public function test_a_large_photo_becomes_a_jpeg_of_at_most_300_kb_and_1024_px_keeping_its_shape(): void
    {
        $file = $this->bigPhoto('big.jpg', 2400, 1600);
        $this->assertGreaterThan(2 * 1024 * 1024, $file->getSize(), 'the sample is larger than the old 2 MB limit');
        $bytes = ProfilePhoto::jpeg($file, 'photo');
        $this->assertShrunk($bytes);
        [$w, $h] = getimagesizefromstring($bytes);
        $this->assertSame([1024, 683], [$w, $h]);
    }

    public function test_transparent_parts_become_white_and_a_small_photo_is_not_enlarged(): void
    {
        $im = imagecreatetruecolor(100, 80);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        $path = tempnam(sys_get_temp_dir(), 'pp');
        imagepng($im, $path);
        imagedestroy($im);
        $bytes = ProfilePhoto::jpeg(new UploadedFile($path, 'a.png', 'image/png', null, true), 'photo');
        $out = imagecreatefromstring($bytes);
        $this->assertSame([100, 80], [imagesx($out), imagesy($out)]);
        $rgb = imagecolorat($out, 50, 40);
        $this->assertGreaterThan(245, min(($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255), 'white, not black');
    }

    public function test_a_file_that_is_not_a_picture_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        ProfilePhoto::jpeg(UploadedFile::fake()->createWithContent('x.jpg', 'not a picture'), 'photo');
    }

    public function test_a_student_photo_above_the_old_limit_is_accepted_and_saved_shrunk(): void
    {
        Queue::fake();
        Storage::fake('private');
        $i = $this->makeInstitution('shrink', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $batch = Tenancy::as($i, fn () => Batch::create(['program_id' => Program::create(['name' => 'P'])->id, 'name' => 'A']));
        $sid = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'P', 'guardian_phone' => '01711115556',
            'batch_id' => $batch->id, 'photo' => $this->bigPhoto('big.png', 1500, 1500, true)])->assertCreated()->json('data.id');
        $photo = Tenancy::as($i, fn () => Student::find($sid))->photo;
        $this->assertStringEndsWith('.jpg', $photo);
        $this->assertShrunk(Storage::disk('private')->get($photo));
    }

    public function test_the_own_profile_photo_is_saved_shrunk(): void
    {
        Storage::fake('private');
        $i = $this->makeInstitution('shrink2', 'school');
        $teacher = $this->makeUser($i, 'teacher');
        $this->api('PUT', $this->hostOf($i), 'profile', $teacher, ['avatar' => $this->bigPhoto('me.jpg', 1600, 1200)])->assertOk();
        $avatar = $teacher->refresh()->avatar;
        $this->assertNotNull($avatar);
        $this->assertStringEndsWith('.jpg', $avatar);
        $this->assertShrunk(Storage::disk('private')->get($avatar));
    }
}
