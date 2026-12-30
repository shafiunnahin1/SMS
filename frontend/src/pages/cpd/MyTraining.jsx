import FileUpload from '../../components/FileUpload'
import { useUploadProgress } from '../../features/upload/useUploadProgress'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input } from '../../components/FormField'

const fieldErrors = (e) => Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, m]) => [k, m[0]]))

// D244 CPD.2 /teacher/training: the teacher's own trainings and total completed hours; adding an outside training (self-reported)
export default function MyTraining() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const mine = useQuery({ queryKey: ['cpd', 'mine'], queryFn: () => api.get('/teacher/trainings').then(r => r.data.data) })
  const blank = { title: '', type: '', completed_date: '', duration_hours: '' }
  const [f, setF] = useState(blank)
  const [file, setFile] = useState(null)
  const [errors, setErrors] = useState({})
  const up = useUploadProgress()
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const save = async (e) => {
    e.preventDefault(); setErrors({})
    const fd = new FormData()
    Object.entries(f).forEach(([k, v]) => { if (v !== '') fd.append(k, v) })
    if (file) fd.append('certificate', file)
    try { await up.track(file, config => api.post('/teacher/trainings', fd, config)); setF(blank); setFile(null); qc.invalidateQueries({ queryKey: ['cpd'] }); useUiStore.getState().addToast(t('cpd.self_added')) } catch (err) { setErrors(fieldErrors(err)) }
  }
  return (
    <div className="flex flex-col gap-4" data-testid="my-training">
      <PageHeader title={t('cpd.my_title')} />
      <div className="grid gap-4 lg:grid-cols-2">
        <Card className="flex flex-col gap-2">
          {mine.isPending ? <Loader type="skeleton" rows={3} /> : mine.isError ? <ErrorState onRetry={mine.refetch} /> : <>
            <p className="font-semibold" data-testid="my-hours">{t('cpd.my_total', { hours: mine.data.total_hours, n: mine.data.completed_count })}</p>
            {!mine.data.trainings.length ? <EmptyState title={t('cpd.none')} /> : (
              <ul className="flex flex-col divide-y divide-line text-sm">{mine.data.trainings.map(r => (
                <li key={r.id} className="py-2 flex flex-wrap items-center gap-2" data-testid="my-row">
                  <span dir="auto">{r.title}</span>
                  <span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs">{t(`cpd.status.${r.status}`)}</span>
                  {r.self_reported && <span className="text-xs text-content-muted">{t('cpd.self_reported')}</span>}
                  {r.completed_date && <Ltr className="text-xs text-content-muted">{r.completed_date}</Ltr>}
                  {r.duration_hours != null && <span className="text-xs text-content-muted">{t('cpd.hours_n', { n: r.duration_hours })}</span>}
                  {r.certificate_url && <a className="text-xs text-primary-fg underline" href={r.certificate_url} target="_blank" rel="noreferrer">{t('cpd.certificate')}</a>}
                </li>
              ))}</ul>
            )}
          </>}
        </Card>
        <Card>
          <form className="flex flex-col gap-2" onSubmit={save} data-testid="self-form">
            <h2 className="font-semibold">{t('cpd.add_own')}</h2>
            <Input name="title" label={t('cpd.f.title')} value={f.title} onChange={set('title')} error={errors.title} required />
            <Input name="type" label={t('cpd.f.type')} value={f.type} onChange={set('type')} error={errors.type} />
            <div className="grid grid-cols-2 gap-2">
              <Input name="completed_date" type="date" ltr label={t('cpd.f.completed_date')} value={f.completed_date} onChange={set('completed_date')} error={errors.completed_date} required />
              <Input name="duration_hours" type="number" ltr label={t('cpd.f.duration_hours')} value={f.duration_hours} onChange={set('duration_hours')} error={errors.duration_hours} required />
            </div>
            <FileUpload name="certificate" accept=".pdf,.jpg,.jpeg,.png,.webp" maxSize={5} label={t('cpd.certificate')} value={file} onChange={setFile} sent={up.sent} done={up.done} error={errors.certificate} />
            <div><Button type="submit" data-action="save-own">{t('common.save')}</Button></div>
          </form>
        </Card>
      </div>
    </div>
  )
}
