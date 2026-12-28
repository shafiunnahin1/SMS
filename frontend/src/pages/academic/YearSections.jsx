import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import { useUiStore } from '../../store/uiStore'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import PrintTable from '../../features/print/PrintTable'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import { useYears } from '../../features/academic/useYears'
import { dhakaDay } from '../../i18n/format'

// D300 (6), D306 AY.4: sections of a class in a coming year, made after its rolls; students divided by roll ranges, odd / even,
// boys / girls, or moved by hand. Every teacher, staff and the principal.
export default function YearSections() {
  const { t } = useTranslation()
  const term = useTerms()
  const qc = useQueryClient()
  const years = useYears()
  const today = dhakaDay()
  const open = (years.data ?? []).filter(y => y.end_date >= today)
  const [pickedYear, setYear] = useState(null)
  const yearId = pickedYear ?? String((open.find(y => !y.is_current) ?? open[0])?.id ?? '')
  const [programId, setProgramId] = useState('')
  const [groupId, setGroupId] = useState('')
  const programs = useQuery({ queryKey: ['programs', {}], queryFn: () => api.get('/programs').then(r => r.data.data) })
  const program = (programs.data ?? []).find(p => String(p.id) === String(programId))
  const groups = useQuery({ queryKey: ['academic-groups'], enabled: Boolean(program?.has_groups), queryFn: () => api.get('/academic-groups', { params: { active: 1 } }).then(r => r.data.data) })
  const ready = Boolean(yearId && programId && (!program?.has_groups || groupId))
  const params = { program_id: programId, group_id: groupId || undefined }
  const info = useQuery({ queryKey: ['year-sections', yearId, programId, groupId], enabled: ready,
    queryFn: () => api.get(`/academic/years/${yearId}/sections`, { params }).then(r => r.data.data) })
  const places = useQuery({ queryKey: ['year-students', yearId, programId], enabled: ready,
    queryFn: () => api.get(`/academic/years/${yearId}/students`, { params: { program_id: programId } }).then(r => r.data.data) })
  const [names, setNames] = useState('')
  const [method, setMethod] = useState('serial')
  const [form, setForm] = useState({})
  const [picked, setPicked] = useState({})
  const [moveTo, setMoveTo] = useState('')
  const [busy, setBusy] = useState(false)
  const body = { program_id: Number(programId), group_id: groupId ? Number(groupId) : undefined }

  const call = async (fn) => {
    setBusy(true)
    try { await fn(); useUiStore.getState().addToast(t('common.saved')); qc.invalidateQueries({ queryKey: ['year-sections'] }); qc.invalidateQueries({ queryKey: ['year-students'] }) }
    catch { /* the interceptor shows it */ } finally { setBusy(false) }
  }
  const create = () => call(async () => { await api.post(`/academic/years/${yearId}/sections`, { ...body, names: names.split(',').map(s => s.trim()).filter(Boolean) }); setNames('') })
  const sections = info.data?.sections ?? []
  const opts = sections.map(s => ({ value: String(s.id), label: s.name }))
  const n = (k) => Number(form[k])
  const divide = () => call(() => api.post(`/academic/years/${yearId}/sections/divide`, { ...body, method,
    ...(method === 'serial' ? { ranges: sections.map(s => ({ batch_id: s.id, from: n(`from_${s.id}`), to: n(`to_${s.id}`) })).filter(r => r.from && r.to) }
      : method === 'odd_even' ? { odd_batch_id: n('odd'), even_batch_id: n('even') } : { male_batch_id: n('male'), female_batch_id: n('female') }) }))
  const ids = Object.keys(picked).filter(k => picked[k]).map(Number)
  const transfer = () => call(async () => { await api.post(`/academic/years/${yearId}/sections/transfer`, { student_ids: ids, batch_id: Number(moveTo) }); setPicked({}) })
  const set = (k) => (e) => setForm(f => ({ ...f, [k]: e.target.value }))
  const students = (places.data ?? []).filter(r => !groupId || String(r.group?.id) === String(groupId))
  const sectionName = (id) => sections.find(s => s.id === id)?.name

  if (years.isPending) return <Loader />
  if (years.isError) return <ErrorState onRetry={years.refetch} />
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('year_sections.title')} />
      {!open.length ? <Card><EmptyState title={t('next_year.no_year')} /></Card> : <>
        <Card className="flex flex-wrap gap-3">
          <Select label={t('academic.years.year')} value={yearId} onChange={e => setYear(e.target.value)} className="sm:w-48"
            options={open.map(y => ({ value: String(y.id), label: y.is_current ? `${y.name} (${t('academic.years.current')})` : y.name }))} />
          <Select label={term('program')} placeholder={t('common.select')} value={programId} onChange={e => { setProgramId(e.target.value); setGroupId('') }} className="sm:w-56"
            options={(programs.data ?? []).map(p => ({ value: String(p.id), label: p.name }))} />
          {program?.has_groups && <Select label={t('academic.group')} placeholder={t('common.select')} value={groupId} onChange={e => setGroupId(e.target.value)} className="sm:w-48"
            options={(groups.data ?? []).map(g => ({ value: String(g.id), label: g.name }))} />}
        </Card>
        {!ready ? <p className="text-sm text-content-muted">{t('next_year.pick_class')}</p>
          : info.isPending ? <Loader type="skeleton" rows={4} /> : info.isError ? <ErrorState onRetry={info.refetch} />
          : !info.data.rolls_set ? <Card><EmptyState title={t('year_sections.rolls_first')} /></Card> : <>
            <Card className="flex flex-col gap-3">
              <p className="text-sm" data-testid="section-summary">{t('year_sections.summary', { n: info.data.students, left: info.data.unassigned })}</p>
              <ul className="flex flex-wrap gap-2">{sections.map(s => <li key={s.id} className="rounded-token bg-surface-muted px-3 py-1 text-sm"><span dir="auto">{s.name}</span>: <Ltr>{s.students}</Ltr></li>)}</ul>
              <div data-write="1" className="flex flex-wrap items-end gap-2">
                <Input label={t('year_sections.new_names')} value={names} onChange={e => setNames(e.target.value)} className="sm:w-64" />
                <Button onClick={create} loading={busy} disabled={!names.trim()}>{t('year_sections.create')}</Button>
              </div>
            </Card>
            {sections.length > 0 && <Card data-write="1" className="flex flex-col gap-3">
              <Select label={t('year_sections.method')} value={method} onChange={e => setMethod(e.target.value)} className="sm:w-64"
                options={['serial', 'odd_even', 'gender'].map(m => ({ value: m, label: t(`year_sections.methods.${m}`) }))} />
              {method === 'serial' && sections.map(s => (
                <div key={s.id} className="flex flex-wrap items-end gap-2">
                  <span className="w-24" dir="auto">{s.name}</span>
                  <Input label={t('year_sections.from')} ltr inputMode="numeric" value={form[`from_${s.id}`] ?? ''} onChange={set(`from_${s.id}`)} className="w-24" />
                  <Input label={t('year_sections.to')} ltr inputMode="numeric" value={form[`to_${s.id}`] ?? ''} onChange={set(`to_${s.id}`)} className="w-24" />
                </div>))}
              {method !== 'serial' && <div className="flex flex-wrap gap-2">
                {(method === 'odd_even' ? ['odd', 'even'] : ['male', 'female']).map(k => (
                  <Select key={k} label={t(`year_sections.${k}`)} placeholder={t('common.select')} value={form[k] ?? ''} onChange={set(k)} className="sm:w-48" options={opts} />))}
              </div>}
              <div><Button onClick={divide} loading={busy}>{t('year_sections.divide')}</Button></div>
            </Card>}
            {sections.length > 0 && <PrintTable caption={[program?.name, (groups.data ?? []).find(g => String(g.id) === String(groupId))?.name, open.find(y => String(y.id) === String(yearId))?.name].filter(Boolean).join(' · ')}
              head={[t('next_year.roll'), t('page_print.student'), t('page_print.id'), term('batch')]} rows={students.map(r => [r.roll_no, r.student.name, r.student.student_id, sectionName(r.batch?.id) ?? t('year_sections.none')])} />}
            {sections.length > 0 && <Card className="flex flex-col gap-2" data-noprint>
              <h2 className="font-semibold">{t('year_sections.by_hand')}</h2>
              {places.isPending ? <Loader type="skeleton" rows={4} /> : students.map(r => (
                <label key={r.id} className="flex items-center justify-between gap-2 h-row">
                  <span className="flex items-center gap-2"><input type="checkbox" checked={Boolean(picked[r.student.id])} onChange={e => setPicked(p => ({ ...p, [r.student.id]: e.target.checked }))} />
                    <Ltr>{r.roll_no ?? '—'}</Ltr> <span dir="auto">{r.student.name}</span></span>
                  <span className="text-sm text-content-muted" dir="auto">{sectionName(r.batch?.id) ?? t('year_sections.none')}</span>
                </label>))}
              <div data-write="1" className="flex flex-wrap items-end gap-2">
                <Select label={t('year_sections.move_to')} placeholder={t('common.select')} value={moveTo} onChange={e => setMoveTo(e.target.value)} className="sm:w-48" options={opts} />
                <Button onClick={transfer} loading={busy} disabled={!ids.length || !moveTo}>{t('year_sections.move', { n: ids.length })}</Button>
              </div>
            </Card>}
          </>}
      </>}
    </div>
  )
}
