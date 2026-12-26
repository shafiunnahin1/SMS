import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import { useTerms } from '../../../hooks/useTerms'
import { useLocale } from '../../../ui/I18nProvider'
import { fmtDate, fmtMoney, fmtNumber, fmtTime } from '../../../i18n/format'
import { usePageEdit } from '../../../features/admin-panel/usePageRole'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import Ltr from '../../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Input, Select } from '../../../components/FormField'
import TextEditor from '../../../features/sms/TextEditor'

const KEY = ['sms', 'campaigns']
const NEW = { title: '', template_id: null, body: '', audience: { type: 'all_parents' } }
const RUNNING = ['scheduled', 'sending']
const firstError = (err, key) => err?.response?.data?.errors?.[key]?.[0]
const latin = (v) => v.replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/\D/g, '')

// D374 (5) CPL.2 /admin/sms/campaigns: one SMS for many people. Write, then see the recipients and the cost, then send now or at a set
// time; nothing goes before that second step.
export default function SmsCampaigns() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const edit = usePageEdit()
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState(null)       // a campaign's id
  const [form, setForm] = useState(null)       // the draft being written
  const q = useQuery({ queryKey: [...KEY, page], queryFn: () => api.get('/sms/campaigns', { params: { page } }).then(r => r.data), placeholderData: keepPreviousData,
    refetchInterval: (s) => (s.state.data?.data.campaigns.some(c => c.status === 'sending') ? 10000 : false) })
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const { campaigns, options } = q.data.data
  const when = (c) => (c.scheduled_at ? `${fmtDate(c.scheduled_at, locale)} ${fmtTime(c.scheduled_at, locale)}` : '')
  return (
    <div className="flex flex-col gap-4" data-testid="sms-campaigns">
      <PageHeader title={t('smsc.title')} actions={edit && !form && <Button onClick={() => { setForm(NEW); setOpen(null) }} data-action="new">{t('smsc.new')}</Button>} />
      <p className="text-sm text-content-muted">{t('smsc.hint')}</p>
      {form && <Card><DraftForm key={form.id ?? 'new'} draft={form} options={options} done={(id) => { setForm(null); setOpen(id ?? null) }} /></Card>}
      <Card>
        {!campaigns.length ? <EmptyState title={t('smsc.none')} /> : (
          <ul className="flex flex-col divide-y divide-line">
            {campaigns.map(c => (
              <li key={c.id} className="py-2 flex flex-col gap-3" data-campaign={c.id} data-status={c.status}>
                <button type="button" onClick={() => setOpen(open === c.id ? null : c.id)} aria-expanded={open === c.id} data-action={`open-${c.id}`} className="w-full text-start flex flex-col gap-1 hover:bg-surface-muted rounded-token px-2 py-1">
                  <span className="flex flex-wrap items-center gap-2">
                    <span className="font-medium break-words">{c.title}</span>
                    <span className={`rounded-full px-2 text-xs ${c.status === 'draft' || c.status === 'cancelled' ? 'bg-surface-muted text-content-muted' : 'bg-primary-soft'}`}>{t(`smsc.st.${c.status}`)}</span>
                  </span>
                  <span className="text-sm text-content-muted break-words">{[c.audience_label, when(c), c.recipients > 0 && t('smsc.sent_of', { sent: fmtNumber(c.sent, locale), total: fmtNumber(c.recipients, locale) })].filter(Boolean).join(' · ')}</span>
                  {c.stopped && <span className="text-sm text-red-600">{t(`smsc.stopped.${c.stopped}`)}</span>}
                </button>
                {open === c.id && (c.status === 'draft'
                  ? <Review c={c} edit={edit} change={() => { setOpen(null); setForm(c) }} />
                  : <Report c={c} edit={edit} />)}
              </li>
            ))}
          </ul>
        )}
        <Pager meta={q.data.meta} set={setPage} />
      </Card>
    </div>
  )
}

function Pager({ meta, set }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  if (!meta || meta.last_page < 2) return null
  return (
    <div className="flex flex-wrap items-center gap-2 pt-3 text-sm">
      <Button variant="secondary" disabled={meta.page <= 1} onClick={() => set(meta.page - 1)} data-action="page-before">{t('smsc.before')}</Button>
      <span>{fmtNumber(meta.page, locale)} / {fmtNumber(meta.last_page, locale)}</span>
      <Button variant="secondary" disabled={meta.page >= meta.last_page} onClick={() => set(meta.page + 1)} data-action="page-after">{t('smsc.after')}</Button>
    </div>
  )
}

/** Step 1: to whom and what. Saved as a draft; nothing is sent. */
function DraftForm({ draft, options, done }) {
  const { t } = useTranslation()
  const terms = useTerms()
  const qc = useQueryClient()
  const [f, setF] = useState(draft)
  const [busy, setBusy] = useState(false)
  const [errors, setErrors] = useState(null)
  const { type, ids = [] } = f.audience
  const chooses = type === 'program' || type === 'batch'
  const programs = useQuery({ queryKey: ['programs'], queryFn: () => api.get('/programs').then(r => r.data.data), enabled: type === 'program' })
  const batches = useQuery({ queryKey: ['batches', {}], queryFn: () => api.get('/batches').then(r => r.data.data), enabled: type === 'batch' })
  const list = type === 'program' ? programs.data : batches.data
  const audience = options.audiences.find(a => a.type === type)
  const toggle = (id) => setF({ ...f, audience: { type, ids: ids.includes(id) ? ids.filter(x => x !== id) : [...ids, id] } })
  const pick = (id) => { const tpl = options.templates.find(x => String(x.id) === id); setF({ ...f, template_id: tpl?.id ?? null, body: tpl?.text ?? f.body }) }
  const save = async (e) => {
    e.preventDefault(); setBusy(true); setErrors(null)
    try {
      const r = await api.post('/sms/campaigns', { id: f.id, title: f.title, template_id: f.template_id, body: f.body, audience: f.audience })
      await qc.invalidateQueries({ queryKey: KEY })
      done(r.data.data.id)
    } catch (err) { setErrors(err) } finally { setBusy(false) }
  }
  return (
    <form onSubmit={save} className="flex flex-col gap-3" data-testid="campaign-form">
      <div className="grid gap-3 sm:grid-cols-2">
        <Input label={t('smsc.name')} name="title" maxLength={120} hint={t('smsc.name_hint')} value={f.title} onChange={e => setF({ ...f, title: e.target.value })} error={firstError(errors, 'title')} />
        <Select label={t('smsc.to')} name="audience" value={type} onChange={e => setF({ ...f, audience: { type: e.target.value } })} options={options.audiences.map(a => ({ value: a.type, label: a.label }))} />
      </div>
      {chooses && (
        <fieldset className="flex flex-col gap-2" data-testid="audience-list">
          <legend className="text-sm font-medium pb-1">{terms(type)}</legend>
          {!list ? <Loader type="skeleton" rows={2} /> : (
            <div className="flex flex-wrap gap-2">
              {list.map(x => (
                <label key={x.id} className="flex items-center gap-2 rounded-token border border-line px-2 py-1 text-sm">
                  <input type="checkbox" name={`place-${x.id}`} checked={ids.includes(x.id)} onChange={() => toggle(x.id)} />{type === 'batch' ? `${x.program?.name ?? ''} ${x.name}`.trim() : x.name}
                </label>
              ))}
            </div>
          )}
          {firstError(errors, 'audience.ids') && <p className="text-sm text-red-600">{firstError(errors, 'audience.ids')}</p>}
        </fieldset>
      )}
      {options.templates.length > 0 && <Select label={t('smsc.template')} name="template_id" placeholder={t('smsc.no_template')} value={f.template_id ?? ''} onChange={e => pick(e.target.value)} options={options.templates.map(x => ({ value: x.id, label: x.name }))} />}
      <TextEditor locales={[options.locale]} words={audience?.words ?? []} value={{ [options.locale]: f.body }} onChange={v => setF({ ...f, body: v[options.locale] })} errors={errors} />
      <div className="flex flex-wrap gap-2">
        <Button type="submit" loading={busy} disabled={!f.title.trim() || !f.body.trim() || (chooses && !ids.length)} data-action="to-review">{t('smsc.to_review')}</Button>
        <Button type="button" variant="secondary" onClick={() => done(f.id)}>{t('common.cancel')}</Button>
      </div>
      <p className="text-xs text-content-muted">{t('smsc.not_yet')}</p>
    </form>
  )
}

/** Step 2: who, how much and what it costs; then send, now or later */
function Review({ c, edit, change }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [later, setLater] = useState(false)
  const [at, setAt] = useState('')
  const [typed, setTyped] = useState('')
  const [busy, setBusy] = useState(false)
  const [errors, setErrors] = useState(null)
  const q = useQuery({ queryKey: [...KEY, 'estimate', c.id, c.body, c.audience], enabled: edit, gcTime: 0, queryFn: () => api.post(`/sms/campaigns/${c.id}/estimate`).then(r => r.data.data) })
  const n = (v) => fmtNumber(v, locale)
  const Text = <p dir="auto" className="whitespace-pre-wrap break-words rounded-token bg-surface-muted p-3 text-sm">{q.data?.sample ?? c.body}</p>
  if (!edit) return <div className="px-2">{Text}</div>
  if (q.isPending) return <Loader type="skeleton" rows={3} />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const e = q.data
  const problem = !e.recipients ? t('smsc.problem.nobody') : !e.enabled ? t('smsc.problem.off') : !e.enough ? t('smsc.problem.balance') : null
  const quiet = new Date(e.goes_at) - Date.now() > 5 * 60000
  const act = async (path, body, words) => {
    setBusy(true); setErrors(null)
    try { const r = await api.post(`/sms/campaigns/${c.id}/${path}`, body); if (words) useUiStore.getState().addToast(words(r.data.data)); await qc.invalidateQueries({ queryKey: KEY }) }
    catch (err) { setErrors(err) } finally { setBusy(false) }
  }
  const go = () => act(later ? 'schedule' : 'send', { ...(e.typed ? { confirm: latin(typed) } : {}), ...(later ? { scheduled_at: at } : {}) },
    d => (d.status === 'scheduled' ? t('smsc.will_go', { at: `${fmtDate(d.scheduled_at, locale)} ${fmtTime(d.scheduled_at, locale)}` }) : t('smsc.started')))
  const ask = () => (e.typed ? go() : useUiStore.getState().openConfirm({ title: t('smsc.ask', { count: n(e.recipients) }), description: e.cost !== null ? t('smsc.ask_cost', { cost: fmtMoney(e.cost, locale) }) : '', confirmLabel: later ? t('smsc.set') : t('smsc.send'), onConfirm: go }))
  const drop = () => useUiStore.getState().openConfirm({ title: t('smsc.drop'), type: 'danger', confirmLabel: t('smsc.drop_yes'), onConfirm: () => act('cancel') })
  return (
    <div className="flex flex-col gap-3 px-2" data-testid="review">
      {Text}
      {e.sample && /\{\w+\}/.test(c.body) && <p className="text-xs text-content-muted">{t('smsc.sample_hint')}</p>}
      <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <Fact label={t('smsc.recipients')} value={n(e.recipients)} />
        <Fact label={t('smsc.parts')} value={n(e.parts)} />
        <Fact label={t('smsc.cost')} value={e.cost === null ? t('smsc.free') : fmtMoney(e.cost, locale)} />
        {e.balance !== null && <Fact label={t('smsc.balance')} value={fmtMoney(e.balance, locale)} />}
      </dl>
      {e.refused > 0 && <p className="text-sm text-content-muted">{t('smsc.refused', { count: e.refused, n: n(e.refused) })}</p>}
      {e.no_number > 0 && <p className="text-sm text-content-muted">{t('smsc.no_number', { count: e.no_number, n: n(e.no_number) })}</p>}
      {problem ? <p className="text-sm text-red-600" data-testid="problem">{problem}</p> : (
        <>
          <div className="flex flex-wrap gap-4 text-sm" role="radiogroup" aria-label={t('smsc.when')}>
            <label className="flex items-center gap-2"><input type="radio" name="when" checked={!later} onChange={() => setLater(false)} />{t('smsc.now')}</label>
            <label className="flex items-center gap-2"><input type="radio" name="when" value="later" checked={later} onChange={() => setLater(true)} />{t('smsc.later')}</label>
          </div>
          {later && <div className="sm:w-72"><Input label={t('smsc.at')} name="scheduled_at" type="datetime-local" ltr value={at} onChange={ev => setAt(ev.target.value)} error={firstError(errors, 'scheduled_at')} /></div>}
          <p className="text-xs text-content-muted">{!later && quiet ? t('smsc.quiet_now', { at: `${fmtDate(e.goes_at, locale)} ${fmtTime(e.goes_at, locale)}` }) : t('smsc.quiet')}</p>
          {e.typed && <div className="sm:w-72"><Input label={t('smsc.type_count', { n: n(e.recipients) })} name="confirm" inputMode="numeric" value={typed} onChange={ev => setTyped(ev.target.value)} error={firstError(errors, 'confirm')} /></div>}
        </>
      )}
      <div className="flex flex-wrap gap-2">
        {!problem && <Button onClick={ask} loading={busy} disabled={(later && !at) || (e.typed && latin(typed) !== String(e.recipients))} data-action="launch">{later ? t('smsc.set') : t('smsc.send')}</Button>}
        <Button variant="secondary" onClick={change} disabled={busy} data-action="change">{t('smsc.change')}</Button>
        <Button write variant="secondary" onClick={drop} disabled={busy} data-action="drop">{t('smsc.drop_yes')}</Button>
      </div>
    </div>
  )
}

function Fact({ label, value }) {
  return <div className="rounded-token border border-line p-2"><dt className="text-xs text-content-muted">{label}</dt><dd className="font-semibold">{value}</dd></div>
}

/** What became of it: how many went, and each phone that did not get it */
function Report({ c, edit }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const q = useQuery({ queryKey: [...KEY, 'report', c.id, status, page, c.sent, c.failed, c.status], placeholderData: keepPreviousData,
    queryFn: () => api.get(`/sms/campaigns/${c.id}/report`, { params: { status: status || undefined, page } }).then(r => r.data) })
  if (q.isPending) return <Loader type="skeleton" rows={3} />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const n = (v) => fmtNumber(v, locale)
  const { rows, cost } = q.data.data
  const stop = () => useUiStore.getState().openConfirm({ title: t(`smsc.stop_ask.${c.status}`), type: 'danger', confirmLabel: t(`smsc.stop.${c.status}`),
    onConfirm: async () => { try { await api.post(`/sms/campaigns/${c.id}/cancel`) } catch { /* the interceptor shows the error */ } await qc.invalidateQueries({ queryKey: KEY }) } })
  return (
    <div className="flex flex-col gap-3 px-2" data-testid="report">
      <p dir="auto" className="whitespace-pre-wrap break-words rounded-token bg-surface-muted p-3 text-sm">{c.body}</p>
      <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <Fact label={t('smsc.recipients')} value={n(c.recipients)} /><Fact label={t('smsc.sent')} value={n(c.sent)} />
        <Fact label={t('smsc.failed')} value={n(c.failed)} /><Fact label={t('smsc.spent')} value={fmtMoney(cost, locale)} />
      </dl>
      {edit && RUNNING.includes(c.status) && <div><Button write variant="secondary" onClick={stop} data-action="stop">{t(`smsc.stop.${c.status}`)}</Button></div>}
      {c.status !== 'scheduled' && (
        <>
          <Select label={t('smsc.show')} name="report_status" placeholder={t('common.all')} value={status} onChange={e => { setStatus(e.target.value); setPage(1) }} className="sm:w-56" options={['sent', 'failed'].map(s => ({ value: s, label: t(`smsc.${s}`) }))} />
          {!rows.length ? <p className="text-sm text-content-muted">{t('smsc.no_rows')}</p> : (
            <ul className="flex flex-col divide-y divide-line text-sm" data-testid="report-rows">
              {rows.map(r => (
                <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-1">
                  <Ltr>{r.phone}</Ltr>
                  <span className={r.status === 'failed' ? 'text-red-600' : ''}>{r.status === 'failed' ? t(`smsc.why.${r.error}`, { defaultValue: t('smsc.failed') }) : t('smsc.sent')} · {fmtDate(r.at, locale)} {fmtTime(r.at, locale)}</span>
                </li>
              ))}
            </ul>
          )}
          <Pager meta={q.data.meta} set={setPage} />
          <p className="text-xs text-content-muted">{t('smsc.delivery_hint')}</p>
        </>
      )}
    </div>
  )
}
