<?php
namespace Tests\Feature;

use App\Support\PdfFonts;
use Tests\TestCase;

// D252 FNT.1: every server PDF carries the project font pair, embedded (no network, no installed font needed)
class PdfFontsTest extends TestCase
{
    public function test_the_pdf_layout_embeds_solaimanlipi_and_tinos_and_uses_them_first(): void
    {
        $css = PdfFonts::css();
        $this->assertSame(2, substr_count($css, "font-family:'SolaimanLipi';src:url(data:font/ttf;base64,"));   // regular and bold
        $this->assertSame(4, substr_count($css, "font-family:'Tinos';src:url(data:font/woff2;base64,"));
        $this->assertStringContainsString('unicode-range:U+0964-0965,U+0980-09FE', $css);
        $this->assertStringNotContainsString('http', $css);
        $html = view('pdf.layout', ['locale' => 'bn', 'dir' => 'ltr', 'theme' => ['primary_color' => '#185FA5'], 'institution' => null, 'body' => 'বাংলা'])->render();
        $this->assertStringContainsString("font-family: 'SolaimanLipi', 'Tinos'", $html);
        $this->assertStringContainsString("font-family:'SolaimanLipi';src:url(data:", $html);
        foreach (['SolaimanLipi.ttf', 'SolaimanLipi-Bold.ttf', 'SolaimanLipi-Bold-LICENSE.txt', 'SolaimanLipi-LICENSE.md', 'Tinos-LICENSE.txt'] as $f) $this->assertFileExists(resource_path("fonts/$f"));
    }

    public function test_the_omr_sheet_default_font_is_the_project_pair(): void
    {
        $this->assertStringStartsWith("'SolaimanLipi', 'Tinos'", \App\Services\QuestionBank\QbOmrFormService::FONTS['default']);
    }
}
