@extends('pdf.layout')

{{-- D307 AY.6: the roll list of a class in a coming academic year (roll, student, ID, group, section) --}}
@section('content')
<style>
  table.rolls { width: 100%; border-collapse: collapse; }
  table.rolls th, table.rolls td { border: 1px solid #000000; padding: 4px 6px; text-align: start; }
  table.rolls th { background: {{ $theme['primary_color'] }}; color: #ffffff; }
  table.rolls td.num, table.rolls th.num { text-align: end; }
</style>
<h2>{{ __('pdf.roll_list.title') }} — {{ $program->name }} ({{ $year->name }})</h2>
<table class="rolls">
  <thead><tr><th class="num">{{ __('pdf.roll_list.roll') }}</th><th>{{ __('pdf.roll_list.student') }}</th><th>{{ __('pdf.roll_list.id') }}</th>
    <th>{{ __('pdf.roll_list.group') }}</th><th>{{ __('pdf.roll_list.section') }}</th></tr></thead>
  <tbody>
  @foreach ($rows as $r)
    <tr><td class="num">{{ $r['roll_no'] ?? '—' }}</td><td>{{ $r['student']['name'] }}</td><td>{{ $r['student']['student_id'] }}</td>
      <td>{{ $r['group']['name'] ?? '' }}</td><td>{{ \App\Support\SectionName::own($r['batch']['id'] ?? null) }}</td></tr>
  @endforeach
  </tbody>
</table>
@endsection
