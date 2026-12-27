<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D385 (8) SOFT.1: the ready-made theme `soft-grey` on a running site; only when it is missing, and no other theme changes. A new
// database has no theme yet: there ThemePresetSeeder writes it with the others.
return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('theme_presets')->exists() || DB::table('theme_presets')->where('key', 'soft-grey')->exists()) return;
        DB::table('theme_presets')->insert(['key' => 'soft-grey', 'name' => 'Soft Grey', 'layout_key' => 'sidebar-classic', 'ui_pack' => 'classic',
            'primary_color' => '#C2410C', 'secondary_color' => '#475569', 'accent_color' => '#EA580C', 'theme_mode' => 'light', 'tokens' => json_encode(['radius' => 'lg', 'card_style' => 'soft']),
            'is_premium' => false, 'is_active' => true, 'sort_order' => (int) DB::table('theme_presets')->max('sort_order') + 1, 'created_at' => now()]);
    }

    // the theme stays: an institution may be using it
    public function down(): void {}
};
