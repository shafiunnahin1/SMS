<?php

namespace Tests\Feature\Guides;

use App\Models\PageGuide;
use Database\Seeders\{CashBookGuideSeeder, PageGuideSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D360 MENU.3: every fees and accounts page guide says what the page is for, how to use it and how to print it, and the
// refresher brings an old (not Super-Admin-edited) text up to date once
class MenuGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_fees_and_accounts_guides_have_purpose_use_and_print(): void
    {
        $texts = PageGuideSeeder::texts();
        foreach (array_diff(CashBookGuideSeeder::PAGES, ['admin/fees/cashbook', 'accountant/cashbook']) as $key) {
            $bn = $texts[$key]['steps_bn'];
            $en = $texts[$key]['steps_en'];
            $this->assertGreaterThanOrEqual(5, count($bn), $key);
            $this->assertCount(count($bn), $en, $key);
            if ($key !== 'admin/accounting/vouchers') $this->assertStringStartsWith('কী কাজে:', $bn[0], $key);
            $this->assertStringStartsWith('প্রিন্ট:', end($bn), $key);
            $this->assertStringStartsWith('Print:', end($en), $key);
        }
    }

    public function test_the_refresher_updates_an_old_text_once_and_leaves_an_edited_one(): void
    {
        PageGuide::create(['page_key' => 'admin/fees/receipts', 'version' => 1, 'updated_by' => null, 'title_bn' => 'রসিদ', 'title_en' => 'Receipts',
            'steps_bn' => 'old', 'steps_en' => 'old', 'mistakes_bn' => 'old', 'mistakes_en' => 'old']);
        $editor = $this->makeUser(null, 'super_admin');
        PageGuide::create(['page_key' => 'admin/expenses', 'version' => 1, 'updated_by' => $editor->id, 'title_bn' => 'আয়-ব্যয়', 'title_en' => 'Expenses',
            'steps_bn' => 'edited', 'steps_en' => 'edited', 'mistakes_bn' => 'x', 'mistakes_en' => 'x']);
        $this->seed(CashBookGuideSeeder::class);
        $r = PageGuide::where('page_key', 'admin/fees/receipts')->first();
        $this->assertSame(2, $r->version);
        $this->assertStringContainsString('প্রিন্ট:', $r->steps_bn);
        $this->seed(CashBookGuideSeeder::class);
        $this->assertSame(2, PageGuide::where('page_key', 'admin/fees/receipts')->first()->version);
        $this->assertSame('edited', PageGuide::where('page_key', 'admin/expenses')->first()->steps_bn);
    }
}
