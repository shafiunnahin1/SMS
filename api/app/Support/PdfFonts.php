<?php

namespace App\Support;

// D252 FNT.1: the project's font pair inside every server PDF - SolaimanLipi (Bangla) and Tinos (English), embedded as data: URLs so
// Chromium needs no network and no installed font (resources/fonts, licences beside the files)
class PdfFonts
{
    public const STACK = "'SolaimanLipi', 'Tinos', 'Noto Sans Arabic', 'Times New Roman', serif";
    private static ?string $css = null;

    public static function css(): string
    {
        if (self::$css !== null) return self::$css;
        $dir = resource_path('fonts');
        $face = fn (string $family, string $file, string $format, string $weight, string $style, string $range = '') =>
            "@font-face{font-family:'$family';src:url(data:font/$format;base64," . base64_encode(file_get_contents("$dir/$file")) . ") format('"
            . ($format === 'ttf' ? 'truetype' : $format) . "');font-weight:$weight;font-style:$style;" . ($range ? "unicode-range:$range;" : '') . '}';
        return self::$css = $face('SolaimanLipi', 'SolaimanLipi.ttf', 'ttf', '100 500', 'normal', 'U+0964-0965,U+0980-09FE,U+200C-200D,U+25CC')
            . $face('SolaimanLipi', 'SolaimanLipi-Bold.ttf', 'ttf', '600 900', 'normal', 'U+0964-0965,U+0980-09FE,U+200C-200D,U+25CC')
            . $face('Tinos', 'tinos-latin-400-normal.woff2', 'woff2', '400', 'normal')
            . $face('Tinos', 'tinos-latin-400-italic.woff2', 'woff2', '400', 'italic')
            . $face('Tinos', 'tinos-latin-700-normal.woff2', 'woff2', '500 900', 'normal')
            . $face('Tinos', 'tinos-latin-700-italic.woff2', 'woff2', '500 900', 'italic');
    }
}
