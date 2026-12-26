import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtMoney } from '../../i18n/format'
import { LOCALES } from '../../i18n/locales'
import Button from '../../components/Button'
import { Textarea } from '../../components/FormField'

const firstError = (err, key) => err?.response?.data?.errors?.[key]?.[0]

// D374 (4) CPL.1: the text of one SMS, one language at a time. A word is put in with a tap; below it stands the SMS as the phone would
// show it, with its parts and price (the server counts them). `originals`: the texts of before, for a system SMS.
export default function TextEditor({ code = null, locales, words, required = [], value, onChange, originals = null, errors, readOnly = false }) {
  const { t } = useTranslation()
  const [loc, setLoc] = useState(locales.find(l => value[l]) ?? locales[0])
  const area = useRef(null)
  const text = value[loc] ?? ''
  const set = (v) => onChange({ ...value, [loc]: v })
  const insert = (word) => {
    const el = area.current
    const [from, to] = el ? [el.selectionStart, el.selectionEnd] : [text.length, text.length]
    set(`${text.slice(0, from)}{${word}}${text.slice(to)}`)
    requestAnimationFrame(() => { el?.focus(); el?.setSelectionRange(from + word.length + 2, from + word.length + 2) })
  }
  const changed = originals && text !== originals[loc]
  return (
    <div className="flex flex-col gap-3" data-testid="text-editor">
      {locales.length > 1 && (
        <div className="flex flex-wrap gap-2" role="group" aria-label={t('smst.language')}>
          {locales.map(l => <Button key={l} type="button" variant={l === loc ? 'primary' : 'secondary'} aria-pressed={l === loc} onClick={() => setLoc(l)} data-lang={l}>{LOCALES[l].label}{firstError(errors, `body.${l}`) ? ' !' : ''}</Button>)}
        </div>
      )}
      <Textarea ref={area} label={t('smst.text')} name={`body_${loc}`} rows={4} maxLength={1000} value={text} readOnly={readOnly} onChange={e => set(e.target.value)} error={firstError(errors, `body.${loc}`) ?? firstError(errors, 'body')} />
      {!readOnly && words.length > 0 && (
        <div className="flex flex-col gap-1">
          <p className="text-xs text-content-muted">{t('smst.words_hint')}</p>
          <div className="flex flex-wrap gap-2">
            {words.map(w => <button key={w.word} type="button" onClick={() => insert(w.word)} data-word={w.word} data-write className="rounded-token border border-line bg-surface px-2 py-1 text-xs hover:bg-surface-muted">{w.label}{required.includes(w.word) ? ' *' : ''}</button>)}
          </div>
          {required.length > 0 && <p className="text-xs text-content-muted">{t('smst.required_hint')}</p>}
        </div>
      )}
      {!readOnly && <Preview code={code} locale={loc} text={text} />}
      {changed && (
        <div className="rounded-token bg-surface-muted p-3 text-sm flex flex-col gap-2" data-testid="original">
          <p className="text-xs text-content-muted">{t('smst.original')}</p>
          <p dir="auto" className="whitespace-pre-wrap break-words">{originals[loc]}</p>
          {!readOnly && <div><Button type="button" variant="secondary" onClick={() => set(originals[loc])} data-action="reset">{t('smst.reset')}</Button></div>}
        </div>
      )}
    </div>
  )
}

function Preview({ code, locale, text }) {
  const { t } = useTranslation()
  const ui = useLocale()
  const [asked, setAsked] = useState(text)
  useEffect(() => { const id = setTimeout(() => setAsked(text), 500); return () => clearTimeout(id) }, [text])
  const q = useQuery({ queryKey: ['sms', 'preview', code, locale, asked], enabled: asked.trim() !== '', retry: false,
    queryFn: () => api.post('/sms/templates/preview', { code, locale, text: asked }).then(r => r.data.data) })
  if (!asked.trim()) return null
  if (q.isError) return <p className="text-sm text-red-600" data-testid="preview-error">{firstError(q.error, `body.${locale}`) ?? q.error.response?.data?.message}</p>
  if (!q.data) return null
  const d = q.data
  return (
    <div className="rounded-token border border-line p-3 text-sm flex flex-col gap-1" data-testid="preview">
      <p className="text-xs text-content-muted">{t('smst.preview')}</p>
      <p dir="auto" className="whitespace-pre-wrap break-words">{d.text}</p>
      <p className={d.parts > d.max_parts ? 'text-red-600' : 'font-medium'}>{t('smst.parts', { count: d.parts })}{d.cost !== null ? ` · ${fmtMoney(d.cost, ui.locale)}` : ''}{d.parts > d.max_parts ? ` · ${t('smst.over', { max: d.max_parts })}` : ''}</p>
      {locale !== 'en' && d.encoding === 'unicode' && <p className="text-xs text-content-muted">{t('smst.unicode')}</p>}
    </div>
  )
}
