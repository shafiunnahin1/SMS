@extends('pdf.layout')

{{-- QB.8 question paper (D66, question-bank.md §3চ): sections in order, numbered questions with marks, MCQ options ক-ঘ, creative
     parts; set B is shuffled by the controller; answers only when asked for (and bought). Printed by headless Chromium (D50).
     Maths ($...$) prints as written - no maths engine runs inside the PDF page (docs/DECISIONS.md, QB.8). --}}
@section('content')
@php($optionLabels = ['ক', 'খ', 'গ', 'ঘ', 'ঙ', 'চ'])
@php($paperColumns = (string) ($paper['columns'] ?? 'auto'))
@php($paperLayout = in_array($paperColumns, ['1', '2', '4', 'auto'], true) ? ('cols-' . $paperColumns) : 'cols-auto')
@php($paperSize = strtoupper((string) ($paper['paper'] ?? 'a4')))
@php($paperOrientation = (string) ($paper['orientation'] ?? 'portrait'))
@php($itemAnswer = fn (string $kind, array $a) => match ($kind) {
    'gap' => e(implode(' / ', (array) ($a['answers'] ?? []))),
    'match_pair' => e($a['right'] ?? ''),
    'match_triple' => e(($a['middle'] ?? '') . ' — ' . ($a['right'] ?? '')),
    'order_step' => e((string) ($a['position'] ?? '')),
    'sub_question' => \App\Support\QbRichText::html((string) ($a['answer_text'] ?? '')),
    'sub_mcq' => e($optionLabels[$a['correct'] ?? -1] ?? ''),
    'true_false' => e(($a['value'] ?? null) === true ? __('pdf.qb_paper.true') : __('pdf.qb_paper.false')),
    'multi_field' => e(implode(', ', array_map('strval', (array) ($a['values'] ?? [])))),
    default => e(collect($a['cells'] ?? [])->map(fn ($v, $c) => $c . ': ' . implode(' / ', (array) $v))->implode('; ')),
})
@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'))
<style>
  @page { size: {{ $paperSize }} {{ $paperOrientation === 'landscape' ? 'landscape' : 'portrait' }}; margin: 0.5in; }
  body { counter-reset: page; }
  .head { text-align: center; margin-bottom: 8px; } .head h2 { margin: 2px 0; font-size: 15px; }
  .meta { display: flex; justify-content: space-between; font-size: 11px; border-bottom: 1px solid #999999; padding-bottom: 4px; margin-bottom: 8px; }
  .section h3 { font-size: 13px; margin: 10px 0 2px; } .section h4.subject { font-size: 12px; margin: 8px 0 2px; text-decoration: underline; } .section .ins { font-size: 11px; font-style: italic; margin-bottom: 4px; }
  .q { margin: 6px 0; page-break-inside: avoid; } .q .row { display: flex; gap: 6px; } .q .mk { margin-inline-start: auto; font-size: 11px; white-space: nowrap; }
  .opts { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 16px; padding-inline-start: 22px; }
  .parts { padding-inline-start: 22px; } .ans { padding-inline-start: 22px; font-size: 11px; color: #333333; border-inline-start: 2px solid {{ $theme['primary_color'] }}; margin-top: 2px; }
  .text { white-space: pre-wrap; overflow-wrap: anywhere; word-break: break-word; }
  .q .text, .opts { font-size: 13px; }   {{-- one size for question and options in every layout; Bengali glyphs read small beside Latin at 12px --}}
  .cols-1, .cols-2, .cols-4, .cols-auto { column-gap: 18px; }
  .cols-1 { column-count: 1; }
  .cols-2 { column-count: 2; } .cols-2 .q { break-inside: avoid; }
  .cols-4 { column-count: 4; } .cols-4 .q { break-inside: avoid; } .cols-4 .q .text, .cols-4 .opts { font-size: 11px; }
  .cols-auto { column-count: 1; font-size: clamp(12px, 1.4vw, 13px); } .cols-auto .q .text, .cols-auto .opts { font-size: inherit; }   {{-- auto sizes with the page, never below 12px; question and options alike --}}
  .cols-auto .q { break-inside: avoid; }
  .key { page-break-before: always; } .key table { border-collapse: collapse; } .key td, .key th { border: 1px solid #000000; padding: 2px 8px; font-size: 12px; }
  .qmx-align-center { text-align: center; } .qmx-align-right { text-align: right; } .qmx-align-justify { text-align: justify; }
  table.qmx-table { border-collapse: collapse; } table.qmx-table th, table.qmx-table td { border: 1px solid #000000; padding: 2px 6px; }   {{-- D72 --}}
  .paper-page { page-break-after: always; }
  .paper-page:last-child { page-break-after: auto; }
  .paper-page::after { content: counter(page); counter-increment: page; float: right; font-size: 10px; }
</style>
<div class="head" data-paper="{{ strtolower($paperSize) }}" data-orientation="{{ $paperOrientation }}" data-columns="{{ $paperColumns }}">
  <h2>{{ $paper['title'] }}</h2>
  @if ($paper['exam_name'])<div>{{ $paper['exam_name'] }}</div>@endif
</div>
<div class="meta">
  <span>{{ __('pdf.qb_paper.set') }}: {{ $paper['set_code'] ?? $paper['set'] }}</span>
  @if ($paper['duration_minutes'])<span>{{ __('pdf.qb_paper.time') }}: {{ $paper['duration_minutes'] }} {{ __('pdf.qb_paper.minutes') }}</span>@endif
  <span>{{ __('pdf.qb_paper.full_marks') }}: {{ $n($paper['total_marks']) }}</span>
  @if ($paper['answers'])<span><strong>{{ __('pdf.qb_paper.with_answers') }}</strong></span>@endif
</div>
@if ($paper['instructions'])<div class="ins text">{{ $paper['instructions'] }}</div>@endif
<div class="{{ $paperLayout }}" data-paper="{{ strtolower($paperSize) }}" data-orientation="{{ $paperOrientation }}" data-columns="{{ $paperColumns }}" style="page-break-after: always;">
@foreach ($paper['sections'] as $s)
  <div class="section">
    <h3>{{ $s['title'] }}</h3>
    @if ($s['instruction'])<div class="ins">{{ $s['instruction'] }}</div>@endif
    @foreach ($s['items'] as $it)
      @if (!empty($it['subject']))<h4 class="subject">{{ $it['subject'] }}</h4>@endif
      @php($q = $it['question'])
      <div class="q">
        <div class="row">@if ($it['no'] !== null)<strong>{{ $it['no'] }}.</strong>@endif<span class="text">{!! \App\Support\QbRichText::html($q['question_text'], $paper['media'] ?? []) !!}</span><span class="mk">[{{ $n($it['marks']) }}]</span></div>
        @if (count($q['options']))
          <div class="opts">@foreach ($q['options'] as $o)<div>{{ $o['label'] }}) {!! \App\Support\QbRichText::html($o['content_text']) !!}@if ($paper['answers'] && !empty($o['is_correct'])) ✓@endif</div>@endforeach</div>
        @endif
        @if (count($q['creative_parts']))
          <div class="parts">@foreach ($q['creative_parts'] as $p)<div>{{ $p['part_label'] }}. {!! \App\Support\QbRichText::html($p['question_text']) !!} [{{ $n($p['marks']) }}]
            @if ($paper['answers'] && !empty($p['answer_text']))<div class="ans text">{!! \App\Support\QbRichText::html($p['answer_text']) !!}</div>@endif</div>@endforeach</div>
        @endif
        {{-- R2.1.2 (D114 (1)): structured types print their passages and parts too; answers only when asked for and allowed --}}
        @foreach ($q['stimuli'] ?? [] as $st)
          <div class="parts text">{!! \App\Support\QbRichText::html($st['content_text'] ?? '', $paper['media'] ?? []) !!}</div>
        @endforeach
        @if (count($q['items'] ?? []))
          <div class="parts">
          @foreach ($q['items'] as $k => $p)
            @php($a = $p['answer_json'] ?? null)
            @php($kind = $p['item_type'])
            <div>{{ $p['no'] ?? $k + 1 }}.
              @if ($kind === 'order_step') ( &nbsp; ) @endif
              {!! \App\Support\QbRichText::html($p['prompt_text'] ?? '') !!}
              @if (isset($p['no']) && $p['marks'] !== null) <span class="mk">[{{ $n($p['marks']) }}]</span> @endif {{-- D171: a numbered child's own marks --}}
              @if ($kind === 'gap') ________ @endif
              @if ($kind === 'true_false') ({{ __('pdf.qb_paper.true_false') }}) @endif
              @if ($kind === 'sub_mcq')
                <div class="opts">
                @foreach ($p['prompt_json']['options'] ?? [] as $oi => $ot)
                  <div>{{ $optionLabels[$oi] ?? $oi + 1 }}) {!! \App\Support\QbRichText::html((string) $ot) !!}</div>
                @endforeach
                </div>
              @endif
              @if ($kind === 'multi_field')
                @foreach ($p['prompt_json']['fields'] ?? [] as $fl)
                  <div>{{ is_array($fl) ? ($fl['label'] ?? '') : $fl }}: ________</div>
                @endforeach
              @endif
              @if ($kind === 'table_fill' && !empty($p['prompt_json']['table']['rows']))
                <table class="qmx-table">
                  @if (!empty($p['prompt_json']['table']['columns']))
                    <tr>@foreach ($p['prompt_json']['table']['columns'] as $h) <th>{{ $h }}</th> @endforeach</tr>
                  @endif
                  @foreach ($p['prompt_json']['table']['rows'] as $row)
                    <tr>@foreach ((array) $row as $cell) <td>{{ $cell ?? '________' }}</td> @endforeach</tr>
                  @endforeach
                </table>
              @endif
              @if ($paper['answers'] && is_array($a))
                <div class="ans text">{{ __('pdf.qb_paper.answer') }}: {!! $itemAnswer($kind, $a) !!}</div>
              @endif
            </div>
          @endforeach
          </div>
          @if (!empty($q['choices']))
            <div class="parts">{{ __('pdf.qb_paper.choices') }}: {{ implode(' · ', $q['choices']) }}</div>
          @endif
          @if (!empty($q['triple_choices']))
            <div class="parts">{{ __('pdf.qb_paper.choices') }}: {{ implode(' · ', $q['triple_choices']['middle']) }} | {{ implode(' · ', $q['triple_choices']['right']) }}</div>
          @endif
        @endif
        @if ($paper['answers'] && !empty($q['answer_text']))<div class="ans text">{{ __('pdf.qb_paper.answer') }}: {!! \App\Support\QbRichText::html($q['answer_text'], $paper['media'] ?? []) !!}</div>@endif
      </div>
    @endforeach
  </div>
@endforeach
</div>
{{-- D126 (4): the set's own answer key (with the answers copy of a final paper) --}}
@if (!empty($paper['answer_key']))
  <div class="key">
    <h3>{{ __('pdf.qb_paper.answer_key') }} — {{ __('pdf.qb_paper.set') }} {{ $paper['set_code'] ?? $paper['set'] }}</h3>
    <table><tr><th>{{ __('pdf.qb_paper.question_no') }}</th><th>{{ __('pdf.qb_paper.answer') }}</th></tr>
      @foreach ($paper['answer_key'] as $k)<tr><td>{{ $k['no'] }}</td><td>{{ implode(', ', $k['correct']) }}</td></tr>@endforeach
    </table>
  </div>
@endif
@endsection
