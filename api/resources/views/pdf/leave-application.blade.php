{{-- D393 (3) LVF.3: the leave application on paper, in the order of the owner's form; every signature is made by hand --}}
@extends('pdf.layout')
@section('content')
<style>
  .addr { font-size: 12px; margin: -6px 0 12px; }
  .void { color: #b91c1c; font-weight: bold; font-size: 20px; text-align: center; border: 2px solid #b91c1c; padding: 4px; margin-bottom: 10px; }
  h2 { font-size: 16px; text-align: center; margin: 0 0 10px; }
  .p { font-size: 13px; line-height: 1.7; margin: 0 0 8px; }
  .own { display: table; width: 100%; font-size: 13px; line-height: 1.6; margin-top: 26px; page-break-inside: avoid; }
  .own > div { display: table-cell; width: 50%; vertical-align: bottom; }
  .line { border-top: 1px solid #333; display: inline-block; min-width: 190px; padding-top: 3px; text-align: center; }
  h3 { font-size: 13px; margin: 14px 0 4px; page-break-after: avoid; }
  table { width: calc(100% - 2px); border-collapse: collapse; font-size: 12px; }
  thead { display: table-header-group; }
  .days tr, .blank { page-break-inside: avoid; }   /* a substitute of many periods goes on over the page */
  th, td { border: 1px solid #999; padding: 5px 6px; text-align: start; vertical-align: top; }
  .num { text-align: end; }
  .blank td { height: 24px; }
  .end { margin-top: 56px; text-align: end; font-size: 13px; page-break-inside: avoid; }
</style>
@if ($institution?->address)<div class="addr">{{ $institution->address }}</div>@endif
@if ($over)<div class="void">{{ __('hr.form.' . $leave->status) }}</div>@endif
<h2>{{ __('hr.form.title') }}</h2>
@if ($asked)<p class="p">{{ __('hr.form.date') }}: {{ $asked }}</p>@endif
<p class="p">{{ __('hr.form.to') }}<br>{{ __('hr.form.head') }}<br>{{ $issued['name'] ?? $institution?->name }}</p>
<p class="p"><strong>{{ __('hr.form.subject') }}: {{ __('hr.form.subject_text', ['type' => $leave->type?->name]) }}</strong></p>
<p class="p">{{ __('hr.form.greeting') }}</p>
<p class="p">{{ $from === $to ? __('hr.form.body_one', ['from' => $from, 'type' => $leave->type?->name]) : __('hr.form.body', ['from' => $from, 'to' => $to, 'days' => $n($leave->total_days), 'type' => $leave->type?->name]) }}</p>
@if ($leave->reason)<p class="p">{{ __('hr.form.reason') }}: {{ $leave->reason }}</p>@endif
<p class="p">{{ __('hr.form.ask') }}</p>
<div class="own">
  <div>{{ __('hr.form.address') }}: {{ $leave->leave_address ?: '________________________' }}</div>
  <div style="text-align: end"><span class="line">{{ __('hr.form.applicant_sign') }}</span><br>{{ $name }}@if ($designation)<br>{{ $designation }}@endif</div>
</div>
@if ($covers !== null)
<h3>{{ __('hr.form.covers') }}</h3>
<table>
  <thead><tr><th style="width: 24%">{{ __('hr.form.cover_name') }}</th><th>{{ __('hr.form.cover_periods') }}</th><th style="width: 19%">{{ __('hr.form.cover_state') }}</th><th style="width: 21%">{{ __('hr.form.sign') }}</th></tr></thead>
  <tbody>
  @forelse ($covers as $c)
    <tr><td>{{ $c['name'] }}</td><td>@foreach ($c['periods'] as $p){{ $p }}@if (!$loop->last)<br>@endif @endforeach</td><td>{{ __('hr.form.states.' . $c['state']) }}</td><td></td></tr>
  @empty
    @for ($i = 0; $i < $blank; $i++)<tr class="blank"><td></td><td></td><td></td><td></td></tr>@endfor
  @endforelse
  </tbody>
</table>
@endif
@foreach ($balances as $year => $rows)
<h3>{{ __('hr.form.balance', ['year' => $n($year), 'date' => $printed]) }}</h3>
<table class="days">
  <thead><tr><th>{{ __('hr.form.type') }}</th><th class="num">{{ __('hr.form.allowed') }}</th><th class="num">{{ __('hr.form.used') }}</th><th class="num">{{ __('hr.form.left') }}</th></tr></thead>
  <tbody>
  @foreach ($rows as $r)<tr><td>{{ $r['name'] }}</td><td class="num">{{ $n($r['allowed']) }}</td><td class="num">{{ $n($r['used']) }}</td><td class="num">{{ $n($r['remaining']) }}</td></tr>@endforeach
  <tr><td><strong>{{ __('hr.form.total_used') }}</strong></td><td></td><td class="num"><strong>{{ $n(array_sum(array_column($rows, 'used'))) }}</strong></td><td></td></tr>
  </tbody>
</table>
@endforeach
<div class="end"><span class="line">{{ __('hr.form.head_sign') }}</span></div>
@endsection
