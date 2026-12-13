@extends('pdf.layout', ['bare' => true])

{{-- Money receipt (Step 4.4; layout D301/D302 after the owner's sample): A5 landscape, colour or black-and-white (?print=bw), two copies side by side (office / student) with a
     cut line; headless Chromium (D50); the institution's logo + colour, the QR = primaryUrl() --}}
@section('content')
@php $ink = !empty($bw) ? '#000000' : $theme['primary_color']; @endphp
<style>
  @page { margin: 4mm; }
  body { font-size: 10.5px; }
  .copies { display: flex; gap: 0; }
  .copy { flex: 1; border: 3px double {{ $ink }}; padding: 8px 8px; margin: 0 2.5mm; min-height: 128mm; box-sizing: border-box; }
  .cut { border-inline-start: 1px dashed #888888; }
  .head { text-align: center; }
  .head img { height: 28px; }
  .head .name { font-size: 15px; font-weight: bold; color: {{ $ink }}; margin: 2px 0 0; }
  .head .alt { font-size: 9px; }
  .head .addr { font-size: 9.5px; margin: 1px 0 2px; }
  .badge { display: inline-block; background: {{ $ink }}; color: #ffffff; border-radius: 6px; padding: 2px 12px; font-size: 11px; }
  .copy-label { font-size: 7px; color: #555555; text-align: end; }
  .row { display: flex; gap: 4px; margin-top: 6px; }
  .field { flex: 1; white-space: nowrap; overflow: hidden; }
  .field span { border-bottom: 1px dotted #666666; display: inline-block; min-width: 24px; padding: 0 2px; }
  table.lines { width: 100%; border-collapse: collapse; margin-top: 4px; }
  table.lines th, table.lines td { border: 1px solid {{ $ink }}; padding: 3px 4px; text-align: start; }
  table.lines td.num, table.lines th.num { text-align: end; }
  table.lines th { background: {{ $ink }}; color: #ffffff; }
  .total td { font-weight: bold; }
  .words { margin-top: 6px; }
  .words span { border-bottom: 1px dotted #666666; }
  .foot { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 22px; font-size: 9px; }
  .sign { text-align: center; min-width: 70px; }
  .sign .line { border-top: 1px solid #333333; padding-top: 2px; }
  .qr { display: flex; gap: 6px; align-items: center; color: #555555; font-size: 6px; }
</style>
<div class="copies">
@foreach (['office', 'student'] as $copy)
  <div class="copy @if ($copy === 'student') cut @endif">
    <div class="copy-label">{{ __('pdf.receipt.copy_' . $copy) }}</div>
    <div class="head">
      @if (!empty($logo))<img src="{{ $logo }}" alt="">@endif
      <div class="name">{{ $institution?->name }}</div>
      @if ($altInst = \App\Support\AltName::institution())<div class="alt" dir="{{ \App\Support\AltName::dir() }}">{{ $altInst }}</div>@endif
      @if ($institution?->address)<div class="addr">{{ $institution->address }}</div>@endif
      <div class="badge">{{ ($receipt['is_refund'] ?? false) ? __('refund.receipt_title') : __('pdf.receipt.title') }}</div>
    </div>
    @if(!empty($receipt['original_receipt_no']))<p>{{ __('refund.original_receipt') }}: {{ $receipt['original_receipt_no'] }}</p>@endif
    @if(\App\Support\Money::toPaisa($receipt['refunded_amount'] ?? '0') > 0)<p>{{ __('refund.refunded') }}: {{ $receipt['refunded_amount'] }}</p>@endif
    <div class="row">
      <div class="field">{{ __('pdf.receipt.no') }}: <span><strong>{{ $receipt['receipt_no'] }}</strong></span></div>
      <div class="field">{{ __('pdf.receipt.date') }}: <span>{{ \Illuminate\Support\Carbon::parse($receipt['paid_at'])->format('d/m/Y') }}@if($hijri = \App\Support\Hijri::beside($receipt['paid_at'])) ({{ $hijri }})@endif</span></div>
    </div>
    <div class="row"><div class="field">{{ __('pdf.receipt.student') }}: <span>{{ $receipt['student']['name'] }} ({{ $receipt['student']['student_id'] }})</span></div></div>
    <div class="row">
      <div class="field">{{ term('program') }}: <span>{{ $receipt['class'] ?? '' }}</span></div>
      <div class="field">{{ term('batch') }}: <span>{{ $receipt['section'] ?? '' }}</span></div>
      <div class="field">{{ __('pdf.receipt.roll') }}: <span>{{ $receipt['roll'] ?? '' }}</span></div>
    </div>
    <table class="lines">
      <thead><tr><th>{{ __('pdf.receipt.sl') }}</th><th>{{ __('pdf.receipt.item') }}</th><th class="num">{{ __('pdf.receipt.paid') }}</th></tr></thead>
      <tbody>
      @foreach ($receipt['lines'] as $l)
        <tr><td>{{ $l['line_no'] }}</td><td>{{ $l['category'] }}@if ($l['period']) ({{ $l['period'] }})@endif</td><td class="num">{{ $l['paid_amount'] }}</td></tr>
      @endforeach
      <tr class="total"><td colspan="2" class="num">{{ __('pdf.receipt.total') }}</td><td class="num">{{ $receipt['total'] }}</td></tr>
      </tbody>
    </table>
    <div class="words">{{ __('pdf.receipt.in_words') }}: <span>{{ $receipt['total_words'] ?? '' }}</span></div>
    <div class="row"><div class="field">{{ __('pdf.receipt.method') }}: <span>{{ Lang::has('pdf.receipt.methods.' . $receipt['payment_method']) ? __('pdf.receipt.methods.' . $receipt['payment_method']) : $receipt['payment_method'] }}</span></div></div>
    <div class="foot">
      @isset($qr)<div class="qr"><img src="{{ $qr }}" width="34" height="34" alt="QR"><span dir="ltr">{{ $qrUrl }}</span></div>@else<div></div>@endisset
      <div class="sign">@if (!empty($receipt['collector']))<div>{{ $receipt['collector'] }}</div>@endif<div class="line">{{ __('pdf.receipt.collector') }}</div></div>
    </div>
  </div>
@endforeach
</div>
@endsection
