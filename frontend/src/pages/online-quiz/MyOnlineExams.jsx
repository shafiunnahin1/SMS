import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Select } from '../../components/FormField'

const when = (iso) => iso ? iso.slice(0, 16).replace('T', ' ') : ''

// D247 OQZ.3 /student/quiz and /parent/quiz: the published online exams of the student's program / batch with the state, the own
// attempt and the score once it may be shown; the student opens one to sit it or see the result; a parent sees each child's list
// and is told when an exam uses the camera.
export default function MyOnlineExams() {
  const { t } = useTranslation()
  const parent = useAuthStore((s) => s.user?.role) === 'parent'
  const children = useQuery({ queryKey: ['parent', 'children'], enabled: parent, queryFn: () => api.get('/parent/children').then(r => r.data.data) })
  const [chosen, setChosen] = useState(null)
  const child = chosen ?? children.data?.[0]?.id
  const q = useQuery({ queryKey: ['oqz', parent ? `child-${child}` : 'mine'], enabled: !parent || !!child,
    queryFn: () => api.get(parent ? `/parent/children/${child}/online-exams` : '/student/online-exams').then(r => r.data.data) })
  if (parent && children.isPending) return <Loader type="page" />
  if (parent && children.isError) return <ErrorState onRetry={children.refetch} />
  return (
    <div className="flex flex-col gap-4" data-testid="my-online-exams">
      <PageHeader title={t('oqz.title')} />
      {parent && (children.data ?? []).length > 1 && <Select name="child" label={t('hw.child')} value={String(child)} onChange={(e) => setChosen(Number(e.target.value))} className="sm:w-64"
        options={children.data.map(c => ({ value: String(c.id), label: c.name }))} />}
      <Card>
        {q.isPending ? <Loader type="skeleton" rows={3} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !q.data.length ? <EmptyState title={t('oqz.none')} /> : (
          <ul className="flex flex-col divide-y divide-line">{q.data.map(x => (
            <li key={x.id} className="py-2 flex flex-col gap-1" data-testid="my-exam">
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-medium" dir="auto">{x.title}</span>
                <span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs">{t(`oqz.state.${x.state}`)}</span>
                {x.attempt && <span className="text-xs text-content-muted">{t(`oqz.attempt.${x.attempt}`)}</span>}
              </div>
              <p className="text-sm text-content-muted">{x.subject && <span dir="auto">{x.subject} · </span>}<Ltr>{when(x.start_time)} – {when(x.end_time)}</Ltr> · {t('oqz.take.minutes', { n: x.duration_minutes })}</p>
              {(x.camera || x.require_fullscreen) && <p className="text-xs text-content-muted">{[x.camera && t('oqz.take.uses_camera'), x.require_fullscreen && t('oqz.take.uses_fullscreen')].filter(Boolean).join(' · ')}</p>}
              {x.score != null && <p className="text-sm" data-testid="my-score">{t('oqz.score')}: <Ltr>{x.score} / {x.total_marks}</Ltr></p>}
              {!parent && <Link to={`/student/quiz/${x.id}`} className="text-sm text-primary-fg underline" data-action="open">
                {x.attempt && x.attempt !== 'in_progress' ? t('oqz.take.see_result') : x.state === 'live' ? (x.attempt ? t('oqz.take.continue') : t('oqz.take.start')) : t('oqz.take.details')}</Link>}
            </li>
          ))}</ul>
        )}
      </Card>
    </div>
  )
}
