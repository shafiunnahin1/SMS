@extends('pdf.layout', ['bare' => true])

{{-- Money receipt (Step 4.4; layout D301/D302 after the owner's sample): A4 landscape split into two full A5 halves (D303), colour or black-and-white (?print=bw), two copies side by side (office / student) with a
     cut line; headless Chromium (D50); the institution's logo + colour, the QR = primaryUrl() --}}
@section('content')
{{-- D325 RCT.1: after the owner's sample invoice - logo top left beside the institution's name, address and phone, the QR on the right;
     student, class, roll, receipt no and date; a ruled table (no, item, amount); total, discount, paid, balance, next due date; signature;
     the footer line from general settings. One A5 portrait copy by default; "with office copy" = one A4 landscape page, two A5 halves. --}}
@php $ink = !empty($bw) ? '#000000' : $theme['primary_color']; $two = count($copies) > 1; $money = fn ($v) => \App\Support\Money::toPaisa($v ?? '0') > 0; @endphp
<style>
  @page { margin: 0; }
  body { font-size: 12px; margin: 0; }
  .copies { display: flex; gap: 0; height: {{ $two ? '210mm' : '210mm' }}; width: {{ $two ? '297mm' : '148mm' }}; }
  .copy { position: relative; flex: 1; min-width: 0; border: 1px solid #333333; margin: 5mm; box-sizing: border-box; display: flex; flex-direction: column; }
  .cutline { border-inline-start: 1px dashed #888888; }
  .head { display: flex; align-items: flex-start; gap: 8px; padding: 8px 10px; border-bottom: 1px solid #333333; }
  .head .logo { width: 52px; height: 52px; object-fit: contain; }
  .head .who { flex: 1; min-width: 0; }
  .head .name { font-size: 17px; font-weight: bold; color: {{ $ink }}; }
  .head .alt { font-size: 9px; }
  .head .addr { font-size: 11px; }
  .head .qr { border: 1px solid #333333; border-radius: 4px; padding: 3px; }
  .badge-row { display: flex; justify-content: space-between; align-items: center; padding: 4px 10px 0; }
  .badge { display: inline-block; background: {{ $ink }}; color: #ffffff; border-radius: 6px; padding: 2px 14px; font-size: 12px; }
  .copy-label { font-size: 10px; color: #555555; }
  .info { display: flex; gap: 8px; padding: 6px 10px; border-bottom: 1px solid #333333; }
  .info > div { flex: 1; min-width: 0; }
  .info p { margin: 2px 0; }
  table.lines { width: calc(100% - 20px); margin: 8px 10px 0; border-collapse: collapse; }
  table.lines th, table.lines td { border: 1px solid #555555; padding: 4px 6px; text-align: start; }
  table.lines .num { text-align: end; white-space: nowrap; }
  table.lines th { background: {{ $ink }}; color: #ffffff; }
  table.lines .sum td { border-top: 1px solid #555555; }
  table.lines .sum td.label { text-align: end; font-weight: bold; }
  .total td { font-weight: bold; }
  .meta { padding: 6px 10px 0; }
  .meta p { margin: 2px 0; }
  .sign { margin: auto 10px 6px auto; text-align: center; min-width: 150px; font-size: 11px; }
  .sign .line { border-top: 1px solid #333333; padding-top: 2px; }
  .qrurl { font-size: 6px; color: #555555; padding: 0 10px 2px; word-break: break-all; }
  .footer { border-top: 1px solid #333333; padding: 4px 10px; text-align: center; font-size: 11px; }
</style>
<div class="copies">
@foreach ($copies as $copy)
  @if ($loop->index > 0)<div class="cutline"></div>@endif
  <div class="copy">
    <div class="head">
      @if (!empty($logo))<img class="logo" src="{{ $logo }}" alt="">@endif
      <div class="who">
        <div class="name">{{ $institution?->name }}</div>
        @if ($altInst = \App\Support\AltName::institution())<div class="alt" dir="{{ \App\Support\AltName::dir() }}">{{ $altInst }}</div>@endif
        @if (!empty($contact['address']))<div class="addr">{{ $contact['address'] }}</div>@endif   {{-- D328 CONT.1 --}}
        @if (!empty($contact['phones']) || !empty($contact['email']))<div class="addr" dir="ltr">{{ implode(', ', $contact['phones'] ?? []) }}@if (!empty($contact['phones']) && !empty($contact['email'])) · @endif{{ $contact['email'] ?? '' }}</div>@endif
      </div>
      @isset($qr)<div class="qr"><img src="{{ $qr }}" width="64" height="64" alt="QR"></div>@endisset
    </div>
    <div class="badge-row">
      <span class="badge">{{ ($receipt['is_refund'] ?? false) ? __('refund.receipt_title') : __('pdf.receipt.title') }}</span>
      @if ($copy !== 'single')<span class="copy-label">{{ __('pdf.receipt.copy_' . $copy) }}</span>@endif
    </div>
    <div class="info">
      <div>
        <p>{{ __('pdf.receipt.student') }}: <strong>{{ $receipt['student']['name'] }}</strong> ({{ $receipt['student']['student_id'] }})</p>
        <p>{{ term('program') }}: {{ $receipt['class'] ?? '—' }}@if (!empty($receipt['section'])) · {{ term('batch') }}: {{ $receipt['section'] }}@endif</p>
        <p>{{ __('pdf.receipt.roll') }}: {{ $receipt['roll'] ?? '—' }}</p>
      </div>
      <div>
        <p>{{ __('pdf.receipt.no') }}: <strong>{{ $receipt['receipt_no'] }}</strong></p>
        <p>{{ __('pdf.receipt.date') }}: {{ \Illuminate\Support\Carbon::parse($receipt['paid_at'])->format('d/m/Y') }}@if($hijri = \App\Support\Hijri::beside($receipt['paid_at'])) ({{ $hijri }})@endif</p>
        <p>{{ __('pdf.receipt.method') }}: {{ Lang::has('pdf.receipt.methods.' . $receipt['payment_method']) ? __('pdf.receipt.methods.' . $receipt['payment_method']) : $receipt['payment_method'] }}</p>
      </div>
    </div>
    @if(!empty($receipt['original_receipt_no']))<p class="meta">{{ __('refund.original_receipt') }}: {{ $receipt['original_receipt_no'] }}</p>@endif
    @if($money($receipt['refunded_amount'] ?? null))<p class="meta">{{ __('refund.refunded') }}: {{ $receipt['refunded_amount'] }}</p>@endif
    <table class="lines">
      <thead><tr><th>{{ __('pdf.receipt.sl') }}</th><th>{{ __('pdf.receipt.item') }}</th><th class="num">{{ __('pdf.receipt.paid') }}</th></tr></thead>
      <tbody>
      @foreach ($receipt['lines'] as $l)
        <tr><td>{{ $l['line_no'] }}</td><td>{{ $l['category'] }}@if ($l['period'] && $l['period'] !== 'once') ({{ $l['period'] }})@endif</td><td class="num">{{ $l['paid_amount'] }}</td></tr>
      @endforeach
      @if ($money($receipt['discount_total'] ?? null))
      <tr class="sum"><td colspan="2" class="label">{{ __('pdf.receipt.dues_total') }}</td><td class="num">{{ $receipt['dues_total'] }}</td></tr>
      <tr class="sum"><td colspan="2" class="label">{{ __('pdf.receipt.discount') }}</td><td class="num">{{ $receipt['discount_total'] }}</td></tr>
      @endif
      <tr class="sum total"><td colspan="2" class="label">{{ __('pdf.receipt.total') }}</td><td class="num">{{ $receipt['total'] }}</td></tr>
      @if ($money($receipt['balance_left'] ?? null))
      <tr class="sum"><td colspan="2" class="label">{{ __('pdf.receipt.balance') }}</td><td class="num">{{ $receipt['balance'] }}@if (!empty($receipt['carried_to'])) ({{ __('pdf.receipt.carried_to', ['no' => $receipt['carried_to']]) }})@endif</td></tr>
      @endif
      </tbody>
    </table>
    <div class="meta">
      <p>{{ __('pdf.receipt.in_words') }}: {{ $receipt['total_words'] ?? '' }}</p>
      @if (!empty($receipt['next_due_date']))<p>{{ __('pdf.receipt.next_due') }}: <strong>{{ \Illuminate\Support\Carbon::parse($receipt['next_due_date'])->format('d/m/Y') }}</strong></p>@endif
    </div>
    <div class="sign">@if (!empty($receipt['collector']))<div>{{ $receipt['collector'] }}</div>@endif<div class="line">{{ __('pdf.receipt.collector') }}</div></div>
    @isset($qrUrl)<div class="qrurl" dir="ltr">{{ $qrUrl }}</div>@endisset
    @if (!empty($footer))<div class="footer">{{ $footer }}</div>@endif
  </div>
@endforeach
</div>
@endsection
