@extends('pdf.layout')

{{-- D248 ANL.3: the analytics report, monthly or yearly - the same figures as the page (ANL.1), as tables --}}
@section('content')
@php
  $pct = fn ($v) => $v === null ? '—' : $v . '%';
  $p = $data['period'];
  $prev = $data['previous'] ?? [];
@endphp
<style>
  table.an { width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 10px; }
  table.an th, table.an td { border: 1px solid #cccccc; padding: 4px; text-align: start; }
  table.an th { background: {{ $theme['primary_color'] }}; color: #ffffff; }
  h3 { margin: 12px 0 4px; font-size: 13px; }
</style>
<h2>{{ __('pdf.analytics.title_' . $kind) }} — {{ __('pdf.analytics.' . $p['type']) }} {{ $p['label'] }}</h2>
<p>
  @if ($kind === 'student'){{ $data['student']['name'] }} ({{ $data['student']['student_id'] }}){{ $data['student']['batch'] ? ' · ' . $data['student']['batch'] : '' }} · @endif
  @if ($kind === 'batch'){{ $data['batch']['program'] ? $data['batch']['program'] . ' — ' : '' }}{{ $data['batch']['name'] }} · @endif
  <span dir="ltr">{{ $p['from'] }} – {{ $p['to'] }}</span>
  @if ($p['previous']) · {{ __('pdf.analytics.compared', ['label' => $p['previous']['label'] ?? ($p['previous']['from'] . ' – ' . $p['previous']['to'])]) }}@endif
</p>

{{-- summary: this period and, in a yearly report, the previous year --}}
<table class="an">
  <thead><tr><th>{{ __('pdf.analytics.figure') }}</th><th>{{ __('pdf.analytics.this_period') }}</th>@if ($p['previous'])<th>{{ __('pdf.analytics.previous') }}</th>@endif</tr></thead>
  <tbody>
  @if (isset($data['students']) && is_array($data['students']))
    <tr><td>{{ __('pdf.analytics.active_students') }}</td><td>{{ $data['students']['active'] }}</td>@if ($p['previous'])<td>—</td>@endif</tr>
    <tr><td>{{ __('pdf.analytics.admissions') }}</td><td>{{ $data['students']['admissions'] }}</td>@if ($p['previous'])<td>{{ $prev['admissions'] ?? '—' }}</td>@endif</tr>
  @elseif ($kind === 'batch')
    <tr><td>{{ __('pdf.analytics.students') }}</td><td>{{ $data['students'] }}</td>@if ($p['previous'])<td>—</td>@endif</tr>
  @endif
  @isset($data['results'])
    <tr><td>{{ __('pdf.analytics.avg_marks') }}</td><td>{{ $pct($data['results']['avg_percentage']) }}</td>@if ($p['previous'])<td>{{ $pct($prev['avg_percentage'] ?? null) }}</td>@endif</tr>
    @if (array_key_exists('pass_rate', $data['results']))
    <tr><td>{{ __('pdf.analytics.pass_rate') }}</td><td>{{ $pct($data['results']['pass_rate']) }}</td>@if ($p['previous'])<td>{{ $pct($prev['pass_rate'] ?? null) }}</td>@endif</tr>
    @endif
  @endisset
  @isset($data['attendance'])
    <tr><td>{{ __('pdf.analytics.attendance_rate') }}</td><td>{{ $pct($data['attendance']['rate']) }}</td>@if ($p['previous'])<td>{{ $pct($prev['attendance_rate'] ?? null) }}</td>@endif</tr>
    <tr><td>{{ __('pdf.analytics.attendance_counts') }}</td><td colspan="{{ $p['previous'] ? 2 : 1 }}">{{ __('pdf.analytics.counts', ['present' => $data['attendance']['present'], 'late' => $data['attendance']['late'], 'absent' => $data['attendance']['absent'], 'leave' => $data['attendance']['leave']]) }}</td></tr>
  @endisset
  @isset($data['fees'])
    <tr><td>{{ __('pdf.analytics.collected') }}</td><td>{{ $data['fees']['collected'] }}</td>@if ($p['previous'])<td>{{ $prev['collected'] ?? '—' }}</td>@endif</tr>
    <tr><td>{{ __('pdf.analytics.due') }}</td><td>{{ $data['fees']['due'] }} ({{ __('pdf.analytics.students_with_due', ['n' => $data['fees']['students_with_due']]) }})</td>@if ($p['previous'])<td>—</td>@endif</tr>
  @endisset
  </tbody>
</table>

@if (!empty($data['results']['exams']) && count($data['results']['exams']))
<h3>{{ __('pdf.analytics.exams') }}</h3>
<table class="an">
  <thead><tr><th>{{ __('pdf.analytics.exam') }}</th><th>{{ __('pdf.analytics.date') }}</th><th>{{ __('pdf.analytics.avg_marks') }}</th>
    @if ($kind === 'student')<th>{{ __('pdf.analytics.result') }}</th>@else<th>{{ __('pdf.analytics.pass_rate') }}</th><th>{{ __('pdf.analytics.students') }}</th>@endif</tr></thead>
  <tbody>
  @foreach ($data['results']['exams'] as $e)
    <tr><td>{{ $e['name'] }}</td><td dir="ltr">{{ $e['date'] }}</td><td>{{ $pct($e['avg_percentage']) }}</td>
      @if ($kind === 'student')<td>{{ $e['passed'] ? __('pdf.analytics.passed') : __('pdf.analytics.not_passed') }}</td>@else<td>{{ $pct($e['pass_rate']) }}</td><td>{{ $e['students'] }}</td>@endif</tr>
  @endforeach
  </tbody>
</table>
@endif

@if ($kind === 'student' && count($data['results']['subjects']))
<h3>{{ __('pdf.analytics.subjects') }}</h3>
<table class="an">
  <thead><tr><th>{{ __('pdf.analytics.subject') }}</th><th>{{ __('pdf.analytics.avg_marks') }}</th><th>{{ __('pdf.analytics.range') }}</th><th>{{ __('pdf.analytics.exam_count') }}</th><th></th></tr></thead>
  <tbody>
  @foreach ($data['results']['subjects'] as $s)
    <tr><td>{{ $s['name'] }}</td><td>{{ $pct($s['avg_percentage']) }}</td><td dir="ltr">{{ $s['lowest'] }}–{{ $s['highest'] }}</td><td>{{ $s['exams'] }}</td><td>{{ $s['weak'] ? __('pdf.analytics.weak') : '' }}</td></tr>
  @endforeach
  </tbody>
</table>
@endif

@isset($data['risk'])
<h3>{{ __('pdf.analytics.risk') }}</h3>
<table class="an">
  <thead><tr><th>{{ __('pdf.analytics.kind') }}</th><th>{{ __('pdf.analytics.high') }}</th><th>{{ __('pdf.analytics.watch') }}</th></tr></thead>
  <tbody>
  @foreach ($data['risk']['open'] as $k => $n)
    <tr><td>{{ __('pdf.analytics.risk_kinds.' . $k) }}</td><td>{{ $n['high'] }}</td><td>{{ $n['watch'] }}</td></tr>
  @endforeach
  </tbody>
</table>
<p>{{ __('pdf.analytics.risk_raised', ['n' => $data['risk']['raised']]) }}</p>
@endisset

{{-- the period's series: by month in a yearly report, by day in a monthly one (days with nothing are left out) --}}
@php
  $rows = [];
  foreach (($data['attendance']['series'] ?? []) as $x) $rows[$x['bucket']]['att'] = $x['rate'];
  foreach (($data['fees']['series'] ?? []) as $x) $rows[$x['bucket']]['fee'] = $x['collected'];
  foreach (($data['students']['admission_series'] ?? []) as $x) $rows[$x['bucket']]['adm'] = $x['value'];
  $rows = array_filter($rows, fn ($r) => ($r['att'] ?? null) !== null || ($r['fee'] ?? '0.00') !== '0.00' || ($r['adm'] ?? 0) > 0);
  $hasAtt = isset($data['attendance']); $hasFee = isset($data['fees']); $hasAdm = isset($data['students']['admission_series']);
@endphp
@if (count($rows))
<h3>{{ __('pdf.analytics.series_' . $p['type']) }}</h3>
<table class="an">
  <thead><tr><th>{{ __('pdf.analytics.' . ($p['type'] === 'year' ? 'month_col' : 'date')) }}</th>
    @if ($hasAtt)<th>{{ __('pdf.analytics.attendance_rate') }}</th>@endif @if ($hasAdm)<th>{{ __('pdf.analytics.admissions') }}</th>@endif @if ($hasFee)<th>{{ __('pdf.analytics.collected') }}</th>@endif</tr></thead>
  <tbody>
  @foreach ($rows as $b => $r)
    <tr><td dir="ltr">{{ $b }}</td>@if ($hasAtt)<td>{{ $pct($r['att'] ?? null) }}</td>@endif @if ($hasAdm)<td>{{ $r['adm'] ?? 0 }}</td>@endif @if ($hasFee)<td>{{ $r['fee'] ?? '0.00' }}</td>@endif</tr>
  @endforeach
  </tbody>
</table>
@endif
@endsection
