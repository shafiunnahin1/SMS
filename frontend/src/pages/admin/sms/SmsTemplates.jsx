import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import { usePageEdit } from '../../../features/admin-panel/usePageRole'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import { ErrorState } from '../../../components/StateViews'
import { Input, Select } from '../../../components/FormField'
import TextEditor from '../../../features/sms/TextEditor'

const KEY = ['sms', 'templates']
const NEW = { code: null, name: '', category: 'promotional', is_active: true, body: {} }

// D374 (4) CPL.1 /admin/sms/templates: the wording of every SMS the system writes, and the institution's own texts for its campaigns.
// A text nobody changed goes out as it always did; whether an SMS goes at all is chosen on the SMS settings page.
export default function SmsTemplates() {
  const { t } = useTranslation()
  const edit = usePageEdit()
  const [open, setOpen] = useState(null)
  const q = useQuery({ queryKey: KEY, queryFn: () => api.get('/sms/templates').then(r => r.data.data) })
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const d = q.data
  const events = [...new Set(d.system.map(s => s.event))]
  const close = () => setOpen(null)
  return (
    <div className="flex flex-col gap-4" data-testid="sms-templates">
      <PageHeader title={t('smst.title')} actions={edit && <Button onClick={() => setOpen('new')} data-action="new">{t('smst.new')}</Button>} />
      <p className="text-sm text-content-muted">{t('smst.hint')}</p>
      {open === 'new' && <Card><OwnForm row={NEW} d={d} done={close} /></Card>}
      <Card className="flex flex-col gap-2" data-testid="own-texts">
        <h2 className="font-semibold">{t('smst.own')}</h2>
        <p className="text-sm text-content-muted">{t('smst.own_hint')}</p>
        {!d.own.length ? <p className="py-2 text-sm text-content-muted">{t('smst.no_own')}</p> : (
          <ul className="flex flex-col divide-y divide-line">
            {d.own.map(r => (
              <Row key={r.code} code={r.code} name={r.name} text={d.locales.map(l => r.body[l]).find(Boolean)} open={open === r.code} toggle={() => setOpen(open === r.code ? null : r.code)}
                note={[t(`smst.category.${r.category}`), !r.is_active && t('smst.off')].filter(Boolean).join(' · ')}>
                <OwnForm row={r} d={d} done={close} readOnly={!edit} />
              </Row>
            ))}
          </ul>
        )}
      </Card>
      {events.map(event => (
        <Card key={event ?? 'none'} className="flex flex-col gap-2" data-event={event ?? 'none'}>
          <h2 className="font-semibold">{event ? t(`sms.events.names.${event}`) : t('smst.marks')}{event && d.modes[event] === 'off' && <span className="ms-2 text-xs font-normal text-content-muted">{t('smst.event_off')}</span>}</h2>
          <ul className="flex flex-col divide-y divide-line">
            {d.system.filter(s => s.event === event).map(s => (
              <Row key={s.code} code={s.code} name={s.name} text={s.body[d.locales[0]].text} open={open === s.code} toggle={() => setOpen(open === s.code ? null : s.code)}
                note={d.locales.some(l => s.body[l].changed) ? t('smst.changed') : ''}>
                <SystemForm row={s} d={d} done={close} readOnly={!edit} />
              </Row>
            ))}
          </ul>
        </Card>
      ))}
    </div>
  )
}

function Row({ code, name, text, note, open, toggle, children }) {
  return (
    <li className="py-2 flex flex-col gap-3" data-code={code}>
      <button type="button" onClick={toggle} aria-expanded={open} data-action={`text-${code}`} className="w-full text-start flex flex-col gap-1 hover:bg-surface-muted rounded-token px-2 py-1">
        <span className="flex flex-wrap items-center gap-2"><span className="font-medium break-words">{name}</span>{note && <span className="rounded-full bg-primary-soft px-2 text-xs">{note}</span>}</span>
        {!open && <span className="text-sm text-content-muted break-words" dir="auto">{text}</span>}
      </button>
      {open && children}
    </li>
  )
}

/** Save, with the server's word on what is wrong kept for the fields */
function useSave(done) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [busy, setBusy] = useState(false)
  const [errors, setErrors] = useState(null)
  const save = async (e, send) => {
    e.preventDefault(); setBusy(true); setErrors(null)
    try { await send(); await qc.invalidateQueries({ queryKey: KEY }); useUiStore.getState().addToast(t('common.saved')); done() }
    catch (err) { setErrors(err) } finally { setBusy(false) }
  }
  return { busy, errors, save }
}

function Actions({ busy, disabled, done }) {
  const { t } = useTranslation()
  return <div className="flex flex-wrap gap-2"><Button type="submit" loading={busy} disabled={disabled}>{t('common.save')}</Button><Button type="button" variant="secondary" onClick={done}>{t('common.cancel')}</Button></div>
}

function SystemForm({ row, d, done, readOnly }) {
  const of = (k) => Object.fromEntries(d.locales.map(l => [l, row.body[l][k]]))
  const [body, setBody] = useState(() => of('text'))
  const { busy, errors, save } = useSave(done)
  const same = d.locales.every(l => body[l] === row.body[l].text)
  // only the languages touched are sent, so an untouched one never becomes a change
  const send = () => api.put(`/sms/templates/${row.code}`, { body: Object.fromEntries(d.locales.filter(l => body[l] !== row.body[l].text).map(l => [l, body[l]])) })
  return (
    <form onSubmit={e => save(e, send)} className="flex flex-col gap-3 px-2">
      <TextEditor code={row.code} locales={d.locales} words={row.words} required={row.required} value={body} onChange={setBody} originals={of('original')} errors={errors} readOnly={readOnly} />
      {!readOnly && <Actions busy={busy} disabled={same} done={done} />}
    </form>
  )
}

function OwnForm({ row, d, done, readOnly = false }) {
  const { t } = useTranslation()
  const [f, setF] = useState(row)
  const { busy, errors, save } = useSave(done)
  const send = () => { const { code, ...values } = f; return code ? api.put(`/sms/templates/${code}`, values) : api.post('/sms/templates', values) }
  return (
    <form onSubmit={e => save(e, send)} className="flex flex-col gap-3 px-2" data-testid="own-form">
      <div className="grid gap-3 sm:grid-cols-2">
        <Input label={t('smst.name')} name="name" maxLength={100} value={f.name} readOnly={readOnly} onChange={e => setF({ ...f, name: e.target.value })} error={errors?.response?.data?.errors?.name?.[0]} />
        <Select label={t('smst.kind')} name="category" value={f.category} disabled={readOnly} onChange={e => setF({ ...f, category: e.target.value })} options={d.own_categories.map(c => ({ value: c, label: t(`smst.category.${c}`) }))} />
      </div>
      <TextEditor locales={d.locales} words={d.own_words} value={f.body} onChange={body => setF({ ...f, body })} errors={errors} readOnly={readOnly} />
      {f.code && <label className="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" checked={f.is_active} disabled={readOnly} onChange={e => setF({ ...f, is_active: e.target.checked })} />{t('smst.active')}</label>}
      {!readOnly && <Actions busy={busy} disabled={!f.name.trim() || !d.locales.some(l => f.body[l]?.trim())} done={done} />}
    </form>
  )
}
