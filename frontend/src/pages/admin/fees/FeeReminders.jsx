import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import { useLocale } from '../../../ui/I18nProvider'
import { useTerms } from '../../../hooks/useTerms'
import { fmtDate, fmtMoney, fmtNumber, fmtTime } from '../../../i18n/format'
import { usePageEdit } from '../../../features/admin-panel/usePageRole'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import DataTable from '../../../components/DataTable'
import Loader from '../../../components/Loader'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Input, Select } from '../../../components/FormField'
import AutoReminders, { ChooseFor, useAuto, useIsAdmin } from '../../../features/fees/AutoReminders'
import { Fact, firstError, Pager } from '../../../features/sms/CampaignParts'
import { batchName } from '../../../lib/batchLabel'

const KEY = ['fees', 'reminders']
const digits = (v) => v.replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).trim()

// D377 DUE.1 /admin/fees/reminders: who has unpaid fees; everybody or some are ticked. The bell and push go first and are free; the SMS goes
// after some days only to who has not opened the message, or at once to all, or not at all. Its cost is seen before anything is sent.
export default function FeeReminders() {
  const { t } = useTranslation()
  const edit = usePageEdit()
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState(null)
  const q = useQuery({ queryKey: [...KEY, 'runs', page], queryFn: () => api.get('/fees/reminders', { params: { page } }).then(r => r.data), placeholderData: keepPreviousData,
    refetchInterval: (s) => (s.state.data?.data.reminders.some(c => c.status === 'sending') ? 10000 : false) })
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const { reminders, options } = q.data.data
  return (
    <div className="flex flex-col gap-4" data-testid="fee-reminders">
      <PageHeader title={t('duer.title')} />
      <p className="text-sm text-content-muted">{t('duer.hint')}</p>
      <AutoReminders options={options} />
      <Owing options={options} edit={edit} done={(id) => { setPage(1); setOpen(id) }} />
      <Card>
        <h2 className="font-semibold pb-2">{t('duer.before')}</h2>
        {!reminders.length ? <EmptyState title={t('duer.none')} /> : (
          <ul className="flex flex-col divide-y divide-line">
            {reminders.map(c => <li key={c.id} className="py-2 flex flex-col gap-3" data-reminder={c.id}><Run c={c} open={open === c.id} toggle={() => setOpen(open === c.id ? null : c.id)} edit={edit} /></li>)}
          </ul>
        )}
        <Pager meta={q.data.meta} set={setPage} />
      </Card>
    </div>
  )
}

/** the list: a class at a time from the server, so a whole school never waits for one long answer */
function Owing({ options, edit, done }) {
  const { choices } = useAuto()
  const admin = useIsAdmin()
  const { t } = useTranslation()
  const { locale } = useLocale()
  const terms = useTerms()
  const [f, setF] = useState({ program: '', batch: '', min: '' })
  const [asked, setAsked] = useState(null)
  const [step, setStep] = useState(null)
  const [picked, setPicked] = useState(() => new Set())
  const programs = useQuery({ queryKey: ['programs'], queryFn: () => api.get('/programs').then(r => r.data.data) })
  const batches = useQuery({ queryKey: ['batches', {}], queryFn: () => api.get('/batches').then(r => r.data.data) })
  const list = useQuery({ queryKey: [...KEY, 'students', asked], enabled: Boolean(asked), gcTime: 0, staleTime: Infinity, queryFn: async ({ signal }) => {
    const ids = asked.program ? [asked.program] : programs.data.map(p => p.id)
    const rows = []
    for (const [i, id] of ids.entries()) {
      if (ids.length > 1) setStep({ n: i + 1, total: ids.length })
      const seen = new Set(rows.map(r => r.id))
      rows.push(...(await api.get('/fees/reminders/students', { signal, params: { program_id: id, batch_id: asked.batch || undefined, min: digits(asked.min) || undefined } })).data.data.filter(r => !seen.has(r.id)))
    }
    return rows
  } })
  const n = (v) => fmtNumber(v, locale)
  const show = (e) => { e.preventDefault(); if (!programs.data) return; setPicked(new Set()); setStep(null); setAsked({ ...f, at: Date.now() }) }
  const rows = list.data ?? []
  const all = rows.length > 0 && picked.size === rows.length
  const toggle = (id) => setPicked(old => { const s = new Set(old); if (!s.delete(id)) s.add(id); return s })
  const chosen = rows.filter(r => picked.has(r.id))
  return (
    <Card>
      <form onSubmit={show} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 items-end" data-testid="due-filter">
        <Select label={terms('program')} name="program" placeholder={t('common.all')} value={f.program} onChange={e => setF({ ...f, program: e.target.value, batch: '' })} options={(programs.data ?? []).map(p => ({ value: p.id, label: p.name }))} />
        {f.program && <Select label={terms('batch')} name="batch" placeholder={t('common.all')} value={f.batch} onChange={e => setF({ ...f, batch: e.target.value })} options={(batches.data ?? []).filter(b => String(b.program_id ?? b.program?.id) === String(f.program)).map(b => ({ value: b.id, label: batchName(b) }))} />}
        <Input label={t('duer.min')} name="min" inputMode="decimal" ltr value={f.min} onChange={e => setF({ ...f, min: e.target.value })} />
        <div><Button type="button" onClick={show} loading={list.isFetching} disabled={!programs.data} data-action="show-dues">{t('duer.show')}</Button></div>
      </form>
      {asked && list.isPending && <div className="pt-4">{step && <p className="pb-2 text-sm text-content-muted" role="status">{t('duer.loading', { n: n(step.n), total: n(step.total) })}</p>}<Loader type="skeleton" rows={4} /></div>}
      {asked && list.isError && <ErrorState onRetry={list.refetch} />}
      {list.data && !rows.length && <EmptyState title={t('duer.nobody')} />}
      {rows.length > 0 && (
        <div className="flex flex-col gap-3 pt-4">
          <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
            {edit && <label className="flex items-center gap-2 font-medium"><input type="checkbox" name="pick-all" checked={all} onChange={() => setPicked(all ? new Set() : new Set(rows.map(r => r.id)))} />{t('duer.pick_all', { n: n(rows.length) })}</label>}
            <span data-testid="picked">{edit ? t('duer.picked', { n: n(picked.size), sum: fmtMoney(sum(chosen), locale) }) : t('duer.total', { n: n(rows.length), sum: fmtMoney(sum(rows), locale) })}</span>
          </div>
          {edit && <Send ids={[...picked]} options={options} done={(id) => { setPicked(new Set()); done(id) }} />}
          {admin && picked.size > 0 && <ChooseFor ids={[...picked]} />}
          <DataTable data={rows} columns={[
            ...(edit ? [{ key: 'pick', label: '', action: true, render: r => <input type="checkbox" name={`pick-${r.id}`} aria-label={r.name} checked={picked.has(r.id)} onChange={() => toggle(r.id)} /> }] : []),
            { key: 'name', label: t('duer.student'), render: r => `${r.name}${r.roll ? ` (${n(r.roll)})` : ''}${choices[r.id] ? ` · ${t(`duer.auto.${choices[r.id]}`)}` : ''}` },
            { key: 'due', label: t('duer.due'), numeric: true, render: r => fmtMoney(r.due, locale) },
            { key: 'place', label: terms('batch'), render: r => [r.program, r.batch].filter(Boolean).join(' · ') },
            { key: 'last_at', label: t('duer.last'), render: r => (r.last_at ? fmtDate(r.last_at, locale) : '—') },
            { key: 'reach', label: t('duer.reach'), render: r => [r.account && t('duer.app'), r.phone && 'SMS'].filter(Boolean).join(', ') || t('duer.no_way') },
          ]} />
        </div>
      )}
    </Card>
  )
}

/** taka as text -> the sum in whole paisa, never a float sum */
const sum = (rows) => { const p = rows.reduce((s, r) => { const [a, b = ''] = String(r.due).split('.'); return s + Number(a) * 100 + Number(b.padEnd(2, '0').slice(0, 2)) }, 0); return `${Math.floor(p / 100)}.${String(p % 100).padStart(2, '0')}` }

/** how it goes, then the people and the cost, then Send */
function Send({ ids, options, done }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [sms, setSms] = useState(options.sms ? 'unseen' : 'none')
  const [days, setDays] = useState(options.days)
  const [cost, setCost] = useState(null)      // of exactly these students; other ticks ask for it again
  const [busy, setBusy] = useState(false)
  const [errors, setErrors] = useState(null)
  const n = (v) => fmtNumber(v, locale)
  const who = ids.join()
  const seen = cost?.who === who ? cost.data : null
  const call = async (path, body, then) => { setBusy(true); setErrors(null); try { await then((await api.post(path, body)).data.data) } catch (err) { setErrors(err) } finally { setBusy(false) } }
  const send = (confirm) => call('/fees/reminders', { ids, sms, ...(sms === 'unseen' ? { days: Number(days) } : {}), ...(confirm ? { confirm } : {}) }, async (c) => {
    useUiStore.getState().addToast(t('duer.started'))
    await qc.invalidateQueries({ queryKey: KEY })
    done(c.id)
  })
  return (
    <div className="flex flex-col gap-3 rounded-token border border-line p-3" data-testid="send-form">
      <fieldset className="flex flex-col gap-2 text-sm">
        <legend className="font-medium pb-1">{t('duer.how')}</legend>
        {(options.sms ? ['unseen', 'none', 'now'] : ['none']).map(m => (
          <label key={m} className="flex items-start gap-2"><input type="radio" name="sms" value={m} className="mt-1" checked={sms === m} onChange={() => setSms(m)} /><span>{t(`duer.mode.${m}`)}<span className="block text-xs text-content-muted">{t(`duer.mode_hint.${m}`)}</span></span></label>
        ))}
      </fieldset>
      {sms === 'unseen' && <Select label={t('duer.days')} name="days" className="sm:w-56" value={days} onChange={e => setDays(e.target.value)} options={Array.from({ length: options.max_days }, (_, i) => ({ value: i + 1, label: t('duer.n_days', { count: i + 1, n: n(i + 1) }) }))} />}
      {!seen ? <div><Button write type="button" loading={busy} disabled={!ids.length} onClick={() => call('/fees/reminders/estimate', { ids }, data => setCost({ who, data }))} data-action="to-review">{t('duer.review')}</Button><p className="pt-1 text-xs text-content-muted">{ids.length ? t('smsc.not_yet') : t('duer.pick_first')}</p></div> : (
        <Review key={who} e={seen} sms={sms !== 'none'} most={sms === 'unseen'} mustPay={sms === 'now'} people={<><Fact label={t('duer.students')} value={n(seen.students)} /><Fact label={t('duer.accounts')} value={n(seen.accounts)} /></>}
          busy={busy} errors={errors} send={send} label={t('duer.send')} nobody={!seen.accounts && (sms === 'none' || !seen.recipients)} />
      )}
    </div>
  )
}

/** the people and the cost of the SMS. `most`: not all of them will need it, so this is the highest cost */
function Review({ e, sms, most, mustPay, people, busy, errors, send, label, nobody }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [typed, setTyped] = useState('')
  const n = (v) => fmtNumber(v, locale)
  const problem = nobody ? t('duer.nobody_to') : sms && !e.enabled ? t('smsc.problem.off') : sms && mustPay && !e.enough ? t('smsc.problem.balance') : null
  const ask = sms && e.typed
  return (
    <div className="flex flex-col gap-3" data-testid="review">
      <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3 lg:grid-cols-5">
        {people}
        {sms && <>
          <Fact label={most ? t('duer.sms_most') : t('duer.sms_to')} value={n(e.recipients)} />
          <Fact label={most ? t('duer.cost_most') : t('smsc.cost')} value={e.cost === null ? t('smsc.free') : fmtMoney(e.cost, locale)} />
          {e.balance !== null && <Fact label={t('smsc.balance')} value={fmtMoney(e.balance, locale)} />}
        </>}
      </dl>
      {sms && e.sample && <div className="rounded-token bg-surface-muted p-3 text-sm"><p dir="auto" className="whitespace-pre-wrap break-words">{e.sample}</p><p className="pt-1 text-xs text-content-muted">{t('smsc.sample_hint')}</p></div>}
      {sms && e.refused > 0 && <p className="text-sm text-content-muted">{t('smsc.refused', { count: e.refused, n: n(e.refused) })}</p>}
      {sms && e.no_number > 0 && <p className="text-sm text-content-muted">{t('smsc.no_number', { count: e.no_number, n: n(e.no_number) })}</p>}
      {sms && !mustPay && !problem && !e.enough && <p className="text-sm text-red-600" data-testid="short">{t('duer.short')}</p>}
      {problem ? <p className="text-sm text-red-600" data-testid="problem">{problem}</p> : (
        <>
          {ask && <div className="sm:w-72"><Input label={t('smsc.type_count', { n: n(e.recipients) })} name="confirm" inputMode="numeric" value={typed} onChange={ev => setTyped(ev.target.value)} error={firstError(errors, 'confirm')} /></div>}
          <div><Button type="button" loading={busy} disabled={ask && digits(typed) !== String(e.recipients)} onClick={() => send(ask ? digits(typed) : undefined)} write data-action="launch">{label}</Button></div>
        </>
      )}
    </div>
  )
}

function Run({ c, open, toggle, edit }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const n = (v) => fmtNumber(v, locale)
  const time = (v) => `${fmtDate(v, locale)} ${fmtTime(v, locale)}`
  const state = c.status === 'scheduled' ? t('duer.state.waits', { at: time(c.scheduled_at) }) : c.status === 'cancelled' && !c.stopped ? t('duer.state.cancelled')
    : c.sms === 'none' ? t('duer.state.none') : t('duer.state.sms', { sent: n(c.sent), total: n(c.recipients) })
  return (
    <>
      <button type="button" onClick={toggle} aria-expanded={open} data-action={`open-${c.id}`} className="w-full text-start flex flex-col gap-1 hover:bg-surface-muted rounded-token px-2 py-1">
        <span className="font-medium">{time(c.created_at)} · {t('duer.for', { n: n(c.students) })}{c.auto && ` · ${t('duer.auto.title')}`}</span>
        <span className="text-sm text-content-muted">{state}</span>
        {c.stopped && <span className="text-sm text-red-600">{t(`smsc.stopped.${c.stopped}`)}</span>}
      </button>
      {open && <Report c={c} edit={edit} />}
    </>
  )
}

/** how many have seen it, who has not, and what can still be done */
function Report({ c, edit }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [seen, setSeen] = useState('')
  const [page, setPage] = useState(1)
  const [rest, setRest] = useState(null)
  const [busy, setBusy] = useState(false)
  const [errors, setErrors] = useState(null)
  const q = useQuery({ queryKey: [...KEY, 'report', c.id, c.sent, c.failed, c.status], queryFn: () => api.get(`/fees/reminders/${c.id}/report`).then(r => r.data.data), placeholderData: keepPreviousData, refetchInterval: 20000 })
  const people = useQuery({ queryKey: [...KEY, 'people', c.id, seen, page, c.sent], queryFn: () => api.get(`/fees/reminders/${c.id}/people`, { params: { seen: seen || undefined, page } }).then(r => r.data), placeholderData: keepPreviousData, refetchInterval: 20000 })
  if (q.isPending || people.isPending) return <Loader type="skeleton" rows={3} />
  if (q.isError || people.isError) return <ErrorState onRetry={() => { q.refetch(); people.refetch() }} />
  const n = (v) => fmtNumber(v, locale)
  const post = async (path, body, then) => { setBusy(true); setErrors(null); try { await then((await api.post(`/fees/reminders/${c.id}/${path}`, body)).data.data) } catch (err) { setErrors(err) } finally { setBusy(false) } }
  const again = () => { setRest(null); return qc.invalidateQueries({ queryKey: [...KEY, 'runs'] }) }
  const cancel = () => useUiStore.getState().openConfirm({ title: t('duer.cancel_ask'), type: 'danger', confirmLabel: t('duer.cancel'), onConfirm: () => post('cancel', {}, again) })
  return (
    <div className="flex flex-col gap-3 px-2" data-testid="report">
      <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3 lg:grid-cols-5">
        <Fact label={t('duer.told')} value={n(q.data.told)} /><Fact label={t('duer.seen')} value={n(q.data.seen)} />
        {c.sms !== 'none' && <><Fact label={t('duer.sms_sent')} value={n(c.sent)} /><Fact label={t('duer.sms_failed')} value={n(c.failed)} /><Fact label={t('smsc.spent')} value={fmtMoney(q.data.cost, locale)} /></>}
      </dl>
      {edit && (
        <div className="flex flex-wrap gap-2">
          {c.rest_open && !rest && <Button write loading={busy} onClick={() => post('estimate', {}, setRest)} data-action="rest">{t('duer.rest')}</Button>}
          {['scheduled', 'sending'].includes(c.status) && <Button variant="danger" loading={busy} onClick={cancel} data-action="cancel">{t('duer.cancel')}</Button>}
        </div>
      )}
      {rest && c.rest_open && <Review e={rest} sms mustPay nobody={!rest.recipients} busy={busy} errors={errors} label={t('duer.rest_send')} send={(confirm) => post('sms', confirm ? { confirm } : {}, async () => { useUiStore.getState().addToast(t('duer.started')); await again() })} />}
      <Select label={t('smsc.show')} name="seen" placeholder={t('common.all')} value={seen} onChange={e => { setSeen(e.target.value); setPage(1) }} className="sm:w-56" options={['yes', 'no'].map(s => ({ value: s, label: t(`duer.seen_${s}`) }))} />
      {!people.data.data.length ? <p className="text-sm text-content-muted">{t('duer.no_people')}</p> : (
        <ul className="flex flex-col divide-y divide-line text-sm" data-testid="people">
          {people.data.data.map(r => (
            <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-1">
              <span>{r.name}</span>
              <span className="text-content-muted">{r.seen_at ? t('duer.seen_at', { at: fmtDate(r.seen_at, locale) }) : r.account ? t('duer.seen_no') : t('duer.no_account')}{r.sms ? ` · ${t('duer.sms_went')}` : ''}</span>
            </li>
          ))}
        </ul>
      )}
      <Pager meta={people.data.meta} set={setPage} />
      <p className="text-xs text-content-muted">{t('duer.seen_hint')}</p>
    </div>
  )
}
