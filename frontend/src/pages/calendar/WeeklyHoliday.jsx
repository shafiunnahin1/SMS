import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import WeekdayBoxes from './WeekdayBoxes'

// D386 (1) HRS.1: the weekly holiday of the whole institution, students too
export default function WeeklyHoliday() {
  const q = useQuery({ queryKey: ['weekly-holiday'], queryFn: () => api.get('/holidays/weekly').then(r => r.data.data) })
  return (
    <Card className="lg:col-span-2">
      {q.isLoading ? <Loader /> : q.isError ? <ErrorState onRetry={q.refetch} /> : <Days saved={q.data?.days ?? []} />}
    </Card>
  )
}

function Days({ saved }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [days, setDays] = useState(saved)
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const save = async (e) => {
    e.preventDefault(); setError(null); setBusy(true)
    try {
      const r = await api.put('/holidays/weekly', { days })
      qc.setQueryData(['weekly-holiday'], r.data.data)
      for (const k of ['calendar', 'presence', 'attendance']) qc.invalidateQueries({ queryKey: [k] })
      useUiStore.getState().addToast(t('cal.saved'))
    } catch (err) { setError(Object.values(err.response?.data?.errors ?? {}).flat()[0] ?? null) } finally { setBusy(false) }
  }
  return (
    <form className="flex flex-col gap-3" onSubmit={save} data-testid="weekly-form">
      <WeekdayBoxes legend={t('cal.weekly_title')} hint={t('cal.weekly_hint')} days={days} onChange={setDays} locale={locale} error={error} />
      {!saved.length && <p className="border-s-4 border-primary ps-3 text-sm">{t('cal.weekly_unset')}</p>}
      <div><Button type="submit" loading={busy}>{t('cal.save')}</Button></div>
    </form>
  )
}
