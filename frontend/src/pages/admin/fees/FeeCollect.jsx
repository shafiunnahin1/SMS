import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useLocation } from 'react-router-dom'
import { FileDown } from 'lucide-react'
import api from '../../../api/axios'
import { useTerms } from '../../../hooks/useTerms'
import { useLocale } from '../../../ui/I18nProvider'
import { useUiStore } from '../../../store/uiStore'
import { fmtMoney } from '../../../i18n/format'
import { useReceiptPdf } from '../../../features/fees/useReceiptPdf'
import ReceiptView from '../../../features/fees/ReceiptView'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Input, Select } from '../../../components/FormField'
import Ltr from '../../../components/bidi/Ltr'
import { useAuthStore } from '../../../store/authStore'
import { batchTitle } from '../../../lib/batchLabel'

// Counter collection (Step 4.4; walking-skeleton slice): find a student -> the server's dues -> tick lines -> ONE receipt -> PDF.
// Amounts are always the server's (GET /fees/dues); the client only picks which dues.
// D275 ADF.4: a line already discounted shows its fee and discount.
// D324 FEE.2: rows - an earlier receipt's balance first, then the monthly fee (months together in one row or apart, remembered on
// this device), then each other fee; tick rows, ONE "জমা" and ONE "ছাড়" box, the balance shows live. The server spreads the paid
// amount oldest first and keeps the balance on the receipt; the next receipt carries it.
const METHODS = ['cash', 'bkash', 'nagad', 'card', 'bank_transfer', 'cheque']
const MONTHS_VIEW = 'sms.fees.months_view'   // a screen preference only (never a token)
const savedView = () => { try { return window.localStorage.getItem(MONTHS_VIEW) === 'apart' ? 'apart' : 'together' } catch { return 'together' } }

// the counter's rows from the server's due lines (amounts are always the server's)
export function counterRows(lines, view, t) {
  const rows = []
  const byReceipt = new Map(), byMonthly = new Map()
  for (const l of lines) {
    if (l.receipt_no) { if (!byReceipt.has(l.receipt_no)) byReceipt.set(l.receipt_no, []); byReceipt.get(l.receipt_no).push(l) }
  }
  for (const [no, ls] of byReceipt) rows.push({ id: `r:${no}`, kind: 'previous', label: t('fees.counter.previous_due', { no }), lines: ls })
  for (const l of lines) {
    if (l.receipt_no) continue
    if (l.frequency === 'monthly' && view === 'together') {
      const k = `m:${l.fee_category_id}:${l.batch_id ?? ''}`
      if (!byMonthly.has(k)) { byMonthly.set(k, { id: k, kind: 'months', label: l.category, lines: [] }); rows.push(byMonthly.get(k)) }
      byMonthly.get(k).lines.push(l)
    } else rows.push({ id: l.key, kind: 'line', label: l.category, lines: [l] })
  }
  return rows.map(r => ({ ...r, amount: r.lines.reduce((a, l) => a + Math.round(Number(l.amount) * 100), 0) / 100 }))
}

// `byKey`: the D169 STW.4 staff counter names dues only (never an amount): no paid / discount boxes, every ticked due paid in full
export default function FeeCollect({ byKey = false }) {
  const { t } = useTranslation()
  const term = useTerms()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const pdf = useReceiptPdf()
  const [q, setQ] = useState('')
  // D325 RCT.3: "correct" on the receipts page cancels the receipt and opens this counter for the same student; the new receipt names it
  const from = useLocation().state ?? {}
  const [corrects, setCorrects] = useState(from.corrects ?? null)
  const [student, setStudent] = useState(from.student ?? null)
  const [picked, setPicked] = useState({})
  const [method, setMethod] = useState('cash')
  // D325 RCT.4: the payment date (today by default; a past day for a receipt written offline) and, with a balance left, the next due date
  const today = new Date().toLocaleDateString('en-CA')
  const [paidOn, setPaidOn] = useState(today)
  const [dueMode, setDueMode] = useState('any')
  const [nextDue, setNextDue] = useState('')
  const [saving, setSaving] = useState(false)
  const [receipt, setReceipt] = useState(null)
  const [discount, setDiscount] = useState('')
  const [paid, setPaid] = useState('')
  const [view, setView] = useState(savedView)
  const canDiscount = !byKey   // D317 (H): whoever collects fees on this page may give a discount at the counter (the server checks it)
  const paisa = (v) => Math.round(Number(v || 0) * 100)

  const search = useQuery({ queryKey: ['students', 'find', q], enabled: q.length >= 2,
    queryFn: () => api.get('/students', { params: { q, per_page: 8 } }).then(r => r.data.data) })
  const dues = useQuery({ queryKey: ['dues', student?.id], enabled: Boolean(student),
    queryFn: () => api.get('/fees/dues', { params: { student_id: student.id } }).then(r => r.data.data) })

  // D324 FEE.4: the new receipt in its own design (logo, QR, totals) with print / PDF / JPG / share; not on the staff counter (D169)
  const full = useQuery({ queryKey: ['fee-receipt', receipt?.id], enabled: Boolean(receipt) && !byKey,
    queryFn: () => api.get(`/fees/receipt/${receipt.id}`, { params: { format: 'json' } }).then(r => r.data.data) })
  // D347 YE.1: admission into the next academic year on this receipt (the next class picked, changeable); its "new:" lines join the dues
  const [nyOn, setNyOn] = useState(false)
  const [nyProgram, setNyProgram] = useState(null)
  const [nyGroup, setNyGroup] = useState(null)
  const ny = useQuery({ queryKey: ['next-year-preview', student?.id, nyProgram, nyGroup], enabled: Boolean(student) && !byKey,
    queryFn: () => api.get('/fees/next-year-preview', { params: { student_id: student.id, ...(nyProgram ? { program_id: nyProgram } : {}), ...(nyGroup ? { group_id: nyGroup } : {}) } }).then(r => r.data.data) })
  const nyProg = ny.data?.programs?.find(p => p.id === ny.data?.program_id)
  const nyNeedsGroup = Boolean(nyProg?.has_groups) && !nyGroup
  const nyLines = nyOn && ny.data && !ny.data.reason && !nyNeedsGroup ? (ny.data.lines ?? []) : []
  const lines = useMemo(() => [...(dues.data?.lines ?? []), ...nyLines], [dues.data, nyLines])
  const rows = useMemo(() => counterRows(lines, view, t), [lines, view, t])
  const selected = rows.filter(r => picked[r.id])
  const total = paisa(selected.reduce((a, r) => a + r.amount, 0))
  const off = canDiscount ? paisa(discount) : 0
  const pay = paid === '' ? Math.max(0, total - off) : paisa(paid)   // "জমা" starts as everything after the discount
  const left = total - pay - off
  const bad = !byKey && (left < 0 || pay < 0 || off < 0 || pay + off <= 0)

  const switchView = (v) => { setView(v); setPicked({}); try { window.localStorage.setItem(MONTHS_VIEW, v) } catch { /* private mode: not remembered */ } }
  const choose = (s) => { setNyOn(false); setNyProgram(null); setNyGroup(null); setStudent(s); setCorrects(null); setPicked({}); setDiscount(''); setPaid(''); setReceipt(null); setQ('') }
  const collect = async () => {
    setSaving(true)
    try {
      const keys = selected.flatMap(r => r.lines.map(l => l.key))
      const { data } = await api.post('/fees/collect', byKey ? { student_id: student.id, payment_method: method, lines: keys.map(key => ({ key })) }
        : { student_id: student.id, payment_method: method, keys, paid: (pay / 100).toFixed(2), ...(off > 0 ? { discount } : {}), ...(corrects ? { corrects } : {}),
            ...(paidOn && paidOn !== today ? { paid_on: paidOn } : {}), ...(keys.some(k => k.startsWith('new:')) ? { next_year: { program_id: ny.data.program_id, ...(nyGroup ? { group_id: nyGroup } : {}) } } : {}), ...(left > 0 && dueMode === 'by' && nextDue ? { next_due_date: nextDue } : {}) })
      setReceipt(data.data); setCorrects(null); setPaidOn(today); setDueMode('any'); setNextDue(''); setPicked({}); setDiscount(''); setPaid('')
      useUiStore.getState().addToast(t('fees.collected', { no: data.data.receipt_no }))
      qc.invalidateQueries({ queryKey: ['dues', student.id] }); qc.invalidateQueries({ queryKey: ['next-year-preview', student.id] }); setNyOn(false)
    } catch { /* toast from the interceptor; validation keeps the selection */ } finally { setSaving(false) }
  }

  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('fees.collect_title')} />
      <Card className="flex flex-col gap-2">
        <Input type="search" label={t('fees.find_student')} placeholder={t('students.search_hint')} value={q} onChange={e => setQ(e.target.value)} />
        {q.length >= 2 && (search.isPending ? <Loader type="skeleton" rows={3} /> : search.isError ? <ErrorState onRetry={search.refetch} />
          : !search.data.length ? <EmptyState /> : (
            <ul className="flex flex-col gap-1" data-testid="student-results">
              {search.data.map(s => (
                <li key={s.id}><button type="button" onClick={() => choose(s)} className="w-full text-start px-3 h-row rounded-token hover:bg-primary-soft flex items-center justify-between gap-2">
                  <span dir="auto">{s.name}</span><span className="text-sm text-content-muted"><Ltr>{s.student_id}</Ltr> · {batchTitle(s.batch)}</span>
                </button></li>
              ))}
            </ul>))}
      </Card>

      {student && (
        <Card className="flex flex-col gap-3" data-testid="dues-card">
          <div className="flex flex-wrap items-baseline justify-between gap-2">
            {corrects && <p className="text-sm font-semibold text-danger" data-testid="correcting">{t('fees.receipts_page.correcting', { no: corrects })}</p>}
            <h2 className="font-semibold" dir="auto">{student.name} <span className="text-sm text-content-muted"><Ltr>{student.student_id}</Ltr></span></h2>
            <span className="text-sm text-content-muted">{t('fees.dues')}: <Ltr>{dues.data ? fmtMoney(dues.data.total, locale) : '…'}</Ltr></span>
          </div>
          {!byKey && ny.data?.academic_year && !ny.data.reason && (
            <div className="flex flex-wrap items-end gap-3 rounded-token border p-3" data-testid="next-year">
              <label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={nyOn} onChange={e => { setNyOn(e.target.checked); setPicked({}) }} className="h-4 w-4 accent-[var(--color-primary)]" data-testid="next-year-on" />
                {t('fees.next_year.title', { year: ny.data.academic_year.name })}</label>
              {nyOn && <Select label={term('program')} value={String(ny.data.program_id ?? '')} onChange={e => { setNyProgram(Number(e.target.value)); setNyGroup(null); setPicked({}) }}
                options={ny.data.programs.map(p => ({ value: String(p.id), label: p.name }))} className="w-48" data-testid="next-year-class" />}
              {nyOn && nyProg?.has_groups && <Select label={t('fees.next_year.group')} value={String(nyGroup ?? '')} onChange={e => { setNyGroup(e.target.value ? Number(e.target.value) : null); setPicked({}) }}
                options={[{ value: '', label: '—' }, ...ny.data.groups.map(g => ({ value: String(g.id), label: g.name }))]} className="w-48" data-testid="next-year-group" />}
              {nyOn && <p className="text-xs text-content-muted w-full">{nyNeedsGroup ? t('fees.next_year.pick_group') : !ny.data.lines.length ? t('fees.next_year.no_fee') : t('fees.next_year.hint')}</p>}
            </div>
          )}
          {dues.isPending ? <Loader type="skeleton" rows={4} /> : dues.isError ? <ErrorState onRetry={dues.refetch} /> : !lines.length ? <EmptyState title={t('fees.no_dues')} /> : (
            <>
              <div className="flex items-center gap-2 text-sm" role="group" aria-label={t('fees.counter.months_view')}>
                <span className="text-content-muted">{t('fees.counter.months_view')}:</span>
                {['together', 'apart'].map(v => <Button key={v} variant={view === v ? 'secondary' : 'ghost'} onClick={() => switchView(v)} aria-pressed={view === v} data-view={v}>{t(`fees.counter.${v}`)}</Button>)}
              </div>
              <table className="w-full text-sm">
                <thead><tr className="border-b text-content-muted">
                  <th className="w-10" /><th className="text-start py-2">{t('fees.category')}</th><th className="text-start">{term('batch')}</th>
                  <th className="text-start">{t('fees.period')}</th><th className="text-end">{t('fees.amount')}</th></tr></thead>
                <tbody>
                  {rows.map(r => { const l = r.lines[0]; return (
                    <tr key={r.id} className="border-b h-row" data-row={r.kind}>
                      <td><input type="checkbox" aria-label={r.kind === 'line' ? `${l.category} ${l.period}` : r.label} checked={Boolean(picked[r.id])} onChange={e => setPicked(p => ({ ...p, [r.id]: e.target.checked }))} className="h-4 w-4 accent-[var(--color-primary)]" /></td>
                      <td><bdi>{r.kind === 'previous' ? <Ltr>{r.label}</Ltr> : r.label}</bdi></td>
                      <td><bdi>{l.academic_year ? t('fees.next_year_place', { year: l.academic_year }) : (dues.data.batches?.[l.batch_id] ?? '')}</bdi></td>
                      <td><Ltr>{r.lines.map(x => x.period).join(', ')}</Ltr></td>
                      <td className="text-end"><Ltr>{fmtMoney(r.amount, locale)}</Ltr>
                        {r.kind === 'line' && Number(l.discount) > 0 && <span className="block text-xs text-content-muted" data-testid="line-discount">{t('fees.gross')} <Ltr>{fmtMoney(l.gross, locale)}</Ltr> · {t('fees.discount')} <Ltr>{fmtMoney(l.discount, locale)}</Ltr></span>}</td>
                    </tr>) })}
                </tbody>
              </table>
              <div className="flex flex-wrap items-end gap-3" data-testid="counter-totals">
                <span className="text-sm">{t('fees.counter.dues_total')}: <strong><Ltr>{fmtMoney(total / 100, locale)}</Ltr></strong></span>
                {canDiscount && <Input label={t('fees.counter.discount_box')} ltr inputMode="decimal" value={discount} onChange={e => setDiscount(e.target.value)} disabled={!selected.length} className="sm:w-36" data-testid="discount-input" />}
                {!byKey && <Input label={t('fees.counter.paid')} ltr inputMode="decimal" value={paid === '' && selected.length ? (pay / 100).toFixed(2) : paid} onChange={e => setPaid(e.target.value)} disabled={!selected.length} className="sm:w-36" data-testid="paid-input" />}
                {!byKey && <span className="text-sm" data-testid="balance">{t('fees.counter.balance')}: <strong><Ltr>{fmtMoney(Math.max(0, left) / 100, locale)}</Ltr></strong></span>}
              </div>
              {!byKey && selected.length > 0 && left > 0 && (
                <div className="flex flex-wrap items-end gap-3" data-testid="next-due">
                  <fieldset className="flex flex-wrap items-center gap-3 text-sm"><legend className="mb-1 text-sm">{t('fees.counter.next_due')}</legend>
                    {['any', 'by'].map(m => (
                      <label key={m} className="flex items-center gap-1"><input type="radio" name="next-due" checked={dueMode === m} onChange={() => setDueMode(m)} />{t(`fees.counter.next_due_${m}`)}</label>
                    ))}
                  </fieldset>
                  {dueMode === 'by' && <Input type="date" ltr label={t('fees.counter.next_due_date')} min={paidOn || today} value={nextDue} onChange={e => setNextDue(e.target.value)} className="sm:w-44" data-testid="next-due-date" />}
                </div>
              )}
              {selected.length > 0 && left < 0 && <p className="text-sm text-danger" role="alert">{t('fees.counter.too_much')}</p>}
              {canDiscount && <p className="text-xs text-content-muted">{t('fees.discount_admin_hint')}</p>}
              <div className="flex flex-wrap items-end justify-between gap-3">
                {!byKey && <Input type="date" ltr label={t('fees.counter.paid_on')} max={today} value={paidOn} onChange={e => setPaidOn(e.target.value)} className="sm:w-44" data-testid="paid-on" />}
                <Select label={t('fees.method')} value={method} onChange={e => setMethod(e.target.value)} options={METHODS.map(m => ({ value: m, label: t(`fees.methods.${m}`) }))} className="w-48" />
                <div className="flex items-center gap-3">
                  <Button write onClick={collect} loading={saving} disabled={!selected.length || bad} data-testid="collect">{t('fees.pay')}</Button>
                </div>
              </div>
            </>
          )}
        </Card>
      )}

      {receipt && (
        <Card className="flex flex-wrap items-center justify-between gap-3" data-testid="receipt-card">
          <div>
            <p className="font-semibold">{t('fees.receipt')} <Ltr>{receipt.receipt_no}</Ltr></p>
            <p className="text-sm text-content-muted">{receipt.lines.length} × · {t('common.total')} <Ltr>{fmtMoney(receipt.total, locale)}</Ltr>
              {receipt.balance !== undefined && Number(receipt.balance) > 0 && <> · {t('fees.counter.balance')} <Ltr>{fmtMoney(receipt.balance, locale)}</Ltr></>}</p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button variant="secondary" onClick={() => pdf.open(receipt.id, false, 1, receipt.receipt_no)} loading={pdf.loading}><FileDown aria-hidden="true" className="h-4 w-4" />{t('fees.open_pdf')}</Button>
            <Button variant="ghost" onClick={() => pdf.open(receipt.id, true, 1, receipt.receipt_no)} loading={pdf.loading}><FileDown aria-hidden="true" className="h-4 w-4" />{t('fees.open_pdf_bw')}</Button>
          </div>
        </Card>
      )}
      {receipt && !byKey && full.data && <Card><ReceiptView receipt={full.data} onPdf={(copies, look) => pdf.open(receipt.id, look !== 'colour', copies, receipt.receipt_no)} pdfLoading={pdf.loading} /></Card>}
    </div>
  )
}
