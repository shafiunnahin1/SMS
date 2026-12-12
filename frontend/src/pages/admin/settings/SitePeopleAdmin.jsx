import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import BlankAvatar from '../../../components/BlankAvatar'
import Ltr from '../../../components/bidi/Ltr'
import StatusBadge from '../../../components/StatusBadge'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Input, Select, Textarea } from '../../../components/FormField'
import { useUiStore } from '../../../store/uiStore'

// D286 WEB.3: the admin's people pages under /admin/settings/website - teachers on the site (only with the teacher's consent), founders /
// committee / former staff (consent confirmed), successful students (only with the guardian's written photo and publishing consent;
// removable any time) and parent comments (approve before they show). Photos are re-encoded by the server.
const toast = (m, type = 'success') => useUiStore.getState().addToast(m, type)
const errorOf = (e) => e?.response?.data?.message || null

function List({ q, empty, children }) {
  if (q.isPending) return <Loader type="skeleton" rows={3} />
  if (q.isError) return <ErrorState onRetry={() => q.refetch()} />
  if (!q.data.length) return <EmptyState title={empty} />
  return <ul className="flex flex-col divide-y divide-line">{q.data.map(children)}</ul>
}

const Thumb = ({ url, gender, name }) => (url ? <img src={url} alt={name} className="h-12 w-12 rounded-full object-cover" /> : <BlankAvatar gender={gender} className="h-12 w-12" label={name} />)

function useRemove(url, key) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  return (row) => useUiStore.getState().openConfirm({ title: t('site_admin.remove'), description: t('site_admin.remove_confirm', { name: row.name ?? '' }), type: 'danger',
    onConfirm: async () => { await api.delete(`${url}/${row.id}`); qc.invalidateQueries({ queryKey: key }); toast(t('site_admin.removed')) } })
}

function PeoplePanel() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const key = ['admin', 'site', 'people']
  const q = useQuery({ queryKey: key, queryFn: () => api.get('/admin/site/people').then(r => r.data.data) })
  const empty = { kind: 'founder', name: '', position: '', year_from: '', year_to: '', bio: '', consent: false }
  const [f, setF] = useState(empty)
  const [photo, setPhoto] = useState(null)
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState(null)
  const set = (k) => (e) => setF({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })
  const remove = useRemove('/admin/site/people', key)
  const save = async (e) => {
    e.preventDefault(); setErr(null)
    if (!f.consent) { setErr(t('site_admin.consent_needed')); return }
    const body = new FormData()
    for (const k of ['kind', 'name', 'position', 'year_from', 'year_to', 'bio']) if (f[k] !== '') body.append(k, f[k])
    body.append('consent_confirmed', '1')
    if (photo) body.append('photo', photo)
    setBusy(true)
    try { await api.post('/admin/site/people', body); setF(empty); setPhoto(null); qc.invalidateQueries({ queryKey: key }); toast(t('site_admin.saved')) }
    catch (x) { setErr(errorOf(x) ?? t('site_admin.save_error')) } finally { setBusy(false) }
  }
  const toggle = async (p) => {
    const body = new FormData(); body.append('is_public', p.is_public ? '0' : '1')
    await api.post(`/admin/site/people/${p.id}`, body); qc.invalidateQueries({ queryKey: key })
  }
  return (
    <div className="flex flex-col gap-4" data-testid="site-people-admin">
      <Card>
        <form onSubmit={save} className="flex flex-col gap-3" noValidate>
          <h2 className="font-semibold">{t('site_admin.add_person')}</h2>
          <div className="grid gap-3 sm:grid-cols-2">
            <Select label={t('site_admin.kind')} value={f.kind} onChange={set('kind')} options={['founder', 'committee', 'former_staff'].map(k => ({ value: k, label: t(`site_people.kind.${k}`) }))} />
            <Input label={t('site_admin.name')} value={f.name} onChange={set('name')} required maxLength={100} />
            <Input label={t('site_admin.position')} value={f.position} onChange={set('position')} maxLength={100} />
            <div className="grid grid-cols-2 gap-3">
              <Input label={t('site_admin.year_from')} type="number" ltr value={f.year_from} onChange={set('year_from')} />
              <Input label={t('site_admin.year_to')} type="number" ltr value={f.year_to} onChange={set('year_to')} />
            </div>
          </div>
          <Textarea label={t('site_admin.bio')} value={f.bio} onChange={set('bio')} rows={3} maxLength={500} />
          <label className="flex flex-col gap-1 text-sm">{t('site_admin.photo')}<input type="file" accept="image/png,image/jpeg,image/webp" onChange={e => setPhoto(e.target.files?.[0] ?? null)} /></label>
          <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={f.consent} onChange={set('consent')} className="mt-1" />{t('site_admin.person_consent')}</label>
          {err && <p className="text-sm text-red-600" role="alert">{err}</p>}
          <div><Button type="submit" loading={busy} disabled={!f.name}>{t('site_admin.add')}</Button></div>
        </form>
      </Card>
      <Card>
        <List q={q} empty={t('site_admin.none')}>{(p) => (
          <li key={p.id} className="flex flex-wrap items-center gap-3 py-2">
            <Thumb url={p.photo_url} name={p.name} />
            <div className="min-w-0 flex-1">
              <p className="font-medium" dir="auto">{p.name}</p>
              <p className="text-sm text-content-muted" dir="auto">{t(`site_people.kind.${p.kind}`)}{p.position ? ` · ${p.position}` : ''}{p.year_from ? ' · ' : ''}{p.year_from && <Ltr>{[p.year_from, p.year_to].filter(Boolean).join(' - ')}</Ltr>}</p>
            </div>
            <StatusBadge status={p.is_public ? 'active' : 'inactive'} />
            <Button variant="secondary" onClick={() => toggle(p)}>{t(p.is_public ? 'site_admin.hide' : 'site_admin.show')}</Button>
            <Button variant="danger" onClick={() => remove(p)}>{t('site_admin.remove')}</Button>
          </li>
        )}</List>
      </Card>
    </div>
  )
}

function AchieversPanel() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const key = ['admin', 'site', 'achievers']
  const q = useQuery({ queryKey: key, queryFn: () => api.get('/admin/site/achievers').then(r => r.data.data) })
  const empty = { name: '', achievement: '', year: String(new Date().getFullYear()), consent_guardian: '', consent: false }
  const [f, setF] = useState(empty)
  const [photo, setPhoto] = useState(null)
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState(null)
  const set = (k) => (e) => setF({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })
  const remove = useRemove('/admin/site/achievers', key)
  const save = async (e) => {
    e.preventDefault(); setErr(null)
    if (!f.consent || !f.consent_guardian.trim()) { setErr(t('site_admin.guardian_consent_needed')); return }
    const body = new FormData()
    for (const k of ['name', 'achievement', 'year', 'consent_guardian']) body.append(k, f[k])
    body.append('consent_confirmed', '1')
    if (photo) body.append('photo', photo)
    setBusy(true)
    try { await api.post('/admin/site/achievers', body); setF(empty); setPhoto(null); qc.invalidateQueries({ queryKey: key }); toast(t('site_admin.saved')) }
    catch (x) { setErr(errorOf(x) ?? t('site_admin.save_error')) } finally { setBusy(false) }
  }
  return (
    <div className="flex flex-col gap-4" data-testid="site-achievers-admin">
      <Card>
        <form onSubmit={save} className="flex flex-col gap-3" noValidate>
          <h2 className="font-semibold">{t('site_admin.add_achiever')}</h2>
          <p className="text-sm text-content-muted">{t('site_admin.achiever_hint')}</p>
          <div className="grid gap-3 sm:grid-cols-3">
            <Input label={t('site_admin.name')} value={f.name} onChange={set('name')} maxLength={100} />
            <Input label={t('site_admin.achievement')} value={f.achievement} onChange={set('achievement')} maxLength={200} />
            <Input label={t('site_admin.year')} type="number" ltr value={f.year} onChange={set('year')} />
          </div>
          <label className="flex flex-col gap-1 text-sm">{t('site_admin.photo')}<input type="file" accept="image/png,image/jpeg,image/webp" onChange={e => setPhoto(e.target.files?.[0] ?? null)} /></label>
          <Input label={t('site_admin.consent_guardian')} value={f.consent_guardian} onChange={set('consent_guardian')} maxLength={100} />
          <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={f.consent} onChange={set('consent')} className="mt-1" />{t('site_admin.guardian_consent')}</label>
          {err && <p className="text-sm text-red-600" role="alert">{err}</p>}
          <div><Button type="submit" loading={busy} disabled={!f.name || !f.achievement}>{t('site_admin.add')}</Button></div>
        </form>
      </Card>
      <Card>
        <List q={q} empty={t('site_admin.none')}>{(a) => (
          <li key={a.id} className="flex flex-wrap items-center gap-3 py-2">
            <Thumb url={a.photo_url} name={a.name} />
            <div className="min-w-0 flex-1">
              <p className="font-medium" dir="auto">{a.name}</p>
              <p className="text-sm text-content-muted" dir="auto">{a.achievement} · <Ltr>{a.year}</Ltr></p>
            </div>
            <Button variant="danger" onClick={() => remove(a)}>{t('site_admin.remove')}</Button>
          </li>
        )}</List>
      </Card>
    </div>
  )
}

function TestimonialsPanel() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const key = ['admin', 'site', 'testimonials']
  const q = useQuery({ queryKey: key, queryFn: () => api.get('/admin/site/testimonials').then(r => r.data.data) })
  const remove = useRemove('/admin/site/testimonials', key)
  const review = async (row, status) => { await api.patch(`/admin/site/testimonials/${row.id}`, { status }); qc.invalidateQueries({ queryKey: key }); toast(t('site_admin.saved')) }
  return (
    <Card data-testid="site-testimonials-admin">
      <p className="mb-2 text-sm text-content-muted">{t('site_admin.testimonial_hint')}</p>
      <List q={q} empty={t('site_admin.none')}>{(c) => (
        <li key={c.id} className="flex flex-col gap-2 py-3">
          <p dir="auto">“{c.comment}”</p>
          <p className="text-sm text-content-muted" dir="auto">{c.parent_name} · {c.class_label ? t('site_people.guardian_of', { label: c.class_label }) : t('site_people.guardian')}</p>
          <div className="flex flex-wrap items-center gap-2">
            <StatusBadge status={c.status === 'approved' ? 'active' : c.status === 'rejected' ? 'inactive' : 'pending'} />
            {c.status !== 'approved' && <Button onClick={() => review(c, 'approved')}>{t('site_admin.approve')}</Button>}
            {c.status !== 'rejected' && <Button variant="secondary" onClick={() => review(c, 'rejected')}>{t('site_admin.reject')}</Button>}
            <Button variant="danger" onClick={() => remove({ ...c, name: c.parent_name })}>{t('site_admin.remove')}</Button>
          </div>
        </li>
      )}</List>
    </Card>
  )
}

function TeacherRow({ teacher }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [f, setF] = useState({ show_public: Boolean(teacher.show_public), gender: teacher.gender ?? '', public_bio: teacher.public_bio ?? '' })
  const [busy, setBusy] = useState(false)
  const save = async () => {
    setBusy(true)
    try { await api.put(`/teachers/${teacher.id}`, { show_public: f.show_public, gender: f.gender || null, public_bio: f.public_bio || null }); qc.invalidateQueries({ queryKey: ['admin', 'site', 'teachers'] }); toast(t('site_admin.saved')) }
    catch (x) { toast(errorOf(x) ?? t('site_admin.save_error'), 'error') } finally { setBusy(false) }
  }
  return (
    <li className="flex flex-col gap-2 py-3" data-teacher={teacher.id}>
      <p className="font-medium" dir="auto">{teacher.name}{teacher.designation ? ` · ${teacher.designation}` : ''}</p>
      <div className="grid gap-3 sm:grid-cols-3">
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.show_public} onChange={e => setF({ ...f, show_public: e.target.checked })} />{t('site_admin.list_teacher')}</label>
        <Select label={t('site_admin.gender')} value={f.gender} onChange={e => setF({ ...f, gender: e.target.value })} placeholder={t('site_admin.gender_unknown')}
          options={['male', 'female', 'other'].map(g => ({ value: g, label: t(`site_admin.gender_${g}`) }))} />
        <Textarea label={t('site_admin.public_bio')} rows={2} maxLength={500} value={f.public_bio} onChange={e => setF({ ...f, public_bio: e.target.value })} />
      </div>
      <div><Button loading={busy} onClick={save}>{t('common.save')}</Button></div>
    </li>
  )
}

function TeachersPanel() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['admin', 'site', 'teachers'], queryFn: () => api.get('/teachers', { params: { status: 'active' } }).then(r => r.data.data) })
  return (
    <Card data-testid="site-teachers-admin">
      <p className="mb-2 text-sm text-content-muted">{t('site_admin.teacher_hint')}</p>
      <List q={q} empty={t('site_admin.none')}>{(teacher) => <TeacherRow key={teacher.id} teacher={teacher} />}</List>
    </Card>
  )
}

export const SITE_TABS = ['teachers', 'people', 'achievers', 'testimonials']

export default function SitePeopleAdmin({ tab }) {
  if (tab === 'teachers') return <TeachersPanel />
  if (tab === 'people') return <PeoplePanel />
  if (tab === 'achievers') return <AchieversPanel />
  return <TestimonialsPanel />
}
