import { useTranslation } from 'react-i18next'
import { ChevronDown } from 'lucide-react'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import MathText from './MathText'
import { useOwnBank } from './useOwnBank'

const LABELS = ['ক', 'খ', 'গ', 'ঘ', 'ঙ', 'চ', 'ছ', 'জ']

/** One question of a list (D133): number, code and place on top, the question with its options and parts, the answer under a button, and
 *  class, marks, difficulty and source below. The teacher's list puts a tick box in `lead`; the student's list has none (owner 2026-12-29)
 *  gives its own `body` and `answer` (BoardQuestion), and has no answer button (`onToggle`) on a question not bought. */
export default function QuestionCard({ q, no, code, chips, classes, source, lead, actions, body, answer, shown, onToggle }) {
  const { t } = useTranslation()
  const { k: ownKey } = useOwnBank()   // D390 TCH.2
  const options = q.options ?? []
  return (
    <Card className="flex flex-col gap-0 overflow-hidden !p-0 shadow-sm" data-question={q.id}>
      <header className="flex flex-wrap items-start gap-3 bg-surface-muted/40 px-4 py-3 lg:px-5 lg:py-4">
        {lead}
        <span className="flex h-9 w-9 items-center justify-center rounded-token bg-primary font-semibold text-on-primary"><Ltr>{no}</Ltr></span>
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          <Ltr className="font-semibold">{code}</Ltr>
          <div className="flex flex-wrap gap-1.5 text-xs">
            {chips.filter(Boolean).map(x => <span key={x} className="rounded-token bg-primary-soft px-2 py-0.5" dir="auto">{x}</span>)}
          </div>
        </div>
      </header>
      <div className="flex flex-col gap-3 border-t border-border-subtle px-4 py-3 lg:px-5 lg:py-4">
        {body ?? <>
        <div className="text-base leading-8"><MathText text={q.question_text} media={q.media ?? []} /></div>
        {options.length > 0 && (
          <ol className="grid gap-2 sm:grid-cols-2">
            {options.map((o, k) => (
              <li key={k} className={`flex min-h-12 items-center gap-3 rounded-token border border-border-subtle bg-surface-muted/30 px-3 py-2 ${shown && o.is_correct ? 'bg-primary-soft' : ''}`}>
                <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-surface-muted text-xs">{LABELS[k] ?? k + 1}</span>
                <MathText text={o.content_text} />
              </li>
            ))}
          </ol>
        )}
        {(q.creative_parts ?? []).length > 0 && <ol className="flex flex-col gap-1">{q.creative_parts.map(p => <li key={p.part_label}><span className="font-medium">{p.part_label}.</span> <MathText text={p.question_text} /></li>)}</ol>}
        </>}
        <div className="flex flex-wrap items-center gap-2">
          {onToggle && <Button variant="secondary" onClick={onToggle} aria-expanded={shown} data-action="toggle-answer">
            {shown ? t('qbaq.hide_answer') : t('qbaq.show_answer')}<ChevronDown aria-hidden="true" className="h-4 w-4" />
          </Button>}
          {actions}
        </div>
        {shown && (q.unlocked ? (
          <div className="flex flex-col gap-2 rounded-token bg-primary-soft p-3 text-sm" data-testid="qb-answer">
            {answer ?? <>
            {options.some(o => o.is_correct) && <div><p className="font-semibold">{t('qbaq.correct')}</p><div className="flex flex-wrap gap-2">{options.map((o, k) => o.is_correct && <span key={k}>{LABELS[k]} <MathText text={o.content_text} /></span>)}</div></div>}
            {q.answer_text && <div><p className="font-semibold">{t('qb.answer')}</p><MathText text={q.answer_text} /></div>}
            {q.explanation_text && <div><p className="font-semibold">{t('qbaq.explanation')}</p><MathText text={q.explanation_text} /></div>}
            </>}
          </div>
        ) : <p className="text-sm text-content-muted" role="status">{t(ownKey('qbaq.locked'))}</p>)}
      </div>
      <footer className="flex flex-wrap items-center gap-3 border-t border-border-subtle bg-surface-muted/50 px-4 py-3 lg:px-5 text-xs text-content-muted">
        <span>{t('qbaq.class')}: {classes || '—'}</span>
        <span>{t('qbaq.marks')}: <Ltr>{q.marks}</Ltr></span>
        <span>{t('qbaq.difficulty')}: {t(`qbaq.level.${q.difficulty}`)}</span>
        <span className="flex-1" aria-hidden="true" />
        <span className="rounded-token bg-surface-muted px-2 py-0.5" dir="auto" data-testid="qb-sources">{source || t('qbaq.no_source')}</span>
      </footer>
    </Card>
  )
}
