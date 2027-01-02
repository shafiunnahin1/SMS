import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import { Input } from '../../components/FormField'

const KEY = ['super', 'online-quiz-fees']
const fieldErrors = (e) => Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, m]) => [k, m[0]]))

// D247 OQZ.2 /super-admin/online-quiz-fees: the one-off fee for publishing an online exam with the camera (photo / video), taken from
// the institution's central wallet; 0 = free.
export default function OnlineQuizFees() {
  const { t } = useTranslation()
  const fees = useQuery({ queryKey: KEY, queryFn: () => api.get('/super/online-quiz-fees').then(r => r.data.data) })
  return (
    <div className="flex flex-col gap-4" data-testid="online-quiz-fees">
      <PageHeader title={t('oqz.fees_title')} />
      <p className="text-sm text-content-muted">{t('oqz.fees_hint')}</p>
      <Card>{fees.isPending ? <Loader type="skeleton" rows={2} /> : fees.isError ? <ErrorState onRetry={fees.refetch} /> : <FeeForm fees={fees.data} />}</Card>
    </div>
  )
}

function FeeForm({ fees }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [f, setF] = useState({ photo: fees.photo, video: fees.video })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const save = async (e) => {
    e.preventDefault(); setErrors({}); setBusy(true)
    try { await api.put('/super/online-quiz-fees', f); qc.invalidateQueries({ queryKey: KEY }); useUiStore.getState().addToast(t('oqz.saved'), 'success') } catch (err) { setErrors(fieldErrors(err)) } finally { setBusy(false) }
  }
  return (
    <form onSubmit={save} className="flex flex-wrap items-end gap-3">
      {['photo', 'video'].map(k => <Input key={k} name={k} ltr inputMode="decimal" className="w-40" label={t(`oqz.fee.${k}`)} value={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.value })} error={errors[k]} />)}
      <Button type="submit" loading={busy} data-action="save">{t('oqz.save')}</Button>
    </form>
  )
}
