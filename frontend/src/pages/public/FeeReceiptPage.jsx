import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useParams } from 'react-router-dom'
import api from '../../api/axios'
import Loader from '../../components/Loader'
import { EmptyState } from '../../components/StateViews'
import ReceiptView from '../../features/fees/ReceiptView'

// D324 FEE.4 /r/:code - the receipt's QR page: the same receipt, view only, without login; search engines are told not to index it
// (also the API's X-Robots-Tag). A wrong code or a switched-off page shows "not found" and nothing else.
export default function FeeReceiptPage() {
  const { t } = useTranslation()
  const { code } = useParams()
  useEffect(() => {
    const meta = Object.assign(document.createElement('meta'), { name: 'robots', content: 'noindex, nofollow' })
    document.head.appendChild(meta)
    return () => meta.remove()
  }, [])
  const q = useQuery({ queryKey: ['public', 'fee-receipt', code], queryFn: () => api.get(`/public/fee-receipts/${encodeURIComponent(code)}`).then(r => r.data.data), retry: false })
  return (
    <main className="mx-auto flex min-h-screen max-w-2xl flex-col gap-4 p-4">
      {q.isPending ? <Loader type="cards" count={1} />
        : q.isError ? <EmptyState title={t('fees.receipt_view.not_found')} />
        : <ReceiptView receipt={q.data} />}
    </main>
  )
}
