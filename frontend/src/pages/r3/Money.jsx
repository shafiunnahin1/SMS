import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtMoney } from '../../i18n/format'
import { useInstitutionName } from '../../features/brand/institutionName'
import ResourcePage from '../../features/r3/ResourcePage'
import RefundRequest from '../../features/r3/RefundRequest'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import StatusBadge from '../../components/StatusBadge'
import { Input } from '../../components/FormField'
import { ErrorState } from '../../components/StateViews'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { usePageEdit, usePageRole } from '../../features/admin-panel/usePageRole'
import DateRangePicker from '../../components/DateRangePicker'
import { FileDown, Printer, Share2, Image as ImageIcon } from 'lucide-react'
import CashRegister from '../../features/cashbook/CashRegister'
import CashPeriodClose from '../../features/cashbook/CashPeriodClose'
import { amount, day, minus } from '../../features/cashbook/register'
import { registerJpg, registerPdf, save, shareRegister } from '../../features/cashbook/cashbookExport'

// R3.1-R3.3 / R3.9 pages: expenses, the cash book, fee refunds and the store (docs/modules/expenses-and-cashbook, fee-refund, inventory)
const METHODS = ['cash', 'bank', 'bkash', 'nagad', 'rocket', 'other']

export function Expenses() {
  return <ResourcePage title="r3.money.expenses" endpoint="expenses"
    columns={[{ key: 'expense_date', label: 'r3.date', kind: 'date' }, { key: 'title', label: 'r3.title' }, { key: 'category', label: 'r3.category' },
      { key: 'amount', label: 'r3.amount', kind: 'money' }, { key: 'payment_method', label: 'r3.method', kind: 'enum' }, { key: 'source', label: 'r3.acc.source', kind: 'enum' }]}
    create={{ label: 'r3.money.new_expense', defaults: { payment_method: 'cash' }, fields: [{ name: 'title', label: 'r3.title', required: true },
      { name: 'category', label: 'r3.category', required: true }, { name: 'amount', label: 'r3.amount', kind: 'money', required: true },
      { name: 'expense_date', label: 'r3.date', kind: 'date', required: true }, { name: 'payment_method', label: 'r3.method', kind: 'select', options: METHODS },
      { name: 'note', label: 'r3.note', kind: 'textarea', wide: true }] }}
    actions={[{ key: 'cancel', label: 'r3.money.cancel_expense', danger: true, method: 'delete', when: r => r.source === 'manual' && !r.is_reversed && !r.reversal_of_id, path: r => `/expenses/${r.id}` }]} />
}

export function Refunds() {
  return <ResourcePage createWith={{ label: 'r3.refund.new', Form: RefundRequest }} title="r3.money.refunds" endpoint="fee-refunds" intro="r3.money.refunds_hint"
    columns={[{ key: 'original_receipt_no', label: 'r3.receipt_no' }, { key: 'amount', label: 'r3.amount', kind: 'money' }, { key: 'method', label: 'r3.method', kind: 'enum' },
      { key: 'reason', label: 'r3.reason' }, { key: 'status', label: 'r3.status', kind: 'status' }]}
    actions={[{ key: 'approve', label: 'r3.approve', when: r => r.status === 'requested', path: r => `/fee-refunds/${r.id}/approve` },
      { key: 'reject', label: 'r3.reject', danger: true, when: r => r.status === 'requested', path: r => `/fee-refunds/${r.id}/reject` },
      { key: 'process', label: 'r3.money.process', when: r => r.status === 'approved', path: r => `/fee-refunds/${r.id}/process` }]} />
}

export function Inventory() {
  const qty = [{ name: 'qty', label: 'r3.inv.qty', kind: 'money', required: true }]
  return <ResourcePage title="r3.inv.title" endpoint="inventory/items"
    columns={[{ key: 'code', label: 'r3.code' }, { key: 'name', label: 'r3.name' }, { key: 'stock', label: 'r3.inv.stock' }, { key: 'sale_price', label: 'r3.inv.price', kind: 'money' },
      { key: 'avg_cost', label: 'r3.inv.avg_cost', kind: 'money' }, { key: 'is_low', label: 'r3.inv.low', kind: 'bool' }]}
    create={{ label: 'r3.inv.new_item', fields: [{ name: 'code', label: 'r3.code', required: true }, { name: 'name', label: 'r3.name', required: true },
      { name: 'unit', label: 'r3.inv.unit' }, { name: 'sale_price', label: 'r3.inv.price', kind: 'money' }, { name: 'reorder_level', label: 'r3.inv.reorder' },
      { name: 'is_sellable', label: 'r3.inv.sellable', kind: 'checkbox' }] }}
    edit={{ fields: [{ name: 'name', label: 'r3.name', required: true }, { name: 'sale_price', label: 'r3.inv.price', kind: 'money' }, { name: 'reorder_level', label: 'r3.inv.reorder' }] }}
    actions={[{ key: 'receive', label: 'r3.inv.receive', path: () => '/inventory/receive', body: r => ({ item_id: r.id }), fields: [...qty, { name: 'unit_amount', label: 'r3.inv.unit_cost', kind: 'money', required: true },
        { name: 'payment_method', label: 'r3.inv.paid_by', kind: 'select', options: METHODS, wide: true }, { name: 'supplier', label: 'r3.inv.supplier' }, { name: 'reference', label: 'r3.inv.bill_no' }] },
      { key: 'sale', label: 'r3.inv.sell', when: r => r.is_sellable, path: () => '/inventory/sale', body: r => ({ item_id: r.id }), fields: [...qty, { name: 'payment_method', label: 'r3.method', kind: 'select', options: METHODS }] },
      { key: 'issue', label: 'r3.inv.issue', path: () => '/inventory/issue', body: r => ({ item_id: r.id }), fields: [...qty, { name: 'issued_to_type', label: 'r3.inv.issued_to', kind: 'select', options: ['student', 'teacher', 'staff', 'department'], required: true }, { name: 'note', label: 'r3.note', wide: true }] }]} />
}

// D356 CASH.1: the income and expense register (GET /cashbook/ledger) after the owner sample, with the date range and the heads as
// filters, the cash in hand (all income - all expense) on top, print / PDF / JPG / share on A4; the day close of the last day stays below
const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' })
export function CashBook() {
  const { t, i18n } = useTranslation()
  const locale = i18n.language   // D356 (9): words and digits in the same language
  const toast = useUiStore.getState().addToast
  const institution = useInstitutionName()
  const [range, setRange] = useState(() => ({ from: today(), to: today() }))
  const [heads, setHeads] = useState([])
  const sheets = useRef(null)
  const [busy, setBusy] = useState(false)
  const q = useQuery({ queryKey: ['cashbook-ledger', range.from, range.to, heads], retry: false,
    queryFn: () => api.get('/cashbook/ledger', { params: { from: range.from, to: range.to, ...(heads.length ? { heads } : {}) } }).then(r => r.data.data) })
  const d = q.data
  const name = `cashbook-${range.from}-${range.to}`
  const run = (fn) => async () => {
    const node = sheets.current
    if (!node) return
    setBusy(true)
    try { await fn(node) } catch { toast(t('r3.cash.reg.export_failed'), 'error') } finally { setBusy(false) }
  }
  const print = () => {
    document.body.classList.add('printing-cashbook')
    const done = () => { document.body.classList.remove('printing-cashbook'); window.removeEventListener('afterprint', done) }
    window.addEventListener('afterprint', done)
    window.print()
  }
  const toggle = (key) => setHeads(h => (h.includes(key) ? h.filter(k => k !== key) : [...h, key]))
  const headLabel = (h) => h.name ?? t(`r3.cash.reg.kind.${h.kind}`)
  return (
    <div>
      <PageHeader title={t('r3.cash.title')} />
      <Card>
        <div className="flex flex-wrap items-end gap-3">
          <DateRangePicker value={range} onChange={v => setRange({ from: v.from || today(), to: v.to || v.from || today() })} />
          {d && <details className="relative" data-testid="cash-heads">
            <summary className="flex h-10 cursor-pointer items-center rounded-token border border-line px-3 text-sm">
              {heads.length ? t('r3.cash.reg.heads_some', { count: heads.length }) : t('r3.cash.reg.heads_all')}</summary>
            <div className="absolute z-10 mt-1 max-h-72 w-72 overflow-y-auto rounded-token border border-line bg-surface p-2 shadow">
              {['income', 'expense'].map(side => (
                <fieldset key={side} className="mb-2"><legend className="text-xs text-content-muted">{t(`r3.cash.reg.caption_${side}`)}</legend>
                  {d.heads[side].map(h => (
                    <label key={h.key} className="flex items-center gap-2 py-0.5 text-sm">
                      <input type="checkbox" checked={heads.includes(h.key)} onChange={() => toggle(h.key)} />{headLabel(h)}</label>))}
                </fieldset>))}
              {heads.length > 0 && <Button variant="secondary" onClick={() => setHeads([])}>{t('r3.cash.reg.heads_clear')}</Button>}
            </div>
          </details>}
        </div>
      </Card>
      {q.isPending ? <Loader type="page" /> : q.isError ? <ErrorState onRetry={q.refetch} /> : (
        <>
          <Card>
            <dl className="grid gap-3 sm:grid-cols-3" data-testid="cash-in-hand">
              <div><dt className="text-sm text-content-muted">{t('r3.cash.reg.running_income')}</dt><dd className="text-lg font-medium">{amount(d.income.closing, locale)}</dd></div>
              <div><dt className="text-sm text-content-muted">{t('r3.cash.reg.running_expense')}</dt><dd className="text-lg font-medium">{amount(d.expense.closing, locale)}</dd></div>
              <div><dt className="text-sm text-content-muted">{t('r3.cash.reg.cash')}</dt><dd className="text-lg font-medium">{amount(minus(d.income.closing, d.expense.closing), locale)}</dd></div>
            </dl>
          </Card>
          <div className="mb-3 flex flex-wrap gap-2">
            <Button variant="secondary" onClick={print}><Printer aria-hidden="true" className="h-4 w-4" />{t('r3.cash.reg.print')}</Button>
            <Button variant="secondary" loading={busy} onClick={run(async (node) => save(await registerPdf(node), `${name}.pdf`))}><FileDown aria-hidden="true" className="h-4 w-4" />{t('r3.cash.reg.pdf')}</Button>
            <Button variant="secondary" loading={busy} onClick={run(async (node) => save(await registerJpg(node), `${name}.jpg`))}><ImageIcon aria-hidden="true" className="h-4 w-4" />{t('r3.cash.reg.jpg')}</Button>
            <Button variant="secondary" loading={busy} onClick={run(async (node) => { if (!(await shareRegister(node, name))) save(await registerPdf(node), `${name}.pdf`) })}><Share2 aria-hidden="true" className="h-4 w-4" />{t('r3.cash.reg.share')}</Button>
          </div>
          <CashRegister data={d} sheetsRef={sheets} institution={institution} range={range} />
        </>
      )}
      <CashDayClose date={range.to} />
      <CashPeriodClose />
    </div>
  )
}

// D82 / D356 (7): the day close of one day (the last day of the range), counted cash only, unchanged
function CashDayClose({ date }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const toast = useUiStore.getState().addToast
  // D353 (3): the admin, or a person with this page ticked "edit", closes and reopens a day; the accountant's own page closes; "view" reads
  const role = usePageRole()
  const edit = usePageEdit()
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm()
  const q = useQuery({ queryKey: ['cashbook', date], queryFn: () => api.get('/cashbook', { params: { date } }).then(r => r.data.data), retry: false })
  const post = async (action, body) => {
    try { await api.post(`/cashbook/${date}/${action}`, body); toast(t('common.saved')); qc.invalidateQueries({ queryKey: ['cashbook'] }); return true }
    catch (e) { Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => setError(f, { message: m[0] })); return false }
  }
  const d = q.data
  const figure = (k) => <div key={k}><dt className="text-sm text-content-muted">{t(`r3.cash.${k}`)}</dt><dd className="text-lg font-medium"><Ltr>{d?.[k] == null ? '—' : fmtMoney(d[k], locale)}</Ltr></dd></div>
  return (
    <div className="mt-4">
      <h2 className="mb-2 font-medium">{t('r3.cash.reg.day_close', { date: day(date, locale) })}</h2>
      {q.isPending ? <Loader /> : q.isError ? <ErrorState onRetry={q.refetch} /> : (
        <>
          <Card>
            <div className="mb-3 flex items-center gap-2"><StatusBadge status={d.status} /></div>
            <dl className="grid gap-3 sm:grid-cols-3">{['opening_cash', 'cash_in', 'cash_out', 'expected_closing', 'counted_cash', 'difference'].map(figure)}</dl>
          </Card>
          {d.status !== 'closed' ? (edit || role === 'accountant') && (
            <Card><form className="grid gap-3 sm:grid-cols-3" noValidate onSubmit={handleSubmit(v => post('close', v))}>
              <Input label={t('r3.cash.counted_cash')} ltr inputMode="decimal" error={errors.counted_cash?.message} {...register('counted_cash', { required: t('r3.cash.counted_cash') })} />
              <Input label={t('r3.cash.opening_cash')} hint={t('r3.cash.opening_hint')} ltr inputMode="decimal" error={errors.opening_cash?.message} {...register('opening_cash')} />
              <div className="flex items-end"><Button type="submit" loading={isSubmitting}>{t('r3.cash.close')}</Button></div>
            </form></Card>
          ) : edit && (
            <Card><form className="grid gap-3 sm:grid-cols-3" noValidate onSubmit={handleSubmit(v => post('reopen', { reason: v.reason }))}>
              <Input label={t('r3.reason')} error={errors.reason?.message} {...register('reason', { required: t('r3.reason') })} />
              <div className="flex items-end"><Button type="submit" variant="secondary" loading={isSubmitting}>{t('r3.cash.reopen')}</Button></div>
            </form></Card>
          )}
        </>
      )}
    </div>
  )
}
