import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { Input } from '../../components/FormField'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'

// D251 LND.2: the Super Admin sets the SN-LMS landing page's promotional YouTube video (empty = no video)
export default function LandingVideoCard() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['super', 'landing'], queryFn: () => api.get('/super/landing').then(r => r.data.data) })
  const [url, setUrl] = useState('')
  const [error, setError] = useState(null)
  const [saving, setSaving] = useState(false)
  useEffect(() => { if (q.data) setUrl(q.data.video_url ?? '') }, [q.data])
  const save = async (value) => {
    setSaving(true); setError(null)
    try {
      const r = await api.put('/super/landing', { video_url: value || null })
      qc.setQueryData(['super', 'landing'], r.data.data)
      useUiStore.getState().addToast(t('common.saved'))
    } catch (e) { setError(e.response?.data?.errors?.video_url?.[0] ?? t('common.error')) } finally { setSaving(false) }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="landing-video-card">
      <h2 className="font-semibold">{t('lnd.video_title')}</h2>
      <p className="text-sm text-content-muted">{t('lnd.video_hint')}</p>
      {q.isPending ? <Loader /> : q.isError ? <ErrorState onRetry={q.refetch} /> : (
        <>
          <Input label={t('lnd.video_url')} ltr name="video_url" placeholder="https://www.youtube.com/watch?v=…" value={url}
            onChange={e => setUrl(e.target.value)} error={error} />
          {q.data.video_id && (
            <div className="w-full max-w-md aspect-video rounded-token overflow-hidden">
              <iframe className="w-full h-full" src={`https://www.youtube-nocookie.com/embed/${q.data.video_id}`} title={t('lnd.video')} loading="lazy" />
            </div>
          )}
          <div className="flex flex-wrap justify-end gap-2">
            {q.data.video_url && <Button variant="secondary" onClick={() => { setUrl(''); save('') }} disabled={saving}>{t('lnd.video_remove')}</Button>}
            <Button onClick={() => save(url.trim())} loading={saving}>{t('common.save')}</Button>
          </div>
        </>
      )}
    </Card>
  )
}
