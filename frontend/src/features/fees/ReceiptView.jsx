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
  return (
    <div className="flex flex-col gap-3">
      <div ref={ref} className="receipt-sheet rounded-token border border-line bg-surface p-4 text-sm text-content" data-testid="receipt-view">
        <div className="flex items-start justify-between gap-3">
          <div className="h-16 w-16 shrink-0">{inst.logo && <img src={inst.logo} alt="" className="h-16 w-16 object-contain" />}</div>
          <div className="min-w-0 flex-1 text-center">
            <p className="text-lg font-bold text-primary-fg" dir="auto">{inst.name}</p>
            {inst.address && <p className="text-xs" dir="auto">{inst.address}</p>}
            {inst.phone && <p className="text-xs"><Ltr>{inst.phone}</Ltr></p>}
            <p className="mt-1 inline-block rounded-token bg-primary px-3 py-0.5 text-xs font-medium text-on-primary">{t('fees.receipt_view.title')}</p>
          </div>
          <div className="h-16 w-16 shrink-0" data-testid="receipt-qr">{receipt.qr_url && <QRCodeSVG value={receipt.qr_url} size={64} />}</div>
        </div>
        <dl className="mt-3 grid grid-cols-2 gap-x-3 gap-y-1">
          <div><dt className="inline text-content-muted">{t('fees.receipt_view.no')}: </dt><dd className="inline font-semibold"><Ltr>{receipt.receipt_no}</Ltr></dd></div>
          <div><dt className="inline text-content-muted">{t('fees.receipt_view.date')}: </dt><dd className="inline">{receipt.paid_at ? fmtDate(receipt.paid_at, locale) : '—'}</dd></div>
          <div className="col-span-2"><dt className="inline text-content-muted">{t('fees.receipt_view.student')}: </dt><dd className="inline" dir="auto">{receipt.student?.name} (<Ltr>{receipt.student?.student_id}</Ltr>)</dd></div>
          <div><dt className="inline text-content-muted">{term('program')}: </dt><dd className="inline" dir="auto">{receipt.class ?? '—'}{receipt.section ? ` · ${receipt.section}` : ''}</dd></div>
          <div><dt className="inline text-content-muted">{t('fees.receipt_view.roll')}: </dt><dd className="inline">{receipt.roll ?? '—'}</dd></div>
        </dl>
        <table className="mt-3 w-full border-collapse text-sm">
          <thead><tr className="bg-primary text-on-primary"><th className="p-1 text-start">{t('fees.receipt_view.item')}</th><th className="p-1 text-end">{t('fees.receipt_view.paid')}</th></tr></thead>
          <tbody>
            {(receipt.lines ?? []).map(l => (
              <tr key={l.line_no} className="border-b border-line"><td className="p-1" dir="auto">{l.category}{l.period && l.period !== 'once' ? ` (${l.period})` : ''}</td><td className="p-1 text-end">{money(l.paid_amount)}</td></tr>
            ))}
          </tbody>
        </table>
        <dl className="mt-2 flex flex-col items-end gap-0.5" data-testid="receipt-totals">
          {discount && <div><dt className="inline">{t('fees.receipt_view.dues_total')}: </dt><dd className="inline">{money(receipt.dues_total)}</dd></div>}
          {discount && <div><dt className="inline">{t('fees.receipt_view.discount')}: </dt><dd className="inline">{money(receipt.discount_total)}</dd></div>}
          <div className="font-semibold"><dt className="inline">{t('fees.receipt_view.total_paid')}: </dt><dd className="inline">{money(receipt.total)}</dd></div>
          {left && <div data-testid="receipt-balance"><dt className="inline">{t('fees.receipt_view.balance')}: </dt><dd className="inline">{money(receipt.balance)}
            {receipt.carried_to && <> ({t('fees.receipt_view.carried_to')} <Ltr>{receipt.carried_to}</Ltr>)</>}</dd></div>}
        </dl>
        {receipt.total_words && <p className="mt-2 text-xs">{t('fees.receipt_view.in_words')}: {receipt.total_words}</p>}
        <div className="mt-8 flex justify-end"><div className="min-w-[9rem] border-t border-line pt-1 text-center text-xs">{receipt.collector && <span className="block">{receipt.collector}</span>}{t('fees.receipt_view.signature')}</div></div>
      </div>
      <div className="receipt-no-print flex flex-wrap gap-2">
        <Button variant="secondary" onClick={printReceipt}><Printer aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.print')}</Button>
        {onPdf && <Button variant="secondary" onClick={onPdf} loading={pdfLoading}><FileDown aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.pdf')}</Button>}
        <Button variant="secondary" onClick={jpg} loading={busy} data-action="receipt-jpg"><ImageIcon aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.jpg')}</Button>
        <Button variant="secondary" onClick={share} loading={busy} data-action="receipt-share"><Share2 aria-hidden="true" className="h-4 w-4" />{t('fees.receipt_view.share')}</Button>
      </div>
    </div>
  )
}
