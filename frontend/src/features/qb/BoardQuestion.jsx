import { useTranslation } from 'react-i18next'
import MathText from './MathText'
import { fromQuestion, StructuredAnswers, StructuredPreview } from './Structured'
import { questionTextWithGapHints, questionTextWithoutRepeatedParts } from './questionText'

// Owner 2026-12-29: a student reads each question as the board's paper has it - a creative question is its stem and then the parts with
// their marks at the line's end; an MCQ has its options (ক) (খ) (গ) (ঘ) in columns, or (a) (b) (c) (d) in English; an English question has its
// passage, word box, gaps, table or matching columns, as in the Super Admin's list. The answer is drawn apart (BoardAnswer).
const LABELS = { bn: ['ক', 'খ', 'গ', 'ঘ', 'ঙ', 'চ', 'ছ', 'জ'], en: ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'] }
const labels = (english) => (k) => LABELS[english ? 'en' : 'bn'][k] ?? String(k + 1)
const marksOf = (m, english) => (Number(m) > 0 ? Number(m).toLocaleString(english ? 'en-US' : 'bn-BD') : null)
const columnsFor = (options) => {
  const longest = Math.max(0, ...options.map(o => String(o.content_text ?? '').replace(/\\[a-z]+|[{}$\\()]/gi, '').length))
  return longest <= 14 ? 'grid-cols-2 lg:grid-cols-4' : longest <= 45 ? 'sm:grid-cols-2' : ''
}
const useTitles = (type, english) => {
  const { t } = useTranslation()
  return english && type?.slug === 'seen_passage' ? { mcqs: t('qbaq.english_mcq_instructions'), subs: t('qbaq.english_written_instructions') } : undefined
}

export function BoardQuestion({ q, type, english = false }) {
  const titles = useTitles(type, english)
  const media = q.media ?? []
  const structure = type?.structure
  const label = labels(english)
  if (structure) {
    const text = structure === 'gap' ? '' : questionTextWithoutRepeatedParts(q, structure)
    return (
      <div className="flex flex-col gap-3 text-base leading-8 [overflow-wrap:anywhere]" dir="auto" data-testid="qb-board">
        {text && <div><MathText text={text} media={media} /></div>}
        <StructuredPreview structure={structure} s={fromQuestion(q)} questionText={structure === 'gap' ? q.question_text : ''} media={media} showAnswers={false} sectionTitles={titles}
          optionLabel={label} choices={q.choices} tripleChoices={q.triple_choices} />
      </div>
    )
  }
  const stimuli = (q.stimuli ?? []).filter(s => s.content_text)
  const options = q.options ?? []
  return (
    <div className="flex flex-col gap-2 text-base leading-8 [overflow-wrap:anywhere]" dir="auto" data-testid="qb-board">
      {stimuli.map(s => <div key={s.id} className={s.label === 'word_box' ? 'rounded-token bg-surface-muted p-2' : ''}><MathText text={s.content_text} media={media} /></div>)}
      <div><MathText text={questionTextWithGapHints(q.question_text, q.items)} media={media} /></div>
      {options.length > 0 && (
        <ol className={`grid gap-x-6 gap-y-1 ps-1 ${columnsFor(options)}`} data-testid="qb-board-options">
          {options.map((o, k) => <li key={k} className="flex min-w-0 gap-2"><span className="shrink-0">({label(k)})</span><span className="min-w-0"><MathText text={o.content_text} media={media} /></span></li>)}
        </ol>
      )}
      {(q.creative_parts ?? []).length > 0 && (
        <ol className="flex flex-col gap-1" data-testid="qb-board-parts">
          {q.creative_parts.map(p => (
            <li key={p.part_label} className="flex gap-2"><span className="shrink-0">{p.part_label}.</span><span className="min-w-0 flex-1"><MathText text={p.question_text} media={media} /></span>
              <span className="shrink-0 ps-3">{marksOf(p.marks, english)}</span></li>
          ))}
        </ol>
      )}
      {(q.items ?? []).some(i => i.prompt_text) && <ol className="flex flex-col gap-1">{q.items.map((it, k) => it.prompt_text && <li key={k}>({LABELS.en[k] ?? k + 1}) <MathText text={it.prompt_text} media={media} /></li>)}</ol>}
    </div>
  )
}

/** The answer and the explanation of a question this student may open (the server sends neither otherwise) */
export function BoardAnswer({ q, type, english = false }) {
  const { t } = useTranslation()
  const titles = useTitles(type, english)
  const media = q.media ?? []
  const label = labels(english)
  const right = (q.options ?? []).map((o, k) => ({ ...o, k })).filter(o => o.is_correct)
  const part = (title, text) => text && <div><p className="font-semibold">{title}</p><MathText text={text} media={media} /></div>
  return <>
    {type?.structure ? <StructuredAnswers s={fromQuestion(q)} media={media} sectionTitles={titles} optionLabel={label} />
      : (q.items ?? []).some(i => i.answer_json?.answers) && <ol>{q.items.map((it, k) => it.answer_json?.answers && <li key={k}>({LABELS.en[k] ?? k + 1}) {it.answer_json.answers.filter(Boolean).join(', ')}</li>)}</ol>}
    {right.length > 0 && <div><p className="font-semibold">{t('qbaq.correct')}</p>{right.map(o => <div key={o.k}>({label(o.k)}) <MathText text={o.content_text} media={media} /></div>)}</div>}
    {(q.creative_parts ?? []).map(p => p.answer_text && <div key={p.part_label} className="flex gap-2"><span className="shrink-0 font-semibold">{p.part_label}.</span><div className="min-w-0"><MathText text={p.answer_text} media={media} /></div></div>)}
    {part(t('qb.answer'), q.answer_text)}
    {part(t('qbaq.explanation'), q.explanation_text)}
  </>
}
