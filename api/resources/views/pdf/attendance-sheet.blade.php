@extends('pdf.layout')

{{-- D403: the monthly attendance sheet (ATS.1) and the month report in the same grid (ATS.2: `report`), A4 landscape. Each page is a whole: heading, table, signatures. --}}
@section('content')
@php($n = \App\Services\Attendance\MonthSheet::n(...))
@php($L = \App\Services\Attendance\MonthSheet::LETTERS)
<style>
  .sheet { height: 188mm; display: flex; flex-direction: column; break-after: page; overflow: hidden; }
  .sheet:last-of-type { break-after: auto; }
  .sheet .inst { display: flex; justify-content: center; align-items: center; gap: 3mm; }
  .sheet h1 { font-size: 15pt; line-height: 1.3; margin: 0; }
  .sheet h2 { font-size: 11.5pt; line-height: 1.3; margin: 0; text-align: center; color: {{ $theme['primary_color'] }}; }
  .meta { display: flex; justify-content: space-between; gap: 4mm; font-size: 9.5pt; line-height: 1.5; }
  .off { font-size: 8.5pt; line-height: 1.4; margin-bottom: 1mm; max-height: 9mm; overflow: hidden; }
  table.at { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9pt; }
  table.at th, table.at td { border: 0.25mm solid #7d8896; padding: 0; text-align: center; line-height: 1.1; white-space: nowrap; overflow: hidden; }
  table.at th { background: #e3ebf6; height: 8mm; }
  table.at th.key { background: #c9d8ee; font-weight: normal; font-size: 8.5pt; height: 5mm; }
  table.at th small { display: block; font-size: 6pt; font-weight: normal; }
  table.at .roll { width: 10mm; }
  table.at .name { width: 43mm; text-align: start; padding-inline-start: 1mm; }
  table.at .name.long { font-size: 7.5pt; }
  table.at .name.longer { font-size: 6.6pt; white-space: normal; }
  table.at .sum { width: 7.5mm; background: #f1f5fb; }
  table.at .absent { font-weight: bold; color: #b00020; }
  table.at .off-day { background: #d5d9df; }
  .signs { margin-top: auto; display: flex; justify-content: space-between; font-size: 9pt; }
  .signs span { border-top: 0.25mm solid #333333; padding-top: 1mm; min-width: 55mm; text-align: center; }
</style>
@foreach ($sheets as $s)
  @foreach ($s['pages'] as $p => $rows)
  @php($report = !empty($s['report']))
  <section class="sheet">
    <div class="inst">@if (!empty($logo))<img src="{{ $logo }}" height="38" alt="">@endif<h1>{{ $institution?->name }}</h1></div>
    <h2>{{ __($report ? 'pdf.attendance_sheet.report' : 'pdf.attendance_sheet.title') }}</h2>
    <div class="meta">
      <span>{{ \App\Support\SectionName::applies() ? term('program') : term('batch') }}: <b>{{ $s['title'] }}</b></span>
      <span>{{ __('pdf.attendance_sheet.month') }}: <b>{{ $s['month'] }}</b></span>
      <span>{{ __('pdf.attendance_sheet.teacher') }}: <b>{{ $s['teacher'] ?? '........................' }}</b></span>
      <span>{{ __('pdf.attendance_sheet.students') }}: <b>{{ $n($s['count']) }}</b></span>
      @if (count($s['pages']) > 1)<span>{{ __('pdf.attendance_sheet.page') }}: <b>{{ $n($p + 1) }}/{{ $n(count($s['pages'])) }}</b></span>@endif
    </div>
    <div class="off">@if ($s['holidays'])<b>{{ __('pdf.attendance_sheet.holidays') }}:</b> {{ implode(' · ', $s['holidays']) }} · @endif @if ($report)<b>{{ __('pdf.attendance_sheet.taken') }}:</b> {{ $n($s['taken']) }} @else <b>{{ __('pdf.attendance_sheet.class_days') }}:</b> {{ $n(count($s['days'])) }} @endif</div>
    <table class="at">
      <thead>
        <tr><th rowspan="2" class="roll">{{ __('pdf.attendance_sheet.roll') }}</th><th rowspan="2" class="name">{{ __('pdf.attendance_sheet.name') }}</th>
          <th class="key" colspan="{{ count($s['days']) }}">@foreach ($L as $status => $letter)<bdi>{{ $letter }} = {{ __('pdf.attendance_sheet.status.' . $status) }}</bdi>&emsp;@endforeach</th>
          <th class="key" colspan="{{ $report ? 4 : 5 }}" style="width: {{ $report ? 30 : 37.5 }}mm">{{ __('pdf.attendance_sheet.total') }}</th>
          @if ($report)<th rowspan="2" class="sum" style="width: 12.5mm">%</th>@endif</tr>
        <tr>@foreach ($s['days'] as $d => $iso)<th @class(['off-day' => isset($s['off'][$d])])><small>{{ __('pdf.attendance_sheet.days')[$iso - 1] }}</small>{{ $n($d) }}</th>@endforeach
          @foreach ($L as $letter)<th class="sum">{{ $letter }}</th>@endforeach @if (!$report)<th class="sum">%</th>@endif</tr>
      </thead>
      <tbody>
      @php($h = min(7, round(138 / max(1, count($rows)), 2)))
      @foreach ($rows as $r)
        <tr style="height: {{ $h }}mm"><td class="roll">{{ $n($r['roll']) }}</td><td @class(['name', 'long' => mb_strlen((string) $r['name']) > 26, 'longer' => mb_strlen((string) $r['name']) > 34])>{{ $r['name'] }}</td>
          @foreach ($s['days'] as $d => $iso)<td @class(['absent' => ($r['marks'][$d] ?? '') === $L['absent'], 'off-day' => isset($s['off'][$d])])>{{ $r['marks'][$d] ?? '' }}</td>@endforeach
          @if ($report)
          @foreach ($L as $status => $letter)<td class="sum">{{ $n($r[$status]) }}</td>@endforeach
          <td class="sum">{{ $r['total_days'] ? \App\Services\Attendance\MonthSheet::rate($r['percentage']) : '—' }}</td>
          @else
          @for ($k = 0; $k < 5; $k++)<td class="sum"></td>@endfor
          @endif
        </tr>
      @endforeach
      </tbody>
    </table>
    <div class="signs"><span>{{ __('pdf.attendance_sheet.sign_teacher') }}</span>@unless ($report)<span>{{ __('pdf.attendance_sheet.sign_office') }}</span>@endunless<span>{{ __('pdf.attendance_sheet.sign_head') }}</span></div>
  </section>
  @endforeach
@endforeach
@endsection
