import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { dhakaMonth, fmtDate, fmtMoney } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import StatusBadge from '../../components/StatusBadge'
import { ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import { problem } from '../r3/problem'

// D400 (1) PRL.1, /admin/hr/salary-setup: the first salary of everybody who has none, on one page. What is typed here becomes a proposal per
// person; the admin approves the whole list at once. The total beside a row is only a preview: the amounts that count are the server's.
const keyOf = (r) => `${r.payee_type}:${r.payee_id}`
/** an amount as typed (Bangla digits, commas) in the form the server takes */
const amount = (v) => (v ?? '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')
/** an account number as typed: Bangla digits read, and a mobile number without spaces, dashes or the country code */
const latin = (v) => (v ?? '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).trim()
const mobile = (v) => latin(v).replace(/[\s-]/g, '').replace(/^\+?88(?=01)/, '')
const paisa = (v) => Math.round(Number(amount(v) || 0) * 100)
const filled = (d) => Boolean(d && (amount(d.basic) || Object.values(d.lines ?? {}).some(v => amount(v))))

export default function SalarySetup() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['salary-setup'], queryFn: () => api.get('/hr/salary-setup').then(r => r.data.data), refetchOnWindowFocus: false })
  const rows = q.data?.rows ?? []
  const of = (...states) => rows.filter(r => states.includes(r.state))
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('r3.hr.setup.title')} subtitle={t('r3.hr.setup.hint')} />
      {q.isPending ? <Loader type="skeleton" rows={6} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : (
        <>
          {of('proposed').length > 0 && <Waiting rows={of('proposed')} approver={q.data.approver} />}
          <Card className="flex flex-col gap-4">
            <h2 className="font-semibold">{t('r3.hr.setup.none', { n: of('none').length })}</h2>
            {of('none').length ? <Entry rows={of('none')} components={q.data.components} /> : <p className="text-sm text-content-muted">{t('r3.hr.setup.all_set')}</p>}
          </Card>
          {of('approved', 'set').length > 0 && <Card className="flex flex-col gap-3"><h2 className="font-semibold">{t('r3.hr.setup.set', { n: of('approved', 'set').length })}</h2><Done rows={of('approved', 'set')} /></Card>}
          {rows.length > 0 && <PayMethods rows={rows} />}
        </>
      )}
    </div>
  )
}

const Who = ({ r, children }) => {
  const { t } = useTranslation()
  return <div dir="auto"><span className="font-medium">{r.name || `#${r.payee_id}`}</span><span className="block text-xs text-content-muted">{r.designation || t(`r3.values.${r.payee_type}`)}</span>{children}</div>
}

/** sends one action; what was refused stays named by row */
function useSend() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [busy, setBusy] = useState('')
  const [failed, setFailed] = useState({})
  const send = async (path, body, rowKey, done) => {
    setBusy(path)
    try {
      const { data } = await api.post(path, body)
      const bad = Object.fromEntries(data.data.failed.map(f => [rowKey(f), f.message]))
      setFailed(bad)
      const toast = useUiStore.getState().addToast
      if (data.data.saved) toast(t(done, { n: data.data.saved }))
      if (data.data.failed.length) toast(t('r3.hr.setup.some_failed', { n: data.data.failed.length }), 'error')
      await qc.invalidateQueries({ queryKey: ['salary-setup'] })
      qc.invalidateQueries({ queryKey: ['hr/revisions'] })
      return bad
    } catch (e) {
      if ([403, 404, 409, 422].includes(e.response?.status)) useUiStore.getState().addToast(problem(e, t), 'error')
      return null
    } finally { setBusy('') }
  }
  return { send, busy, failed }
}

function Entry({ rows, components }) {
  const { t, i18n } = useTranslation()
  const { locale } = useLocale()
  const [date, setDate] = useState(() => `${dhakaMonth()}-01`)
  const [modes, setModes] = useState({})   // a share of the basic can be written as taka or as a percent
  const [draft, setDraft] = useState({})
  const { send, busy, failed } = useSend()
  const nameOf = (c) => c.name?.[i18n.language] ?? c.name?.bn ?? c.code
  const modeOf = (c) => modes[c.id] ?? 'fixed'
  const set = (r, v) => setDraft(d => ({ ...d, [keyOf(r)]: { ...d[keyOf(r)], ...v } }))
  const line = (r, c, v) => set(r, { lines: { ...draft[keyOf(r)]?.lines, [c.id]: v } })
  const ready = rows.filter(r => !r.own && filled(draft[keyOf(r)]))

  const gross = (r) => {
    const d = draft[keyOf(r)]
    if (!filled(d)) return '—'
    const basic = paisa(d.basic)
    const sum = components.filter(c => c.type === 'earning').reduce((a, c) => {
      const v = paisa(d.lines?.[c.id])
      return a + (modeOf(c) === 'percent_basic' ? Math.round(basic * v / 10000) : v)
    }, basic)
    return Number.isFinite(sum) ? <Ltr>{fmtMoney(sum / 100, locale)}</Ltr> : '—'
  }
  const save = async () => {
    const list = ready.map(r => {
      const d = draft[keyOf(r)]
      return { payee_type: r.payee_type, payee_id: r.payee_id, basic: amount(d.basic), effective_from: d.date || date,
        lines: components.filter(c => amount(d.lines?.[c.id])).map(c => ({ component_id: c.id, mode: modeOf(c), value: amount(d.lines[c.id]) })) }
    })
    const bad = await send('/hr/salary-setup', { rows: list }, keyOf, 'r3.hr.setup.saved')
    if (bad) setDraft(d => Object.fromEntries(Object.entries(d).filter(([k]) => bad[k] || !list.some(r => keyOf(r) === k))))
  }

  const unit = (c) => (modeOf(c) === 'percent_basic' ? '%' : '৳')
  const head = (c) => `${nameOf(c)}${c.type === 'deduction' ? ` (${t('r3.values.deduction')})` : ''} ${unit(c)}`
  const money = (r, label, value, onChange, shown) => <div data-write><Input label={shown ? label : undefined} aria-label={`${r.name} ${label}`} ltr inputMode="decimal" autoComplete="off" disabled={r.own} value={value ?? ''} onChange={e => onChange(e.target.value)} /></div>
  const basic = (r, shown) => money(r, t('r3.hr.setup.basic'), draft[keyOf(r)]?.basic, v => set(r, { basic: v }), shown)
  const part = (r, c, shown) => money(r, head(c), draft[keyOf(r)]?.lines?.[c.id], v => line(r, c, v), shown)
  const from = (r, shown) => <div data-write><Input label={shown ? t('r3.hr.effective_from') : undefined} aria-label={`${r.name} ${t('r3.hr.effective_from')}`} type="date" ltr disabled={r.own} value={draft[keyOf(r)]?.date ?? date} onChange={e => set(r, { date: e.target.value })} /></div>
  const note = (r) => (r.own ? <span className="block text-xs text-content-muted">{t('r3.hr.setup.own')}</span> : failed[keyOf(r)] && <span role="alert" className="block text-xs text-red-600">{failed[keyOf(r)]}</span>)
  return (
    <>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-write>
        <Input label={t('r3.hr.setup.date_all')} type="date" ltr value={date} onChange={e => e.target.value && setDate(e.target.value)} />
        {components.filter(c => c.calc === 'percent_basic').map(c => <Select key={c.id} label={t('r3.hr.setup.mode', { name: nameOf(c) })} value={modeOf(c)} onChange={e => setModes(m => ({ ...m, [c.id]: e.target.value }))}
          options={[{ value: 'fixed', label: t('r3.hr.setup.taka') }, { value: 'percent_basic', label: t('r3.hr.setup.percent') }]} />)}
      </div>
      <p className="text-sm text-content-muted" data-write>{t('r3.hr.setup.entry_hint')}</p>
      <div className="hidden lg:block overflow-x-auto" data-print-table>
        <table className="w-full text-sm">
          <thead><tr className="border-b text-content-muted">{[t('r3.name'), t('r3.hr.setup.basic'), ...components.map(head), t('r3.hr.effective_from'), t('r3.hr.setup.gross')].map((h, n) => <th key={n} scope="col" className="py-2 px-2 text-start font-medium">{h}</th>)}</tr></thead>
          <tbody>{rows.map(r => <tr key={keyOf(r)} className="border-b align-top"><td className="py-2 px-2"><Who r={r}>{note(r)}</Who></td><td className="py-2 px-2 min-w-28">{basic(r)}</td>
            {components.map(c => <td key={c.id} className="py-2 px-2 min-w-24">{part(r, c)}</td>)}<td className="py-2 px-2 w-40">{from(r)}</td><td className="py-2 px-2 whitespace-nowrap leading-10">{gross(r)}</td></tr>)}</tbody>
        </table>
      </div>
      <ul className="lg:hidden flex flex-col divide-y divide-line" data-print-cards>
        {rows.map(r => <li key={keyOf(r)} className="flex flex-col gap-2 py-3"><Who r={r}>{note(r)}</Who>
          <div className="grid grid-cols-2 gap-2">{[basic(r, true), ...components.map(c => part(r, c, true)), from(r, true)].map((f, n) => <div key={n} className="min-w-0 self-end">{f}</div>)}</div>
          <p className="text-sm">{t('r3.hr.setup.gross')}: {gross(r)}</p></li>)}
      </ul>
      <div className="flex flex-wrap items-center gap-3 print:hidden" data-write>
        <Button write loading={Boolean(busy)} disabled={!ready.length} onClick={save} data-action="save-salaries">{t('r3.hr.setup.save', { n: ready.length })}</Button>
      </div>
    </>
  )
}

function Waiting({ rows, approver }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [off, setOff] = useState([])
  const { send, busy, failed } = useSend()
  const open = rows.filter(r => !r.own)
  const chosen = open.filter(r => !off.includes(r.revision_id))
  const ids = chosen.map(r => r.revision_id)
  const go = (action) => send(`/hr/salary-setup/${action}`, { ids }, f => f.revision_id, `r3.hr.setup.${action}_done`)
  const ask = (action) => useUiStore.getState().openConfirm({ title: t(`r3.hr.setup.${action}`, { n: ids.length }), description: t(`r3.hr.setup.${action}_hint`), confirmLabel: t(`r3.hr.setup.${action}`, { n: ids.length }),
    type: action === 'cancel' ? 'danger' : undefined, onConfirm: () => go(action) })
  return (
    <Card className="flex flex-col gap-3">
      <h2 className="font-semibold">{t('r3.hr.setup.waiting', { n: rows.length })}</h2>
      <p className="text-sm text-content-muted">{t(approver ? 'r3.hr.setup.waiting_hint' : 'r3.hr.setup.waiting_other')}</p>
      <ul className="flex flex-col divide-y divide-line">
        {rows.map(r => <li key={r.revision_id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
          <label className="flex min-w-0 flex-1 basis-48 items-center gap-3"><span data-write><input type="checkbox" aria-label={r.name} disabled={r.own} checked={!r.own && !off.includes(r.revision_id)}
            onChange={e => setOff(o => (e.target.checked ? o.filter(i => i !== r.revision_id) : [...o, r.revision_id]))} /></span><Who r={r} /></label>
          <Sums r={r} locale={locale} />
          {(r.own || failed[r.revision_id]) && <p role="alert" className="basis-full text-xs text-red-600">{r.own ? t('r3.hr.setup.own') : failed[r.revision_id]}</p>}</li>)}
      </ul>
      <div className="flex flex-wrap gap-2 print:hidden" data-write>
        {approver && <Button write loading={busy.endsWith('approve')} disabled={!ids.length || Boolean(busy)} onClick={() => ask('approve')} data-action="approve-salaries">{t('r3.hr.setup.approve', { n: ids.length })}</Button>}
        <Button write variant="secondary" loading={busy.endsWith('cancel')} disabled={!ids.length || Boolean(busy)} onClick={() => ask('cancel')} data-action="cancel-salaries">{t('r3.hr.setup.cancel', { n: ids.length })}</Button>
      </div>
    </Card>
  )
}

const Sums = ({ r, locale }) => {
  const { t } = useTranslation()
  return <div className="flex flex-wrap gap-x-4 text-sm"><span>{t('r3.hr.setup.basic')}: <Ltr>{fmtMoney(r.basic, locale)}</Ltr></span><span>{t('r3.hr.setup.gross')}: <Ltr>{fmtMoney(r.gross, locale)}</Ltr></span><span>{t('r3.hr.effective_from')}: {fmtDate(r.effective_from, locale)}</span></div>
}

function Done({ rows }) {
  const { locale } = useLocale()
  return <ul className="flex flex-col divide-y divide-line">{rows.map(r => <li key={keyOf(r)} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2"><div className="min-w-0 flex-1 basis-48"><Who r={r} /></div>
    <Sums r={r} locale={locale} />{r.state === 'approved' && <StatusBadge status="approved" />}</li>)}</ul>
}

const METHODS = ['cash', 'bank', 'bkash', 'nagad', 'rocket', 'cheque']
const BANK = ['bank_name', 'branch_name', 'routing_number', 'account_name']
const BANK_LABEL = { bank_name: 'bank', branch_name: 'branch', routing_number: 'routing', account_name: 'name' }

/** D400 (2) PRL.2: how each person is paid. A stored number comes only as its last four digits; an empty field keeps it. */
function PayMethods({ rows }) {
  const { t } = useTranslation()
  const [draft, setDraft] = useState({})
  const { send, busy, failed } = useSend()
  const used = (r) => r.accounts?.find(a => a.is_default) ?? r.accounts?.[0]
  const set = (r, v) => setDraft(d => ({ ...d, [keyOf(r)]: { ...d[keyOf(r)], ...v } }))
  const methodOf = (r) => draft[keyOf(r)]?.method ?? used(r)?.method ?? ''
  const changed = (r) => {
    const { method, ...text } = draft[keyOf(r)] ?? {}
    return !r.own && Boolean(methodOf(r)) && ((method && method !== used(r)?.method) || Object.values(text).some(v => v?.trim()))
  }
  const ready = rows.filter(changed)
  const missing = rows.filter(r => !used(r))
  const easy = missing.filter(r => !r.own && !draft[keyOf(r)]?.method)
  const post = async (list) => {
    const bad = await send('/hr/salary-setup/pay-methods', { rows: list }, keyOf, 'r3.hr.setup.pay.saved')
    if (bad) setDraft(d => Object.fromEntries(Object.entries(d).filter(([k]) => bad[k] || !list.some(r => keyOf(r) === k))))
  }
  const save = () => post(ready.map(r => {
    const d = draft[keyOf(r)], method = methodOf(r), out = { payee_type: r.payee_type, payee_id: r.payee_id, method }
    if (method === 'bank') for (const f of BANK) if (d[f]?.trim()) out[f] = f === 'routing_number' ? latin(d[f]) : d[f].trim()
    if (!['cash', 'cheque'].includes(method) && d.number?.trim()) out.account_number = method === 'bank' ? latin(d.number) : mobile(d.number)
    return out
  }))
  const cashAll = () => useUiStore.getState().openConfirm({ title: t('r3.hr.setup.pay.cash_all', { n: easy.length }), description: t('r3.hr.setup.pay.cash_all_hint'), confirmLabel: t('r3.hr.setup.pay.cash_all', { n: easy.length }),
    onConfirm: () => post(easy.map(r => ({ payee_type: r.payee_type, payee_id: r.payee_id, method: 'cash' }))) })
  return (
    <Card className="flex flex-col gap-3">
      <h2 className="font-semibold">{t('r3.hr.setup.pay.title')}</h2>
      <p className="text-sm text-content-muted">{t('r3.hr.setup.pay.hint')}</p>
      <p className="text-sm font-medium">{missing.length ? t('r3.hr.setup.pay.missing', { n: missing.length }) : t('r3.hr.setup.pay.done')}</p>
      {easy.length > 0 && <div className="print:hidden" data-write><Button write variant="secondary" disabled={Boolean(busy)} onClick={cashAll} data-action="cash-for-all">{t('r3.hr.setup.pay.cash_all', { n: easy.length })}</Button></div>}
      <ul className="flex flex-col divide-y divide-line">
        {rows.map(r => {
          const method = methodOf(r), now = used(r), stored = r.accounts?.find(a => a.method === method), d = draft[keyOf(r)] ?? {}
          const text = (f, label, extra) => <div key={f} data-write><Input label={label} aria-label={`${r.name} ${label}`} autoComplete="off" disabled={r.own} value={d[f] ?? ''} onChange={e => set(r, { [f]: e.target.value })} {...extra} /></div>
          const label = (f) => t(`r3.hr.setup.pay.${BANK_LABEL[f]}`)
          return <li key={keyOf(r)} className="flex flex-col gap-2 py-3 lg:flex-row lg:gap-4">
            <div className="lg:w-56 lg:shrink-0"><Who r={r}>
              <span className="block text-sm">{now ? <>{t(`r3.values.${now.method}`)}{now.masked_number && <> · <Ltr>{now.masked_number}</Ltr></>}{now.method === 'bank' && now.bank_name && <> · {now.bank_name}</>}</> : '—'}</span>
              {r.own ? <span className="block text-xs text-content-muted">{t('r3.hr.setup.pay.own')}</span> : failed[keyOf(r)] && <span role="alert" className="block text-xs text-red-600">{failed[keyOf(r)]}</span>}</Who></div>
            <div className="grid flex-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
              <div data-write><Select label={t('r3.hr.setup.pay.method')} aria-label={`${r.name} ${t('r3.hr.setup.pay.method')}`} disabled={r.own} value={method} onChange={e => set(r, { method: e.target.value, number: '' })}
                options={[...(now ? [] : [{ value: '', label: t('r3.hr.setup.pay.choose') }]), ...METHODS.map(m => ({ value: m, label: t(`r3.values.${m}`) }))]} /></div>
              {method && !['cash', 'cheque'].includes(method) && text('number', t(`r3.hr.setup.pay.${method === 'bank' ? 'number' : 'mobile'}`), { ltr: true, inputMode: method === 'bank' ? undefined : 'numeric',
                placeholder: stored?.masked_number ? t('r3.hr.setup.pay.keep', { n: stored.masked_number }) : undefined })}
              {method === 'bank' && BANK.map(f => text(f, label(f), { placeholder: stored?.[f] ?? undefined, ltr: f === 'routing_number' }))}
            </div></li>
        })}
      </ul>
      <div className="print:hidden" data-write><Button write loading={Boolean(busy)} disabled={!ready.length} onClick={save} data-action="save-pay-methods">{t('r3.hr.setup.pay.save', { n: ready.length })}</Button></div>
    </Card>
  )
}
