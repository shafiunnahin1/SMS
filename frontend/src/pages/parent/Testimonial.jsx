import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import StatusBadge from '../../components/StatusBadge'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Select, Textarea } from '../../components/FormField'
import { useUiStore } from '../../store/uiStore'

// D286 (4) WEB.3: a parent writes a comment for the institution's website; it shows only after the admin approves, as
// "Guardian, <class>" - the child's name is never shown
export default function ParentTestimonial() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const children = useQuery({ queryKey: ['parent', 'children'], queryFn: () => api.get('/parent/children').then(r => r.data.data) })
  const mine = useQuery({ queryKey: ['parent', 'testimonials'], queryFn: () => api.get('/parent/testimonials').then(r => r.data.data) })
  const [child, setChild] = useState('')
  const [comment, setComment] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState(null)
  const kids = children.data ?? []
  const picked = child || (kids.length === 1 ? String(kids[0].id) : '')
  const send = async (e) => {
    e.preventDefault(); setErr(null)
    if (!picked || comment.trim().length < 10) { setErr(t('testimonial.too_short')); return }
    setBusy(true)
    try {
      await api.post('/parent/testimonials', { student_id: Number(picked), comment: comment.trim() })
      setComment(''); qc.invalidateQueries({ queryKey: ['parent', 'testimonials'] }); useUiStore.getState().addToast(t('testimonial.sent'))
    } catch (x) { setErr(x?.response?.data?.message ?? t('testimonial.error')) } finally { setBusy(false) }
  }
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('testimonial.title')} subtitle={t('testimonial.subtitle')} />
      <Card>
        <form onSubmit={send} className="flex flex-col gap-3" noValidate data-testid="testimonial-form">
          {kids.length > 1 && <Select label={t('testimonial.child')} value={child} onChange={e => setChild(e.target.value)} placeholder={t('testimonial.pick_child')}
            options={kids.map(k => ({ value: String(k.id), label: k.name }))} />}
          <Textarea label={t('testimonial.comment')} rows={4} maxLength={500} value={comment} onChange={e => setComment(e.target.value)} hint={t('testimonial.hint')} />
          {err && <p className="text-sm text-red-600" role="alert">{err}</p>}
          <div><Button type="submit" loading={busy}>{t('testimonial.send')}</Button></div>
        </form>
      </Card>
      <Card>
        <h2 className="mb-2 font-semibold">{t('testimonial.mine')}</h2>
        {mine.isPending ? <Loader type="skeleton" rows={2} /> : mine.isError ? <ErrorState onRetry={() => mine.refetch()} /> : !mine.data.length ? <EmptyState title={t('testimonial.none')} /> : (
          <ul className="flex flex-col divide-y divide-line">{mine.data.map(m => (
            <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
              <span className="min-w-0 flex-1" dir="auto">{m.comment}</span>
              <StatusBadge status={m.status === 'approved' ? 'active' : m.status === 'rejected' ? 'inactive' : 'pending'} />
            </li>
          ))}</ul>
        )}
      </Card>
    </div>
  )
}
