<?php

namespace Tests\Feature\Guides;

use App\Models\PageGuide;
use Database\Seeders\CashBookGuideSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D357 (7): the cash book guide is refreshed once, and a Super Admin's own text is kept
class CashBookGuideSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_default_text_is_refreshed_once_and_an_edited_text_is_kept(): void
    {
        $old = ['title_bn' => 'ক্যাশবুক', 'title_en' => 'Cash book', 'steps_bn' => 'old', 'steps_en' => 'old', 'mistakes_bn' => 'x', 'mistakes_en' => 'x'];
        PageGuide::create(['page_key' => 'admin/fees/cashbook', 'version' => 1, 'updated_by' => null] + $old);
        $editor = $this->makeUser(null, 'super_admin');
        PageGuide::create(['page_key' => 'accountant/cashbook', 'version' => 3, 'updated_by' => $editor->id] + $old);

        $this->seed(CashBookGuideSeeder::class);
        $this->seed(CashBookGuideSeeder::class);   // again: nothing more changes

        $admin = PageGuide::where('page_key', 'admin/fees/cashbook')->first();
        $this->assertSame(2, $admin->version);
        $this->assertStringContainsString('ব্যাংকে জমা', $admin->steps_bn);
        $this->assertStringContainsString('Undo', $admin->steps_en);
        $this->assertSame(['old', 3], [PageGuide::where('page_key', 'accountant/cashbook')->value('steps_bn'), PageGuide::where('page_key', 'accountant/cashbook')->value('version')]);
    }
}
