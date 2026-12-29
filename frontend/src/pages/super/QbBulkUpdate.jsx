import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { fmtDate, fmtNumber } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { saveBlob } from '../../features/qb/saveBlob'

// D391 /super-admin/qb/updates: questions already in the bank, updated from a file
export default function QbBulkUpdate() {
  const { t } = useTranslation()
  return (
    <div className="flex flex-col gap-4" data-testid="qb-updates">
      <PageHeader title={t('qbup.title')} />
      <Downloads />
    </div>
  )
}

/** QBUP.1: the questions of one import with their ids, the only thing an update file is matched by */
function Downloads() {
  const { t, i18n } = useTranslation()
  const [busy, setBusy] = useState(null)
  const list = useQuery({ queryKey: ['writer', 'imports'], queryFn: () => api.get('/writer/imports').then(r => r.data.data) })
  const n = (v) => fmtNumber(v, i18n.language)
  const get = async (b) => {
    setBusy(b.id)
    try {
      saveBlob((await api.get(`/super/qb/updates/imports/${b.id}/questions.json`, { responseType: 'blob', timeout: 120000 })).data, `questions-${b.id}.json`)
    } catch { useUiStore.getState().addToast(t('qbup.download_failed'), 'error') } finally { setBusy(null) }
  }
  const sent = (list.data ?? []).filter(b => b.counts.imported > 0)
  return (
    <Card>
      <h2 className="font-semibold">{t('qbup.download_title')}</h2>
      <p className="mb-3 text-sm text-content-muted">{t('qbup.download_hint')}</p>
      {list.isPending ? <Loader type="list" /> : list.isError ? <ErrorState onRetry={list.refetch} /> : sent.length === 0 ? <EmptyState title={t('qbup.no_imports')} /> : (
        <ul className="flex flex-col gap-2">
          {sent.map(b => (
            <li key={b.id} data-batch={b.id} className="flex flex-wrap items-center justify-between gap-2 rounded-token [border:1px_solid_var(--line)] p-3">
              <span className="min-w-0 break-words text-sm" dir="auto">
                <strong className="font-medium">{b.files.map(f => f.name).join(', ')}</strong>
                <span className="block text-xs text-content-muted">{b.created_at && fmtDate(b.created_at, i18n.language)} · {t('qbup.questions', { n: n(b.counts.imported) })}</span>
              </span>
              <Button variant="secondary" loading={busy === b.id} disabled={busy !== null} onClick={() => get(b)}>{t('qbup.download')}</Button>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}
