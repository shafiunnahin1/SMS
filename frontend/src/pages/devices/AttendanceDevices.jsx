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
import { Input, Select } from '../../components/FormField'
import Tabs from '../../ui/variants/Tabs'

const fieldErrors = (e) => Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, m]) => [k, m[0]]))
const KINDS = ['generic', 'rfid', 'fingerprint', 'face', 'qr']
const CRED_KINDS = ['rfid', 'device_user', 'qr']
const PEOPLE = ['student', 'teacher', 'staff']
const STATUSES = ['unmatched', 'matched', 'processed', 'duplicate', 'pending']
const stamp = (iso) => (iso ? iso.slice(0, 16).replace('T', ' ') : '')

// D249 ADV.3 /admin/devices: devices (the secret shown once), cards and device user-IDs, and the punch list (unknown cards, review,
// silent devices). /teacher/device-cards and /staff/device-cards: the cards tab only (own batches' students / students).
// The fingerprint stays on the device (D35): the platform keeps only the ID the device sends.
export default function AttendanceDevices({ mode = 'admin' }) {
  const { t } = useTranslation()
  const isAdmin = mode === 'admin'
  const tabs = isAdmin ? ['devices', 'cards', 'punches'] : ['cards']
  const [tab, setTab] = useState(tabs[0])
  return (
    <div className="flex flex-col gap-4" data-testid="devices-page">
      <PageHeader title={t(isAdmin ? 'adv.title' : 'adv.cards_title')}
        tabs={tabs.length > 1 && <Tabs items={tabs.map(k => ({ key: k, label: t(`adv.tabs.${k}`) }))} value={tab} onChange={setTab} label={t('adv.title')} />} />
      <p className="text-sm text-content-muted">{t('adv.privacy_hint')}</p>
      {tab === 'devices' && <Devices />}
      {tab === 'cards' && <Cards isAdmin={isAdmin} />}
      {tab === 'punches' && <Punches />}
    </div>
  )
}

function Devices() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const list = useQuery({ queryKey: ['att-devices'], queryFn: () => api.get('/attendance-devices').then(r => r.data.data) })
  const blank = { name: '', kind: 'generic', location: '', utc_offset_minutes: '360' }
  const [f, setF] = useState(blank)
  const [errors, setErrors] = useState({})
  const [shown, setShown] = useState(null)   // {name, key_id, secret, endpoint, signing} - once
  const refresh = () => qc.invalidateQueries({ queryKey: ['att-devices'] })
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const save = async (e) => {
    e.preventDefault(); setErrors({})
    try {
      const r = await api.post('/attendance-devices', { ...f, location: f.location || null, utc_offset_minutes: Number(f.utc_offset_minutes) })
      setShown(r.data.data); setF(blank); refresh()
    } catch (err) { setErrors(fieldErrors(err)) }
  }
  const rotate = (d) => useUiStore.getState().openConfirm({ title: t('adv.rotate'), description: t('adv.rotate_hint', { name: d.name }), confirmLabel: t('adv.rotate'),
    onConfirm: async () => { try { const r = await api.post(`/attendance-devices/${d.id}/rotate-secret`); setShown(r.data.data); refresh() } catch { /* shown by the interceptor */ } } })
  const disable = (d) => useUiStore.getState().openConfirm({ title: t('adv.disable'), description: t('adv.disable_hint', { name: d.name }), confirmLabel: t('adv.disable'),
    onConfirm: async () => { try { await api.post(`/attendance-devices/${d.id}/disable`); refresh() } catch { /* shown by the interceptor */ } } })

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card className="flex flex-col gap-3">
        {shown && <div className="flex flex-col gap-1 rounded border border-primary bg-primary-soft p-3 text-sm" data-testid="device-secret">
          <p className="font-semibold">{t('adv.secret_once', { name: shown.name })}</p>
          <p>{t('adv.key_id')}: <Ltr>{shown.key_id}</Ltr></p>
          <p>{t('adv.secret')}: <Ltr><span className="break-all">{shown.secret}</span></Ltr></p>
          <p>{t('adv.endpoint')}: <Ltr><span className="break-all">{shown.endpoint}</span></Ltr></p>
          <p className="text-xs text-content-muted"><Ltr>{shown.signing}</Ltr></p>
          <Button variant="ghost" onClick={() => setShown(null)}>{t('adv.copied')}</Button>
        </div>}
        {list.isPending ? <Loader type="skeleton" rows={3} /> : list.isError ? <ErrorState onRetry={list.refetch} />
          : !list.data.length ? <EmptyState title={t('adv.no_devices')} />
          : <ul className="flex flex-col divide-y divide-line" data-testid="device-list">{list.data.map(d => (
            <li key={d.id} className="py-2 flex flex-col gap-1" data-state={d.status}>
              <div className="flex flex-wrap items-center gap-2"><span className="font-medium" dir="auto">{d.name}</span>
                <span className="rounded-full px-2 py-0.5 text-xs bg-surface-muted text-content">{t(`adv.kinds.${d.kind}`)}</span>
                <span className="text-xs text-content-muted">{t(`adv.statuses.${d.status}`)}</span></div>
              <p className="text-xs text-content-muted">{d.location && <span dir="auto">{d.location} · </span>}{t('adv.key_id')} <Ltr>{d.key_id}</Ltr> · {t('adv.last_seen')}: {d.last_seen_at ? <Ltr>{stamp(d.last_seen_at)}</Ltr> : t('adv.never')}</p>
              <div className="flex flex-wrap gap-2">
                <Button write variant="secondary" onClick={() => rotate(d)} data-action="rotate">{t(d.status === 'disabled' ? 'adv.enable' : 'adv.rotate')}</Button>
                {d.status === 'active' && <Button write variant="ghost" onClick={() => disable(d)} data-action="disable">{t('adv.disable')}</Button>}
              </div>
            </li>))}</ul>}
      </Card>
      <Card data-write="1">
        <form className="flex flex-col gap-2" onSubmit={save} data-testid="device-form">
          <h2 className="font-semibold">{t('adv.new_device')}</h2>
          <Input name="name" label={t('adv.f.name')} value={f.name} onChange={set('name')} error={errors.name} required />
          <Select name="kind" label={t('adv.f.kind')} value={f.kind} onChange={set('kind')} options={KINDS.map(k => ({ value: k, label: t(`adv.kinds.${k}`) }))} />
          <Input name="location" label={t('adv.f.location')} value={f.location} onChange={set('location')} error={errors.location} />
          <Input name="utc_offset_minutes" type="number" ltr label={t('adv.f.offset')} value={f.utc_offset_minutes} onChange={set('utc_offset_minutes')} error={errors.utc_offset_minutes} />
          <p className="text-xs text-content-muted">{t('adv.device_hint')}</p>
          <div><Button type="submit" data-action="add-device">{t('adv.add_device')}</Button></div>
        </form>
      </Card>
    </div>
  )
}

function Cards({ isAdmin }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [q, setQ] = useState('')
  const list = useQuery({ queryKey: ['att-cards', q], queryFn: () => api.get('/person-credentials', { params: { q: q.trim() || undefined } }).then(r => r.data.data) })
  const blank = { person_type: 'student', person_code: '', kind: 'rfid', value: '' }
  const [f, setF] = useState(blank)
  const [errors, setErrors] = useState({})
  const [file, setFile] = useState(null)
  const up = useUploadProgress()
  const [rowErrors, setRowErrors] = useState([])
  const refresh = () => qc.invalidateQueries({ queryKey: ['att-cards'] })
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const save = async (e) => {
    e.preventDefault(); setErrors({})
    try { await api.post('/person-credentials', f); setF(blank); refresh(); useUiStore.getState().addToast(t('adv.saved')) }
    catch (err) { setErrors({ ...fieldErrors(err), ...(err.response?.data?.error === 'credential_taken' ? { value: err.response.data.message } : {}) }) }
  }
  const upload = async (e) => {
    e.preventDefault(); setRowErrors([])
    if (!file) return
    const fd = new FormData(); fd.append('file', file)
    try { const r = await up.track(file, config => api.post('/person-credentials/import', fd, config)); setFile(null); refresh(); useUiStore.getState().addToast(r.data.message) }
    catch (err) { setRowErrors(err.response?.data?.errors ?? []) }
  }
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card className="flex flex-col gap-3">
        <Input name="q" label={t('adv.search')} ltr value={q} onChange={(e) => setQ(e.target.value)} />
        {list.isPending ? <Loader type="skeleton" rows={3} /> : list.isError ? <ErrorState onRetry={list.refetch} />
          : !list.data.length ? <EmptyState title={t('adv.no_cards')} />
          : <ul className="flex flex-col divide-y divide-line" data-testid="card-list">{list.data.map(c => (
            <li key={c.id} className="py-2 flex flex-wrap items-center gap-2" data-state={c.is_active ? 'active' : 'off'}>
              <Ltr><span className="font-mono">{c.value}</span></Ltr>
              <span className="text-xs text-content-muted">{t(`adv.cred_kinds.${c.kind}`)}</span>
              <span dir="auto">{c.person_name ?? '—'}</span>
              <span className="text-xs text-content-muted">{t(`adv.people.${c.person_type}`)}{c.person_code && <> · <Ltr>{c.person_code}</Ltr></>}</span>
            </li>))}</ul>}
      </Card>
      <div className="flex flex-col gap-4">
        <Card data-write="1">
          <form className="flex flex-col gap-2" onSubmit={save} data-testid="card-form">
            <h2 className="font-semibold">{t('adv.new_card')}</h2>
            {isAdmin && <Select name="person_type" label={t('adv.f.person_type')} value={f.person_type} onChange={set('person_type')} options={PEOPLE.map(k => ({ value: k, label: t(`adv.people.${k}`) }))} />}
            <Input name="person_code" ltr label={t(f.person_type === 'student' ? 'adv.f.student_code' : 'adv.f.employee_code')} value={f.person_code} onChange={set('person_code')} error={errors.person_code ?? errors.person_id} required />
            <Select name="kind" label={t('adv.f.cred_kind')} value={f.kind} onChange={set('kind')} options={CRED_KINDS.map(k => ({ value: k, label: t(`adv.cred_kinds.${k}`) }))} />
            <Input name="value" ltr label={t('adv.f.value')} value={f.value} onChange={set('value')} error={errors.value} required />
            <p className="text-xs text-content-muted">{t('adv.card_hint')}</p>
            <div><Button type="submit" data-action="add-card">{t('adv.add_card')}</Button></div>
          </form>
        </Card>
        <Card data-write="1">
          <form className="flex flex-col gap-2" onSubmit={upload} data-testid="card-import">
            <h2 className="font-semibold">{t('adv.import')}</h2>
            <p className="text-xs text-content-muted">{t('adv.import_hint')}</p>
            <FileUpload name="file" accept=".csv,.xlsx" maxSize={2} label={t('adv.import')} value={file} onChange={setFile} sent={up.sent} done={up.done} />
            {rowErrors.length > 0 && <ul className="text-xs text-danger" data-testid="import-errors">{rowErrors.map((r, n) => <li key={n}>{t('adv.row', { n: r.row ?? '?' })}: {r.error}</li>)}</ul>}
            <div><Button type="submit" variant="secondary" disabled={!file} data-action="import">{t('adv.upload')}</Button></div>
          </form>
        </Card>
      </div>
    </div>
  )
}

function Punches() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [status, setStatus] = useState('unmatched')
  const [date, setDate] = useState('')
  const list = useQuery({ queryKey: ['att-punches', status, date], queryFn: () => api.get('/device-punches', { params: { status, date: date || undefined } }).then(r => r.data) })
  const [assigning, setAssigning] = useState(null)
  const [a, setA] = useState({ person_type: 'student', person_code: '' })
  const [errors, setErrors] = useState({})
  const refresh = () => qc.invalidateQueries({ queryKey: ['att-punches'] })
  const assign = async (e) => {
    e.preventDefault(); setErrors({})
    try { const r = await api.post(`/device-punches/${assigning}/assign`, a); setAssigning(null); setA({ person_type: 'student', person_code: '' }); refresh(); useUiStore.getState().addToast(r.data.message) }
    catch (err) { setErrors({ ...fieldErrors(err), ...(err.response?.data?.error ? { person_code: err.response.data.message } : {}) }) }
  }
  const reprocess = async () => { try { const r = await api.post('/device-punches/reprocess'); refresh(); useUiStore.getState().addToast(r.data.message) } catch { /* shown by the interceptor */ } }
  return (
    <Card className="flex flex-col gap-3">
      {list.data?.meta?.silent_devices?.length > 0 && <div className="rounded border border-primary bg-primary-soft p-2 text-sm" data-testid="silent-devices">
        {t('adv.silent', { names: list.data.meta.silent_devices.map(d => d.name).join(', ') })}</div>}
      <div className="flex flex-wrap items-end gap-2">
        <Select name="status" label={t('adv.status')} value={status} onChange={(e) => setStatus(e.target.value)} options={STATUSES.map(k => ({ value: k, label: t(`adv.punch_statuses.${k}`) }))} className="w-48" />
        <Input name="date" type="date" ltr label={t('adv.date')} value={date} onChange={(e) => setDate(e.target.value)} className="w-44" />
        <Button write variant="secondary" onClick={reprocess} data-action="reprocess">{t('adv.reprocess')}</Button>
      </div>
      <p className="text-xs text-content-muted">{t(`adv.status_hint.${status}`, { defaultValue: '' })}</p>
      {list.isPending ? <Loader type="skeleton" rows={3} /> : list.isError ? <ErrorState onRetry={list.refetch} />
        : !list.data.data.length ? <EmptyState title={t('adv.no_punches')} />
        : <ul className="flex flex-col divide-y divide-line" data-testid="punch-list">{list.data.data.map(p => (
          <li key={p.id} className="py-2 flex flex-col gap-1" data-state={p.status}>
            <div className="flex flex-wrap items-center gap-2">
              <Ltr><span className="font-mono">{p.credential}</span></Ltr>
              <Ltr><span className="text-sm">{p.punched_at}</span></Ltr>
              <span className="text-xs text-content-muted" dir="auto">{p.device}</span>
              {p.person_name && <span dir="auto">{p.person_name}</span>}
              <span className="text-xs text-content-muted">{t(`adv.punch_statuses.${p.status}`)}</span>
            </div>
            {p.status === 'unmatched' && (assigning === p.id
              ? <form className="flex flex-wrap items-end gap-2" onSubmit={assign} data-testid="assign-form">
                  <Select name="person_type" label={t('adv.f.person_type')} value={a.person_type} onChange={(e) => setA({ ...a, person_type: e.target.value })} options={PEOPLE.map(k => ({ value: k, label: t(`adv.people.${k}`) }))} className="w-36" />
                  <Input name="person_code" ltr label={t(a.person_type === 'student' ? 'adv.f.student_code' : 'adv.f.employee_code')} value={a.person_code} onChange={(e) => setA({ ...a, person_code: e.target.value })} error={errors.person_code ?? errors.person_id} required className="w-44" />
                  <Button type="submit" data-action="assign-save">{t('adv.assign')}</Button>
                  <Button variant="ghost" onClick={() => setAssigning(null)}>{t('common.cancel')}</Button>
                </form>
              : <div><Button write variant="secondary" onClick={() => { setAssigning(p.id); setErrors({}) }} data-action="assign">{t('adv.who')}</Button></div>)}
          </li>))}</ul>}
    </Card>
  )
}
