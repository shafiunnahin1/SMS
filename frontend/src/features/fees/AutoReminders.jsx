import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney, fmtNumber, fmtTime } from '../../i18n/format'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { Select } from '../../components/FormField'
import { firstError } from '../sms/CampaignParts'

const KEY = ['fees', 'reminders', 'auto']
const DAYS = Array.from({ length: 28 }, (_, i) => i + 1)      // every month has these
const HOURS = Array.from({ length: 15 }, (_, i) => i + 7)

/** the settings with who is chosen and who is left out; choices: student => include | exclude */
export function useAuto() {
  const q = useQuery({ queryKey: KEY, queryFn: () => api.get('/fees/reminders/settings').then(r => r.data.data) })
  return { ...q, choices: Object.fromEntries((q.data?.chosen ?? []).map(s => [s.id, s.choice])) }
}
/** the settings and the choices are the admin's own; whoever only has the page ticked sees them (D377 (8)) */
export const useIsAdmin = () => useAuthStore(s => (s.user?.role ?? s.role) === 'admin')

function useChange() {
  const qc = useQueryClient()
  const { t } = useTranslation()
  const [busy, setBusy] = useState(false)
  const [errors, setErrors] = useState(null)
  const put = async (path, body, then) => {
    setBusy(true); setErrors(null)
    try {
      qc.setQueryData(KEY, (await api.put(path, body)).data.data)
      useUiStore.getState().addToast(t('duer.auto.saved'))
      then?.()
    } catch (err) { setErrors(err) } finally { setBusy(false) }
  }
  return { busy, errors, put }
}

/** D377 (3) DUE.2: the reminders that go by themselves on one or two days of the month */
export default function AutoReminders({ options }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const admin = useIsAdmin()
  const auto = useAuto()
  const [form, setForm] = useState(null)
  if (!auto.data) return null
  const { settings: s, next_at: next, chosen } = auto.data
  const n = (v) => fmtNumber(v, locale)
  return (
    <Card>
      <div className="flex flex-col gap-3" data-testid="auto-reminders">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-semibold">{t('duer.auto.title')}</h2>
          {admin && !form && <Button write variant="secondary" onClick={() => setForm(s)} data-action="auto-edit">{t('duer.auto.change')}</Button>}
        </div>
        <p className="text-sm" data-testid="auto-state">{s.on && next ? t('duer.auto.next', { at: `${fmtDate(next, locale)} ${fmtTime(next, locale)}`, who: t(`duer.auto.who_${s.who}`) }) : t('duer.auto.off')}</p>
        {s.on && <p className="text-sm text-content-muted">{s.sms && options.sms ? t('duer.auto.sms_on', { count: s.sms_days, n: n(s.sms_days) }) : t('duer.auto.sms_off')}</p>}
        {form && <Form s={form} options={options} close={() => setForm(null)} />}
        <Cost who={`${s.who}:${chosen.map(c => c.id + c.choice).join()}`} sms={options.sms} on={s.sms} />
        {chosen.length > 0 && <Chosen chosen={chosen} admin={admin} />}
      </div>
    </Card>
  )
}

function Form({ s, options, close }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [f, setF] = useState({ ...s, day1: s.days[0], day2: s.days[1] ?? '' })
  const { busy, errors, put } = useChange()
  const n = (v) => fmtNumber(v, locale)
  const save = (e) => {
    e.preventDefault()
    const days = [...new Set([f.day1, f.day2].filter(Boolean).map(Number))]
    put('/fees/reminders/settings', { on: f.on, days, hour: Number(f.hour), who: f.who, sms: f.sms && options.sms, sms_days: Number(f.sms_days) }, close)
  }
  const day = DAYS.map(d => ({ value: d, label: t('duer.auto.nth', { n: n(d) }) }))
  return (
    <form onSubmit={save} className="flex flex-col gap-3 rounded-token border border-line p-3" data-testid="auto-form">
      <label className="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="auto-on" checked={f.on} onChange={e => setF({ ...f, on: e.target.checked })} />{t('duer.auto.on')}</label>
      <div className="grid gap-3 sm:grid-cols-3">
        <Select label={t('duer.auto.day')} name="day1" value={f.day1} onChange={e => setF({ ...f, day1: e.target.value })} options={day} error={firstError(errors, 'days')} />
        <Select label={t('duer.auto.day2')} name="day2" placeholder={t('duer.auto.no_day2')} value={f.day2} onChange={e => setF({ ...f, day2: e.target.value })} options={day} />
        <Select label={t('duer.auto.hour')} name="hour" value={f.hour} onChange={e => setF({ ...f, hour: e.target.value })} options={HOURS.map(h => ({ value: h, label: fmtTime(`2026-01-01T${String(h).padStart(2, '0')}:00:00+06:00`, locale) }))} />
      </div>
      <fieldset className="flex flex-col gap-2 text-sm">
        <legend className="font-medium pb-1">{t('duer.auto.who')}</legend>
        {['all', 'ticked'].map(w => <label key={w} className="flex items-start gap-2"><input type="radio" name="who" value={w} className="mt-1" checked={f.who === w} onChange={() => setF({ ...f, who: w })} /><span>{t(`duer.auto.who_${w}`)}<span className="block text-xs text-content-muted">{t(`duer.auto.who_hint_${w}`)}</span></span></label>)}
      </fieldset>
      {options.sms && <label className="flex items-start gap-2 text-sm"><input type="checkbox" name="auto-sms" className="mt-1" checked={f.sms} onChange={e => setF({ ...f, sms: e.target.checked })} /><span>{t('duer.auto.sms')}<span className="block text-xs text-content-muted">{t('duer.auto.sms_hint')}</span></span></label>}
      <Select label={t('duer.days')} name="sms_days" className="sm:w-56" value={f.sms_days} onChange={e => setF({ ...f, sms_days: e.target.value })} options={Array.from({ length: options.max_days }, (_, i) => ({ value: i + 1, label: t('duer.n_days', { count: i + 1, n: n(i + 1) }) }))} />
      {errors && !firstError(errors, 'days') && <p className="text-sm text-red-600" role="alert">{t('common.error')}</p>}
      <div className="flex flex-wrap gap-2"><Button write type="submit" loading={busy} data-action="auto-save">{t('common.save')}</Button><Button type="button" variant="secondary" onClick={close}>{t('common.cancel')}</Button></div>
    </form>
  )
}

/** what it would cost if it went today; the dues are worked out class by class first, so no answer of the server takes long */
function Cost({ who, sms, on }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [cost, setCost] = useState(null)      // of exactly these settings and choices
  const [step, setStep] = useState(null)
  const [failed, setFailed] = useState(false)
  const n = (v) => fmtNumber(v, locale)
  const ask = async () => {
    setFailed(false); setCost(null); setStep({ n: 0, total: 1 })
    try {
      const programs = (await api.get('/programs')).data.data
      for (const [i, p] of programs.entries()) {
        setStep({ n: i + 1, total: programs.length })
        await api.get('/fees/reminders/students', { params: { program_id: p.id } })
      }
      const { data } = (await api.get('/fees/reminders/next')).data
      setCost({ who, data })
    } catch { setFailed(true) } finally { setStep(null) }
  }
  const e = cost?.who === who ? cost.data : null
  return (
    <div className="flex flex-col gap-1 text-sm">
      <div><Button variant="secondary" loading={Boolean(step)} onClick={ask} data-action="auto-cost">{t('duer.auto.cost')}</Button></div>
      {step && <p className="text-content-muted" role="status">{t('duer.loading', { n: n(step.n), total: n(step.total) })}</p>}
      {failed && <p className="text-red-600" role="alert">{t('common.error')}</p>}
      {e && <p data-testid="auto-cost">{t('duer.auto.cost_is', { students: n(e.students), accounts: n(e.accounts) })}{sms && ` ${on ? '' : `${t('duer.auto.sms_if')} `}${e.cost === null ? t('duer.auto.cost_own', { sms: n(e.recipients) }) : t('duer.auto.cost_sms', { sms: n(e.recipients), cost: fmtMoney(e.cost, locale), balance: fmtMoney(e.balance, locale) })}`}</p>}
      {e && sms && on && e.cost !== null && !e.enough && <p className="text-red-600">{t('duer.short')}</p>}
    </div>
  )
}

/** who is chosen or left out, also those who owe nothing now and so are not in the list of dues */
function Chosen({ chosen, admin }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const { busy, put } = useChange()
  const n = (c) => fmtNumber(chosen.filter(s => s.choice === c).length, locale)
  return (
    <details className="text-sm" data-testid="auto-chosen">
      <summary className="cursor-pointer">{t('duer.auto.chosen', { include: n('include'), exclude: n('exclude') })}</summary>
      <ul className="flex flex-col divide-y divide-line pt-2 max-h-72 overflow-y-auto">
        {chosen.map(s => (
          <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 py-1">
            <span>{s.name} · <span className="text-content-muted">{t(`duer.auto.${s.choice}`)}</span></span>
            {admin && <Button write variant="secondary" disabled={busy} onClick={() => put('/fees/reminders/choice', { ids: [s.id], choice: null })} data-action={`unchoose-${s.id}`}>{t('duer.auto.remove')}</Button>}
          </li>
        ))}
      </ul>
    </details>
  )
}

/** for the ticked students of the list: take them into the automatic reminders, or leave them out */
export function ChooseFor({ ids }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const { busy, errors, put } = useChange()
  return (
    <div className="flex flex-wrap items-center gap-2 text-sm" data-testid="choose-for">
      <span>{t('duer.auto.for_ticked', { n: fmtNumber(ids.length, locale) })}</span>
      {['include', 'exclude'].map(c => <Button key={c} write variant="secondary" disabled={busy} onClick={() => put('/fees/reminders/choice', { ids, choice: c })} data-action={`choose-${c}`}>{t(`duer.auto.do_${c}`)}</Button>)}
      {errors && <span className="text-red-600" role="alert">{t('common.error')}</span>}
    </div>
  )
}
