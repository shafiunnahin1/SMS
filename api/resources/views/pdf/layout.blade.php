<!doctype html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
<meta charset="utf-8">
<style>
  {!! \App\Support\PdfFonts::css() !!}
  body { font-family: {!! \App\Support\PdfFonts::STACK !!}; font-size: 12px; margin: 0; }
  @if (empty($bare))
  .pdf-header { border-bottom: 3px solid {{ $theme['primary_color'] }}; padding-bottom: 6px; margin-bottom: 12px; }
  .pdf-header h1 { font-size: 16px; margin: 0; }
  .pdf-header .alt-name { font-size: 13px; margin: 2px 0 0; }   /* D214 MAD.3 */
  @endif
</style>
</head>
<body>
  @if (empty($bare)){{-- D301: a page that draws its own header per copy (fee receipt) --}}
  <div class="pdf-header">
    @if (!empty($logo))<img src="{{ $logo }}" height="40" alt="">@endif
    <h1>{{ $issued['name'] ?? $institution?->name }}{{-- CONT.1: a paper issued before a rename keeps its names --}}</h1>
    @if ($altInst = isset($issued) ? $issued['alt'] : \App\Support\AltName::institution())<div class="alt-name" dir="{{ \App\Support\AltName::dir() }}">{{ $altInst }}</div>@endif
  </div>
  @endif
  @yield('content')
  {{ $body ?? '' }}
</body>
</html>
