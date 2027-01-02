import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { ErrorState } from '../../components/StateViews'
import Modal from '../../ui/variants/Modal'
import { useIsAdmin } from './AutoReminders'
import DueNames from './DueNames'

const KEY = ['fees', 'past-years']

// D399 YR.3: the unpaid dues of an academic year that has ended, one switch for each year, off at first. Nothing is shown where no year has ended.
export default function PastYearDues() {
  const { t } = useTranslation()
  const admin = useIsAdmin()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: KEY, queryFn: () => api.get('/fees/past-years').then(r => r.data.data) })
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [seeing, setSeeing] = useState(null)
  const save = async (body) => {
    setBusy(true); setError(null)
    try {
      qc.setQueryData(KEY, (await api.put(`/fees/past-years/${seeing.id}`, body)).data.data)
      useUiStore.getState().addToast(t('common.saved'))
      setSeeing(null)
    } catch (e) { setError(e.response?.data?.message ?? t('common.error')) } finally { setBusy(false) }
  }
  if (q.isError) return <Card className="mt-4"><ErrorState onRetry={q.refetch} /></Card>
  const years = q.data?.years
  if (!years?.length) return null
  return (
    <Card className="mt-4">
      <section className="flex flex-col gap-3" data-testid="past-year-dues">
        <h2 className="font-semibold">{t('past_year_dues.title')}</h2>
        <p className="text-sm text-content-muted">{t('past_year_dues.intro')}</p>
        <ul className="flex flex-col divide-y divide-line">
          {years.map(y => (
            <li key={y.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
              <span><span dir="auto">{t('past_year_dues.year', { year: y.name })}</span>
                <span className="block text-xs text-content-muted">{t(y.on ? 'past_year_dues.on' : 'past_year_dues.off')}</span></span>
              {admin && <Button variant="secondary" onClick={() => { setError(null); setSeeing(y) }} data-action={`past-year-${y.id}`}>{t('examinee_fees.see')}</Button>}
            </li>
          ))}
        </ul>
        <p className="text-xs text-content-muted">{t('past_year_dues.hint')}</p>
      </section>
      <Modal open={seeing !== null} onClose={() => setSeeing(null)} title={seeing ? `${t('past_year_dues.title')}: ${seeing.name}` : ''}>
        {seeing && <DueNames url={`/fees/past-years/${seeing.id}`} save={save} busy={busy} error={error} none={t('past_year_dues.none')} note={t('past_year_dues.paper')} />}
      </Modal>
    </Card>
  )
}
