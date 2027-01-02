import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { QRCodeSVG } from 'qrcode.react'
import { FileDown, Printer, Share2, Image as ImageIcon } from 'lucide-react'
import { useTerms } from '../../hooks/useTerms'
import { fmtDate, fmtMoney, fmtNumber } from '../../i18n/format'
import { useUiStore } from '../../store/uiStore'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import { downloadReceiptJpg, shareReceiptJpg } from './receiptImage'

// D324 FEE.4: the money receipt on screen - the logo on one side and the QR on the other; the institution's name, address and phone;
// student, class, roll, receipt no, date; the lines; total due, discount, paid, balance; the signature line. Print, PDF (`onPdf`, signed
// in only), JPG download and JPG share. The QR page (/r/:code) shows this same view without the PDF button.
export default function ReceiptView({ receipt, onPdf = null, pdfLoading = false }) {
  const { t, i18n } = useTranslation()
  const term = useTerms()
  const locale = i18n.language === 'en' ? 'en' : 'bn'   // D328 RCT.5: the receipt follows the language of its texts
  const bnd = (v) => (locale === 'bn' ? String(v).replace(/[0-9]/g, d => '০১২৩৪৫৬৭৮৯'[d]) : String(v))   // D328 RCT.5 (D210): Bangla digits on a Bangla receipt
  const ref = useRef(null)
  const [busy, setBusy] = useState(false)
  const [copies, setCopies] = useState(1)   // D325: default without the office copy
  const [colour, setColour] = useState(false)   // D330 RCT.6: black-and-white by default; colour on request
  // D330 RCT.6: the two looks in theme tokens. Black-and-white: greys only. Colour: the primary - the title band solid with the
  // on-primary text; head, table head and footer a strong tint with the normal text; no primary text on a primary background.
  const tint = 'bg-[color-mix(in_srgb,var(--color-primary)_32%,var(--surface))]'
  const look = colour
    ? { rule: 'bg-primary', ring: 'border-primary', head: tint, band: 'bg-primary text-on-primary', th: 'bg-[color-mix(in_srgb,var(--color-primary)_35%,var(--surface))]', foot: tint }
    : { rule: 'bg-content', ring: 'border-content', head: 'bg-surface-muted', band: 'bg-content-muted text-surface', th: 'bg-surface-muted', foot: 'bg-surface-muted' }
  const inst = receipt.institution ?? {}
  const money = (v) => <Ltr>{bnd(fmtMoney(v, locale))}</Ltr>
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
  // D328 RCT.5: the owner's receipt design (owner/receipt-design-D328.html) in theme tokens - a top rule; logo, large name, address,
  // phones and email, the QR; the title band; student, receipt no, date, class, roll; the fee table; amount in words beside total /
  // paid / due; payment method and collector; two signatures; one footer line of the name and slogan. A full A5 height; the whole
  // receipt in the user's language (numbers and dates too). "With office copy" shows two labelled halves (D303).
  const num = (v) => (v === null || v === undefined || v === '' ? '—' : /^\d+$/.test(String(v)) ? bnd(fmtNumber(Number(v), locale)) : v)
  const sheet = (copy) => (
    <div key={copy} className="receipt-sheet relative flex [-webkit-print-color-adjust:exact] [print-color-adjust:exact] min-h-[210mm] w-[148mm] shrink-0 flex-col border border-line bg-surface text-sm text-content" data-testid="receipt-view" data-copy={copy} data-look={colour ? 'colour' : 'bw'}>
      <div className={`absolute inset-x-0 top-0 h-1.5 ${look.rule}`} aria-hidden="true" />
      <div className={`grid grid-cols-[4.5rem_1fr_auto] items-center gap-4 border-b border-line px-5 pb-4 pt-6 ${look.head}`}>
        <div className={`grid h-16 w-16 place-items-center rounded-full border-2 bg-surface p-1 ${look.ring}`}>
          {inst.logo ? <img src={inst.logo} alt="" className="h-full w-full rounded-full object-contain" /> : <span className="h-full w-full rounded-full border border-primary-soft" />}
        </div>
        <div className="min-w-0">
          <p className="text-xl font-bold leading-tight text-content" dir="auto">{inst.name}</p>
          {inst.address && <p className="mt-1 text-xs text-content" dir="auto">{inst.address}</p>}
          {(inst.phone || inst.email) && <p className="text-xs text-content"><Ltr>{[inst.phone, inst.email].filter(Boolean).join(' · ')}</Ltr></p>}
        </div>
        <div className="shrink-0 border border-line bg-surface p-1" data-testid="receipt-qr">{receipt.qr_url && <QRCodeSVG value={receipt.qr_url} size={64} />}</div>
      </div>
      <div className={`mx-5 mt-4 flex min-h-11 items-center justify-between gap-2 px-3 py-1.5 ${look.band}`} data-testid="receipt-band">
        <h2 className="whitespace-nowrap text-base font-bold">{t('fees.receipt_view.title')}</h2>
        {receipt.cancellation && <span className="rounded-token border border-danger bg-surface px-2 text-xs font-semibold text-danger" data-testid="receipt-cancelled">
          {receipt.cancellation.new_receipt_no ? t('fees.receipt_view.corrected', { no: receipt.cancellation.new_receipt_no }) : t('fees.receipt_view.cancelled')}</span>}
        {copy !== 'single' && <span className="text-xs" data-testid="receipt-copy-label">{t(`fees.receipt_view.copy_${copy}`)}</span>}
      </div>
      {receipt.corrects && <p className="px-5 pt-1 text-xs" data-testid="receipt-corrects">{t('fees.receipt_view.corrects', { no: receipt.corrects })}</p>}
      <div className="border-b border-line px-5 py-3">
        <p className="mb-2"><span className="text-content-muted">{t('fees.receipt_view.student')}: </span><span className="text-base font-semibold" dir="auto">{receipt.student?.name}</span>
          <span className="ms-2 text-content-muted">{t('fees.receipt_view.student_id')}: </span><Ltr>{receipt.student?.student_id ? bnd(receipt.student.student_id) : ''}</Ltr></p>
        <div className="grid grid-cols-2 gap-x-6 gap-y-1 text-xs">
          <p><span className="font-semibold text-content-muted">{t('fees.receipt_view.no')}: </span><Ltr>{receipt.receipt_no}</Ltr></p>
          <p><span className="font-semibold text-content-muted">{t('fees.receipt_view.date')}: </span>{receipt.paid_at ? bnd(fmtDate(receipt.paid_at, locale)) : '—'}</p>
          <p><span className="font-semibold text-content-muted">{term('program')}: </span><span dir="auto">{receipt.place ?? <>{receipt.class ?? '—'}{receipt.group ? ` · ${receipt.group}` : ''}{receipt.section ? ` · ${receipt.section}` : ''}</>}</span></p>
          <p><span className="font-semibold text-content-muted">{t('fees.receipt_view.roll')}: </span>{num(receipt.roll)}</p>
        </div>
      </div>
      <div className="px-5 pt-4">
        <table className="w-full table-fixed border-collapse border border-line text-xs">
          <thead><tr className={look.th}><th className="w-10 border border-line p-2 text-center">{t('fees.receipt_view.sl')}</th><th className="border border-line p-2 text-start">{t('fees.receipt_view.item')}</th><th className="w-28 border border-line p-2 text-end">{t('fees.receipt_view.paid')}</th></tr></thead>
          <tbody>
            {(receipt.lines ?? []).map(l => (
              <tr key={l.line_no}><td className="border border-line p-2 text-center text-content-muted">{num(l.line_no)}</td><td className="border border-line p-2" dir="auto">{l.category}{l.period && l.period !== 'once' ? ` (${bnd(l.period)})` : ''}</td><td className="whitespace-nowrap border border-line p-2 text-end">{money(l.paid_amount)}</td></tr>
            ))}
          </tbody>
        </table>
      </div>
      <div className="grid grid-cols-[1fr_13rem] items-start gap-4 px-5 pt-3">
        <p className="py-2 text-xs">{receipt.total_words && <><span className="font-semibold">{t('fees.receipt_view.in_words')}:</span> {receipt.total_words}</>}</p>
        <table className="w-full border-collapse text-xs" data-testid="receipt-totals">
          <tbody>
            {(discount || left) && row(t('fees.receipt_view.dues_total'), money(receipt.dues_total), 'font-bold')}
            {discount && row(t('fees.receipt_view.discount'), money(receipt.discount_total))}
            {row(t('fees.receipt_view.total_paid'), money(receipt.total))}
            {left && row(t('fees.receipt_view.balance'), <>{money(receipt.balance)}{receipt.carried_to && <> ({t('fees.receipt_view.carried_to')} <Ltr>{receipt.carried_to}</Ltr>)</>}</>, 'font-bold', 'receipt-balance')}
          </tbody>
        </table>
      </div>
      <div className="flex flex-wrap items-center justify-between gap-2 px-5 pt-3 text-xs text-content-muted">
        <span>{t('fees.receipt_view.method')}: {receipt.payment_method ? t(`fees.methods.${receipt.payment_method}`, { defaultValue: receipt.payment_method }) : '—'}</span>
      </div>
      {receipt.next_due_date && <p className="px-5 pt-1 text-xs" data-testid="receipt-next-due">{t('fees.receipt_view.next_due')}: <span className="font-semibold">{bnd(fmtDate(receipt.next_due_date, locale))}</span></p>}
      <div className="mx-5 mt-auto flex min-h-32 items-end justify-between gap-6 pb-4">
        <div className="w-40 border-t border-content-muted pt-1 text-center text-xs">{t('fees.receipt_view.payer_signature')}<small className="block text-content-muted">{t('fees.receipt_view.payer_hint')}</small></div>
        <div className="w-40 border-t border-content-muted pt-1 text-center text-xs">{t('fees.receipt_view.signature')}{receipt.collector && <small className="block text-content-muted" dir="auto">{receipt.collector}</small>}</div>
      </div>
      {receipt.footer && <p className={`flex min-h-9 items-center justify-center border-t border-line px-4 py-1 text-center text-xs text-content ${look.foot}`} dir="auto" data-testid="receipt-footer">{`${inst.name ?? ''} · ${receipt.footer}`}</p>}
    </div>
  )
  const row = (label, value, cls = '', testid) => (
    <tr className={`border-y border-line ${cls}`} data-testid={testid}><td className="p-1.5 text-end">{label}</td><td className="whitespace-nowrap p-1.5 text-end">{value}</td></tr>
  )
  return (
    <div className="flex flex-col gap-3" data-printable>   {/* D361 PRB.1: a receipt is something to print */}
      <div className="flex flex-wrap gap-2 receipt-no-print" role="radiogroup" aria-label={t('fees.receipt_view.copies')}>
        {[1, 2].map(n => (
          <label key={n} className="flex items-center gap-1 text-sm"><input type="radio" name="receipt-copies" checked={copies === n} onChange={() => setCopies(n)} data-copies={n} />
            {t(n === 1 ? 'fees.receipt_view.without_office' : 'fees.receipt_view.with_office')}</label>
        ))}
        <span className="mx-2 border-s border-line" aria-hidden="true" />
        {[false, true].map(c => (
          <label key={String(c)} className="flex items-center gap-1 text-sm"><input type="radio" name="receipt-look" checked={colour === c} onChange={() => setColour(c)} data-look={c ? 'colour' : 'bw'} />
            {t(c ? 'fees.receipt_view.look_colour' : 'fees.receipt_view.look_bw')}</label>
        ))}
      </div>
      <div className="overflow-x-auto">
        <div ref={ref} className="receipt-print inline-flex gap-2 bg-surface" data-copies={copies}>{(copies === 2 ? ['office', 'student'] : ['single']).map(sheet)}</div>
      </div>
      <div className="receipt-no-print flex flex-wrap gap-2">
        <Button variant="secondary" onClick={printReceipt}><Printer aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.print')}</Button>
        {onPdf && <Button variant="secondary" onClick={() => (colour ? onPdf(copies, 'colour') : onPdf(copies))} loading={pdfLoading}><FileDown aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.pdf')}</Button>}
        <Button variant="secondary" onClick={jpg} loading={busy} data-action="receipt-jpg"><ImageIcon aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.jpg')}</Button>
        <Button variant="secondary" onClick={share} loading={busy} data-action="receipt-share"><Share2 aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.share')}</Button>
      </div>
    </div>
  )
}
