import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, keepPreviousData } from '@tanstack/react-query'
import { Eye } from 'lucide-react'
import api from '../../../api/axios'
import { useLocale } from '../../../ui/I18nProvider'
import { fmtDate, fmtMoney } from '../../../i18n/format'
import { useReceiptPdf } from '../../../features/fees/useReceiptPdf'
import ReceiptView from '../../../features/fees/ReceiptView'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import DataTable from '../../../components/DataTable'
import Loader from '../../../components/Loader'
import { ErrorState } from '../../../components/StateViews'
import { Input } from '../../../components/FormField'
import Ltr from '../../../components/bidi/Ltr'

// D325 RCT.2 /admin/fees/receipts: every receipt - search by receipt no or student (name / ID) and by date; open one to print,
// download the PDF or JPG, or share it (the same ReceiptView as after a collection).
export default function FeeReceipts() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const pdf = useReceiptPdf()
  const [f, setF] = useState({ q: '', from: '', to: '' })
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState(null)
  const params = Object.fromEntries(Object.entries({ ...f, q: f.q.trim(), page }).filter(([, v]) => v !== ''))
  const list = useQuery({ queryKey: ['fees', 'payments', params], placeholderData: keepPreviousData,
    queryFn: () => api.get('/fees/payments', { params }).then(r => r.data) })
  const one = useQuery({ queryKey: ['fees', 'receipt', open?.id], enabled: Boolean(open),
    queryFn: () => api.get(`/fees/receipt/${open.id}`, { params: { format: 'json' } }).then(r => r.data.data) })
  const set = (k) => (e) => { setF(v => ({ ...v, [k]: e.target.value })); setPage(1) }
  const columns = [
    { key: 'receipt_no', label: t('fees.receipt'), render: r => <Ltr>{r.receipt_no}</Ltr> },
    { key: 'student', label: t('students.name'), render: r => <span dir="auto">{r.student.name} (<Ltr>{r.student.student_id}</Ltr>)</span> },
    { key: 'total', label: t('fees.amount'), numeric: true, render: r => <Ltr>{fmtMoney(r.total, locale)}</Ltr> },
    { key: 'paid_at', label: t('fees.paid_at'), render: r => r.paid_at && fmtDate(r.paid_at, locale) },
    { key: 'open', label: t('fees.receipts_page.open'), action: true, render: r => (
      <Button variant="ghost" onClick={() => setOpen(r)} aria-label={`${t('fees.receipts_page.open')} ${r.receipt_no}`} data-open={r.receipt_no}><Eye aria-hidden="true" className="h-4 w-4" /></Button>
    ) },
  ]
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('fees.receipts_page.title')} />
      <Card className="grid gap-3 sm:grid-cols-3">
        <Input label={t('fees.receipts_page.search')} value={f.q} onChange={set('q')} maxLength={60} />
        <Input label={t('fees.from')} type="date" ltr value={f.from} onChange={set('from')} />
        <Input label={t('fees.to')} type="date" ltr value={f.to} onChange={set('to')} />
      </Card>
      <Card data-testid="receipt-list">
        <DataTable columns={columns} data={list.data?.data ?? []} rowKey="receipt_no" loading={list.isPending} error={list.isError} onRetry={list.refetch}
          empty={<p className="p-4 text-sm text-content-muted">{t('fees.receipts_page.empty')}</p>}
          pagination={list.data && { page: list.data.meta.current_page, last: list.data.meta.last_page, onChange: setPage }} />
      </Card>
      {open && (
        <Card data-testid="receipt-open">
          {one.isPending ? <Loader /> : one.isError ? <ErrorState onRetry={one.refetch} />
            : <ReceiptView receipt={one.data} onPdf={(copies) => pdf.open(open.id, false, copies, open.receipt_no)} pdfLoading={pdf.loading} />}
        </Card>
      )}
    </div>
  )
}
