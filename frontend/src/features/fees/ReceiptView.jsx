import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { QRCodeSVG } from 'qrcode.react'
import { FileDown, Printer, Share2, Image as ImageIcon } from 'lucide-react'
import { useTerms } from '../../hooks/useTerms'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney } from '../../i18n/format'
import { useUiStore } from '../../store/uiStore'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import { downloadReceiptJpg, shareReceiptJpg } from './receiptImage'

// D324 FEE.4: the money receipt on screen - the logo on one side and the QR on the other; the institution's name, address and phone;
// student, class, roll, receipt no, date; the lines; total due, discount, paid, balance; the signature line. Print, PDF (`onPdf`, signed
// in only), JPG download and JPG share. The QR page (/r/:code) shows this same view without the PDF button.
export default function ReceiptView({ receipt, onPdf = null, pdfLoading = false }) {
  const { t } = useTranslation()
  const term = useTerms()
  const { locale } = useLocale()
  const ref = useRef(null)
  const [busy, setBusy] = useState(false)
  const [copies, setCopies] = useState(1)   // D325: default without the office copy
  const inst = receipt.institution ?? {}
  const money = (v) => <Ltr>{fmtMoney(v, locale)}</Ltr>
  const discount = Number(receipt.discount_total ?? 0) > 0
  const left = Number(receipt.balance_left ?? 0) > 0
  const run = (fn) => async () => {
    setBusy(true)
    try { await fn() } catch { useUiStore.getState().addToast(t('fees.receipt_view.image_failed'), 'error') } finally { setBusy(false) }
  }
  const jpg = run(() => downloadReceiptJpg(ref.current, receipt.receipt_no))
  const share = run(async () => { if (!(await shareReceiptJpg(ref.current, receipt.receipt_no))) await downloadReceiptJpg(ref.current, receipt.receipt_no) })
  const printReceipt = () => {
    document.body.classList.add('printing-receipt')
    const done = () => { document.body.classList.remove('printing-receipt'); window.removeEventListener('afterprint', done) }
    window.addEventListener('afterprint', done)
    window.print()
  }
  // D325 RCT.1: after the owner's sample - a fixed A5 width (so the JPG keeps the page's size), logo + name/address/phone + QR on top;
  // student, class, roll, receipt no, date; a ruled table (no, item, amount) whose last rows are the totals (no overlap in the JPG);
  // next due date, signature, the footer line from general settings. "With office copy" shows two labelled halves (D303).
  const sheet = (copy) => (
    <div key={copy} className="receipt-sheet flex w-[148mm] shrink-0 flex-col border border-content bg-surface text-sm text-content" data-testid="receipt-view" data-copy={copy}>
      <div className="flex items-start gap-3 border-b border-content p-3">
        <div className="h-14 w-14 shrink-0">{inst.logo && <img src={inst.logo} alt="" className="h-14 w-14 object-contain" />}</div>
        <div className="min-w-0 flex-1">
          <p className="text-lg font-bold text-primary-fg" dir="auto">{inst.name}</p>
          {inst.address && <p className="text-xs" dir="auto">{inst.address}</p>}
          {(inst.phone || inst.email) && <p className="text-xs"><Ltr>{[inst.phone, inst.email].filter(Boolean).join(' · ')}</Ltr></p>}
        </div>
        <div className="shrink-0 rounded-token border border-content p-1" data-testid="receipt-qr">{receipt.qr_url && <QRCodeSVG value={receipt.qr_url} size={64} />}</div>
      </div>
      <div className="flex items-center justify-between px-3 pt-2">
        <span className="rounded-token bg-primary px-3 py-0.5 text-xs font-medium text-on-primary">{t('fees.receipt_view.title')}</span>
        {receipt.cancellation && <span className="rounded-token border border-danger px-2 text-xs font-semibold text-danger" data-testid="receipt-cancelled">
          {receipt.cancellation.new_receipt_no ? t('fees.receipt_view.corrected', { no: receipt.cancellation.new_receipt_no }) : t('fees.receipt_view.cancelled')}</span>}
        {copy !== 'single' && <span className="text-xs text-content-muted" data-testid="receipt-copy-label">{t(`fees.receipt_view.copy_${copy}`)}</span>}
      </div>
      {receipt.corrects && <p className="px-3 pt-1 text-xs" data-testid="receipt-corrects">{t('fees.receipt_view.corrects', { no: receipt.corrects })}</p>}
      <div className="grid grid-cols-2 gap-x-3 gap-y-1 border-b border-content px-3 py-2">
        <p className="col-span-2"><span className="text-content-muted">{t('fees.receipt_view.student')}: </span><span className="font-semibold" dir="auto">{receipt.student?.name}</span> (<Ltr>{receipt.student?.student_id}</Ltr>)</p>
        <p><span className="text-content-muted">{t('fees.receipt_view.no')}: </span><span className="font-semibold"><Ltr>{receipt.receipt_no}</Ltr></span></p>
        <p><span className="text-content-muted">{t('fees.receipt_view.date')}: </span>{receipt.paid_at ? fmtDate(receipt.paid_at, locale) : '—'}</p>
        <p><span className="text-content-muted">{term('program')}: </span><span dir="auto">{receipt.class ?? '—'}{receipt.section ? ` · ${receipt.section}` : ''}</span></p>
        <p><span className="text-content-muted">{t('fees.receipt_view.roll')}: </span>{receipt.roll ?? '—'}</p>
      </div>
      <table className="mx-3 mt-2 border-collapse text-sm" data-testid="receipt-totals">
        <thead><tr className="bg-primary text-on-primary"><th className="border border-content p-1 text-start">{t('fees.receipt_view.sl')}</th><th className="border border-content p-1 text-start">{t('fees.receipt_view.item')}</th><th className="border border-content p-1 text-end">{t('fees.receipt_view.paid')}</th></tr></thead>
        <tbody>
          {(receipt.lines ?? []).map(l => (
            <tr key={l.line_no}><td className="border border-content p-1">{l.line_no}</td><td className="border border-content p-1" dir="auto">{l.category}{l.period && l.period !== 'once' ? ` (${l.period})` : ''}</td><td className="whitespace-nowrap border border-content p-1 text-end">{money(l.paid_amount)}</td></tr>
          ))}
          {discount && row(t('fees.receipt_view.dues_total'), money(receipt.dues_total))}
          {discount && row(t('fees.receipt_view.discount'), money(receipt.discount_total))}
          {row(t('fees.receipt_view.total_paid'), money(receipt.total), 'font-semibold')}
          {left && row(t('fees.receipt_view.balance'), <>{money(receipt.balance)}{receipt.carried_to && <> ({t('fees.receipt_view.carried_to')} <Ltr>{receipt.carried_to}</Ltr>)</>}</>, '', 'receipt-balance')}
        </tbody>
      </table>
      <div className="px-3 pt-2 text-xs">
        {receipt.total_words && <p>{t('fees.receipt_view.in_words')}: {receipt.total_words}</p>}
        {receipt.next_due_date && <p data-testid="receipt-next-due">{t('fees.receipt_view.next_due')}: <span className="font-semibold">{fmtDate(receipt.next_due_date, locale)}</span></p>}
      </div>
      <div className="mt-8 flex justify-end px-3 pb-2"><div className="min-w-[9rem] border-t border-content pt-1 text-center text-xs">{receipt.collector && <span className="block">{receipt.collector}</span>}{t('fees.receipt_view.signature')}</div></div>
      {receipt.footer && <p className="border-t border-content px-3 py-1 text-center text-xs" dir="auto" data-testid="receipt-footer">{receipt.footer}</p>}
    </div>
  )
  const row = (label, value, cls = '', testid) => (
    <tr className={cls} data-testid={testid}><td colSpan={2} className="border border-content p-1 text-end">{label}</td><td className="whitespace-nowrap border border-content p-1 text-end">{value}</td></tr>
  )
  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap gap-2 receipt-no-print" role="radiogroup" aria-label={t('fees.receipt_view.copies')}>
        {[1, 2].map(n => (
          <label key={n} className="flex items-center gap-1 text-sm"><input type="radio" name="receipt-copies" checked={copies === n} onChange={() => setCopies(n)} data-copies={n} />
            {t(n === 1 ? 'fees.receipt_view.without_office' : 'fees.receipt_view.with_office')}</label>
        ))}
      </div>
      <div className="overflow-x-auto">
        <div ref={ref} className="receipt-print inline-flex gap-2 bg-surface">{(copies === 2 ? ['office', 'student'] : ['single']).map(sheet)}</div>
      </div>
      <div className="receipt-no-print flex flex-wrap gap-2">
        <Button variant="secondary" onClick={printReceipt}><Printer aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.print')}</Button>
        {onPdf && <Button variant="secondary" onClick={() => onPdf(copies)} loading={pdfLoading}><FileDown aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.pdf')}</Button>}
        <Button variant="secondary" onClick={jpg} loading={busy} data-action="receipt-jpg"><ImageIcon aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.jpg')}</Button>
        <Button variant="secondary" onClick={share} loading={busy} data-action="receipt-share"><Share2 aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.share')}</Button>
      </div>
    </div>
  )
}
