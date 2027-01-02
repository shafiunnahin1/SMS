@extends('pdf.layout', ['bare' => true])

{{-- Money receipt (Step 4.4; layout D301/D302 after the owner's sample): A4 landscape split into two full A5 halves (D303), colour or black-and-white (?print=bw), two copies side by side (office / student) with a
     cut line; headless Chromium (D50); the institution's logo + colour, the QR = primaryUrl() --}}
@section('content')
{{-- D325 RCT.1: after the owner's sample invoice - logo top left beside the institution's name, address and phone, the QR on the right;
     student, class, roll, receipt no and date; a ruled table (no, item, amount); total, discount, paid, balance, next due date; signature;
     the footer line from general settings. One A5 portrait copy by default; "with office copy" = one A4 landscape page, two A5 halves. --}}
@php
  // D328 RCT.5: the owner's receipt design (owner/receipt-design-D328.html) - top rule, logo, large name, address, phones / email,
  // the QR; a light title band with a left accent; student, receipt no, date, class, roll; the fee table; amount in words beside
  // total / paid / due; payment method and collector; two signatures; one footer line (name · slogan). Full page height. The whole
  // receipt in the user's language: labels, digits, dates, words, address and slogan.
  $ink = !empty($bw) ? '#000000' : $theme['primary_color']; $accent = !empty($bw) ? '#000000' : ($theme['secondary_color'] ?? $theme['primary_color']);
  $two = count($copies) > 1; $money = fn ($v) => \App\Support\Money::toPaisa($v ?? '0') > 0; $bn = app()->getLocale() === 'bn';
  $d = fn ($v) => $bn ? \App\Support\BanglaFormat::digits((string) $v) : (string) $v;
  $tk = function ($v) use ($d) { [$int, $frac] = array_pad(explode('.', (string) $v), 2, '00'); $neg = str_starts_with($int, '-'); $int = ltrim($int, '-');
      $int = strrev(implode(',', str_split(strrev($int), 3))); return ($neg ? '-' : '') . '৳' . $d($int . ($frac !== '00' ? '.' . $frac : '')); };
  // D329 RCT.6: dates in the user's language - "১৪ ডিসেম্বর, ২০২৬" / "14 December, 2026"
  $date = fn ($v) => \App\Support\BanglaFormat::longDate(\Illuminate\Support\Carbon::parse($v), $bn ? 'bn' : 'en');
  // D330 RCT.6: two looks. Black-and-white (default): greys only. Colour: the institution's primary - the title band solid with white
  // text; head, table head and footer a strong tint with near-black text; text in the primary never sits on a primary background.
  $mix = fn ($p) => 'color-mix(in srgb, ' . $ink . ' ' . $p . '%, #ffffff)';
  $headBg = !empty($bw) ? '#d4d4d4' : $mix(32); $thBg = !empty($bw) ? '#cccccc' : $mix(35); $footBg = $headBg;
  $bandBg = !empty($bw) ? '#666666' : $ink; $rule = !empty($bw) ? '#111111' : $ink; $dark = '#10212b';
@endphp
<style>
  @page { margin: 0; }
  * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  body { font-size: 12px; margin: 0; color: #263840; }
  .copies { display: flex; gap: 0; height: 210mm; width: {{ $two ? '297mm' : '148mm' }}; }
  .copy { position: relative; flex: 1; min-width: 0; border: 1px solid #cbd5d9; margin: 4mm; box-sizing: border-box; display: flex; flex-direction: column; background: #ffffff; }
  .copy:before { content: ""; position: absolute; left: 0; right: 0; top: 0; height: 5px; background: {{ $rule }}; }
  .cutline { border-inline-start: 1px dashed #888888; }
  .head { display: flex; align-items: center; gap: 14px; padding: 18px 16px 12px; border-bottom: 1px solid #cbd5d9; background: {{ $headBg }}; }
  .head .logo-ring { width: 60px; height: 60px; border: 2px solid {{ $rule }}; background: #ffffff; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .head .logo { width: 50px; height: 50px; object-fit: contain; border-radius: 50%; }
  .head .who { flex: 1; min-width: 0; }
  .head .name { font-size: 21px; font-weight: bold; line-height: 1.2; color: {{ $dark }}; }
  .head .alt { font-size: 9px; }
  .head .addr { font-size: 10px; color: {{ $dark }}; line-height: 1.5; margin-top: 2px; }
  .head .qr { border: 1px solid #c8d6dc; padding: 3px; background: #ffffff; }
  .band { margin: 12px 16px 0; min-height: 34px; display: flex; align-items: center; justify-content: space-between; background: {{ $bandBg }}; padding: 5px 12px; }
  .band .title { margin: 0; color: #ffffff; font-size: 15px; font-weight: bold; }
  .copy-label { font-size: 10px; color: #ffffff; }
  .info { padding: 10px 16px 10px; border-bottom: 1px solid #cbd5d9; }
  .info .who-line { margin: 0 0 7px; color: #455b65; font-size: 12px; }
  .info .who-line strong.big { font-size: 14px; color: #202f36; }
  .info .grid { display: flex; flex-wrap: wrap; row-gap: 4px; font-size: 11px; color: #5c7078; }
  .info .grid > div { width: 50%; }
  .info .grid b { color: #354e59; }
  .info .grid span { color: #263840; }
  table.lines { width: calc(100% - 32px); margin: 12px 16px 0; border-collapse: collapse; table-layout: fixed; border: 1px solid #bfcbd0; }
  table.lines th { padding: 6px 8px; text-align: start; background: {{ $thBg }}; border: 1px solid #bfc7cb; color: {{ $dark }}; font-size: 11px; }
  table.lines td { padding: 6px 8px; border: 1px solid #cbd2d5; color: #2f4149; font-size: 11px; }
  table.lines .sl { width: 32px; text-align: center; color: #75858a; }
  table.lines .num { width: 96px; text-align: end; white-space: nowrap; }
  .summary { display: flex; gap: 14px; align-items: flex-start; padding: 10px 16px 0; }
  .summary .words { flex: 1; padding: 6px 0; font-size: 11px; color: #4e646c; }
  .summary .words b { color: #324d58; }
  table.totals { width: 190px; border-collapse: collapse; }
  table.totals td { padding: 5px 7px; border-bottom: 1px solid #d8dfe1; color: #54686f; font-size: 10px; text-align: end; }
  table.totals tr:first-child td { border-top: 1px solid #bfcbd0; }
  table.totals tr.strong td { font-weight: bold; color: #293d46; }
  table.totals td.v { width: 85px; white-space: nowrap; color: #2b3d44; font-size: 11px; }
  .pay { display: flex; justify-content: space-between; gap: 10px; padding: 10px 16px 0; color: #61747a; font-size: 10px; }
  .meta { padding: 4px 16px 0; font-size: 10px; }
  .meta p { margin: 2px 0; }
  .sigs { margin: auto 16px 0; min-height: 90px; padding-bottom: 12px; display: flex; align-items: flex-end; justify-content: space-between; gap: 18px; }
  .sig { width: 150px; border-top: 1px solid #7a8a8f; padding-top: 4px; text-align: center; color: #52666d; font-size: 10px; }
  .sig small { display: block; color: #829095; font-size: 8px; }
  .qrurl { font-size: 6px; color: #888888; padding: 0 16px 2px; word-break: break-all; }
  .footer { min-height: 26px; display: flex; align-items: center; justify-content: center; border-top: 1px solid #cbd5d9; background: {{ $footBg }}; color: {{ $dark }}; font-size: 10px; text-align: center; padding: 4px 12px; }
  .footer b { color: {{ $dark }}; }
</style>
<div class="copies">
@foreach ($copies as $copy)
  @if ($loop->index > 0)<div class="cutline"></div>@endif
  <div class="copy">
    <div class="head">
      <div class="logo-ring">@if (!empty($logo))<img class="logo" src="{{ $logo }}" alt="">@endif</div>
      <div class="who">
        <div class="name">{{ $issued['name'] ?? $institution?->name }}</div>
        @if ($altInst = isset($issued) ? $issued['alt'] : \App\Support\AltName::institution())<div class="alt" dir="{{ \App\Support\AltName::dir() }}">{{ $altInst }}</div>@endif
        @if (!empty($contact['address']))<div class="addr">{{ $contact['address'] }}</div>@endif   {{-- D328 CONT.1 --}}
        @if (!empty($contact['phones']) || !empty($contact['email']))<div class="addr" dir="ltr">{{ implode(', ', $contact['phones'] ?? []) }}@if (!empty($contact['phones']) && !empty($contact['email'])) · @endif{{ $contact['email'] ?? '' }}</div>@endif
      </div>
      @isset($qr)<div class="qr"><img src="{{ $qr }}" width="60" height="60" alt="QR"></div>@endisset
    </div>
    <div class="band">
      <h2 class="title">{{ ($receipt['is_refund'] ?? false) ? __('refund.receipt_title') : __('pdf.receipt.title') }}</h2>
      @if ($copy !== 'single')<span class="copy-label">{{ __('pdf.receipt.copy_' . $copy) }}</span>@endif
    </div>
    <div class="info">
      <p class="who-line">{{ __('pdf.receipt.student') }}: <strong class="big">{{ $receipt['student']['name'] }}</strong> &nbsp; {{ __('pdf.receipt.student_id') }}: {{ $d($receipt['student']['student_id']) }}</p>
      <div class="grid">
        <div><b>{{ __('pdf.receipt.no') }}:</b> <strong>{{ $receipt['receipt_no'] }}</strong></div>
        <div><b>{{ __('pdf.receipt.date') }}:</b> <span>{{ $date($receipt['paid_at']) }}@if($hijri = \App\Support\Hijri::beside($receipt['paid_at'])) ({{ $hijri }})@endif</span></div>
        <div><b>{{ term('program') }}:</b> <span>@if (!empty($receipt['place'])){{ $receipt['place'] }}@else{{ $receipt['class'] ?? '—' }}{{ !empty($receipt['group']) ? ' · ' . $receipt['group'] : '' }}@if (!empty($receipt['section'])) · {{ $receipt['section'] }}@endif @endif</span></div>
        <div><b>{{ __('pdf.receipt.roll') }}:</b> <span>{{ isset($receipt['roll']) ? $d($receipt['roll']) : '—' }}</span></div>
      </div>
    </div>
    @if(!empty($receipt['original_receipt_no']))<p class="meta">{{ __('refund.original_receipt') }}: {{ $receipt['original_receipt_no'] }}</p>@endif
    @if($money($receipt['refunded_amount'] ?? null))<p class="meta">{{ __('refund.refunded') }}: {{ $tk($receipt['refunded_amount']) }}</p>@endif
    <table class="lines">
      <thead><tr><th class="sl">{{ __('pdf.receipt.sl') }}</th><th>{{ __('pdf.receipt.item') }}</th><th class="num">{{ __('pdf.receipt.paid') }}</th></tr></thead>
      <tbody>
      @foreach ($receipt['lines'] as $l)
        <tr><td class="sl">{{ $d($l['line_no']) }}</td><td>{{ $l['category'] }}@if ($l['period'] && $l['period'] !== 'once') ({{ $d($l['period']) }})@endif</td><td class="num">{{ $tk($l['paid_amount']) }}</td></tr>
      @endforeach
      </tbody>
    </table>
    <div class="summary">
      <div class="words"><b>{{ __('pdf.receipt.in_words') }}:</b> {{ $receipt['total_words'] ?? '' }}</div>
      <table class="totals"><tbody>
        @if ($money($receipt['discount_total'] ?? null) || $money($receipt['balance_left'] ?? null))<tr class="strong"><td>{{ __('pdf.receipt.dues_total') }}</td><td class="v">{{ $tk($receipt['dues_total']) }}</td></tr>@endif
        @if ($money($receipt['discount_total'] ?? null))
        <tr><td>{{ __('pdf.receipt.discount') }}</td><td class="v">{{ $tk($receipt['discount_total']) }}</td></tr>
        @endif
        <tr><td>{{ __('pdf.receipt.total') }}</td><td class="v">{{ $tk($receipt['total']) }}</td></tr>
        @if ($money($receipt['balance_left'] ?? null))
        <tr class="strong"><td>{{ __('pdf.receipt.balance') }}</td><td class="v">{{ $tk($receipt['balance']) }}@if (!empty($receipt['carried_to'])) ({{ __('pdf.receipt.carried_to', ['no' => $receipt['carried_to']]) }})@endif</td></tr>
        @endif
      </tbody></table>
    </div>
    <div class="pay"><span>{{ __('pdf.receipt.method') }}: {{ Lang::has('pdf.receipt.methods.' . $receipt['payment_method']) ? __('pdf.receipt.methods.' . $receipt['payment_method']) : $receipt['payment_method'] }}</span></div>
    @if (!empty($receipt['next_due_date']))<div class="meta"><p>{{ __('pdf.receipt.next_due') }}: <b>{{ $date($receipt['next_due_date']) }}</b></p></div>@endif
    <div class="sigs">
      <div class="sig">{{ __('pdf.receipt.payer_signature') }}<small>{{ __('pdf.receipt.payer_hint') }}</small></div>
      <div class="sig">{{ __('pdf.receipt.collector') }}@if (!empty($receipt['collector']))<small>{{ $receipt['collector'] }}</small>@endif</div>
    </div>
    @isset($qrUrl)<div class="qrurl" dir="ltr">{{ $qrUrl }}</div>@endisset
    @if (!empty($footer))<div class="footer"><span><b>{{ $issued['name'] ?? $institution?->name }}</b> · {{ $footer }}</span></div>@endif
  </div>
@endforeach
</div>
@endsection
