import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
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
import Modal from '../../ui/variants/Modal'
import GenderFill from '../../features/academic/GenderFill'
import { meritParts, sectionPlan } from '../../features/academic/sectionPlan'
import Ltr from '../../components/bidi/Ltr'
import { useYears } from '../../features/academic/useYears'
import { dhakaDay } from '../../i18n/format'

const METHODS = ['serial', 'odd_even', 'gender', 'merit', 'balanced']

// D399 YR.2 (before: D300 (6), D306 AY.4): the whole class of a year - every student of every section by main roll, always - and its
// sections made from there, before or after the year starts: by roll ranges, odd / even, boys / girls, last year's result, equal
// shares, or ticked by hand. The list shows a division before it is saved. Every teacher, staff and the principal.
export default function YearSections() {
  const { t } = useTranslation()
  const term = useTerms()
  const qc = useQueryClient()
  const years = useYears()
  const today = dhakaDay()
  const open = (years.data ?? []).filter(y => y.end_date >= today)
  const [asked] = useSearchParams()   // from "new section": the class and year chosen there
  const [pickedYear, setYear] = useState(asked.get('year'))
  const yearId = open.some(y => String(y.id) === pickedYear) ? pickedYear : String((open.find(y => y.is_current) ?? open[0])?.id ?? '')
  const [programId, setProgramId] = useState(asked.get('class') ?? '')
  const [groupId, setGroupId] = useState('')
  const programs = useQuery({ queryKey: ['programs', {}], queryFn: () => api.get('/programs').then(r => r.data.data) })
  const program = (programs.data ?? []).find(p => String(p.id) === String(programId))
  const groups = useQuery({ queryKey: ['academic-groups'], enabled: Boolean(program?.has_groups), queryFn: () => api.get('/academic-groups', { params: { active: 1 } }).then(r => r.data.data) })
  const ready = Boolean(yearId && programId && (!program?.has_groups || groupId))
  const params = { program_id: programId, group_id: groupId || undefined }
  const info = useQuery({ queryKey: ['year-sections', yearId, programId, groupId], enabled: ready,
    queryFn: () => api.get(`/academic/years/${yearId}/sections`, { params }).then(r => r.data.data) })
  const places = useQuery({ queryKey: ['year-students', yearId, programId], enabled: ready && Boolean(info.data),   // after the sections: that call gives every student a place
    queryFn: () => api.get(`/academic/years/${yearId}/students`, { params: { program_id: programId } }).then(r => r.data.data) })
  const [names, setNames] = useState('')
  const [method, setMethod] = useState('serial')
  const [form, setForm] = useState({})
  const [picked, setPicked] = useState({})
  const [moveTo, setMoveTo] = useState('')
  const [busy, setBusy] = useState(false)
  const reset = () => { setForm({}); setPicked({}); setMoveTo(''); setShow(''); setNames('') }
  const body = { program_id: Number(programId), group_id: groupId ? Number(groupId) : undefined }

  const [show, setShow] = useState('')
  const [newName, setNewName] = useState('')
  const [range, setRange] = useState({ from: '', to: '' })
  const [filling, setFilling] = useState(false)

  const call = async (fn) => {
    setBusy(true)
    try { await fn(); useUiStore.getState().addToast(t('common.saved')); return true }
    catch { return false /* the interceptor shows it */ } finally { setBusy(false); for (const k of ['year-sections', 'year-students', 'batches']) qc.invalidateQueries({ queryKey: [k] }) }
  }
  const post = (path, data) => api.post(`/academic/years/${yearId}/sections${path}`, data)
  const sections = info.data?.sections ?? []
  const extra = Object.fromEntries((info.data?.members ?? []).map(m => [m.student_id, m]))
  // who has left the class is not among the members
  const rows = (places.data ?? []).filter(r => (!groupId || String(r.group?.id) === String(groupId)) && (!info.data?.members || extra[r.student.id]))
    .map(r => ({ id: r.student.id, name: r.student.name, code: r.student.student_id, roll: r.roll_no, batch: r.batch?.id ?? null, sectionRoll: extra[r.student.id]?.section_roll ?? null,
      gender: extra[r.student.id]?.gender ?? null, score: extra[r.student.id]?.score ?? null }))
  const nameOf = (s) => s?.name || s?.short   // class, group and year stand above this list; an unnamed section shows its session (D401)
  const opts = sections.map(s => ({ value: String(s.id), label: nameOf(s) }))
  const sectionName = (id) => nameOf(sections.find(s => s.id === id))
  const noGender = info.data?.members ? rows.filter(r => r.gender !== 'male' && r.gender !== 'female') : []
  const ownRoll = (r) => r.sectionRoll !== null && r.sectionRoll !== r.roll

  const create = () => call(async () => { await post('', { ...body, names: names.split(',').map(s => s.trim()).filter(Boolean) }); setNames('') })
  const n = (k) => Number(form[k])
  const plan = info.data?.rolls_set ? sectionPlan(method, form, sections, rows) : {}
  const moving = rows.filter(r => plan[r.id] && plan[r.id] !== r.batch)
  const save = () => call(async () => {
    await post('/divide', { ...body, method,
      ...(method === 'serial' ? { ranges: sections.map(s => ({ batch_id: s.id, from: n(`from_${s.id}`), to: n(`to_${s.id}`) })).filter(r => r.from && r.to) }
        : method === 'odd_even' ? { odd_batch_id: n('odd'), even_batch_id: n('even') } : method === 'gender' ? { male_batch_id: n('male'), female_batch_id: n('female') }
        : method === 'merit' ? { parts: meritParts(form, sections, rows.length) } : { batch_ids: sections.map(s => s.id) }) })
    setForm({})
  })
  const changing = moving.filter(r => r.batch).length   // in a section already: ask first
  const divide = () => (changing ? useUiStore.getState().openConfirm({ title: t('year_sections.divide'), description: t('year_sections.change_confirm', { n: changing }), confirmLabel: t('year_sections.divide'), onConfirm: save }) : save())
  const ids = rows.filter(r => picked[r.id]).map(r => r.id)
  const pick = (test) => setPicked(p => ({ ...p, ...Object.fromEntries(rows.filter(test).map(r => [r.id, true])) }))
  const transfer = () => call(async () => {
    let to = moveTo === 'none' ? null : Number(moveTo)
    if (moveTo === 'new') {
      const { data } = await post('', { ...body, names: [newName.trim()] })
      to = data.data.sections.find(s => s.name === newName.trim())?.id
    }
    await post('/transfer', { student_ids: ids, batch_id: to })
    setPicked({}); setNewName(''); setMoveTo(to ? String(to) : '')
  })
  const set = (k) => (e) => setForm(f => ({ ...f, [k]: e.target.value }))
  const listed = rows.filter(r => !show || (show === 'none' ? !r.batch : String(r.batch) === show))
  const byResult = ['merit', 'balanced'].includes(method)
  const caption = [program?.name, (groups.data ?? []).find(g => String(g.id) === String(groupId))?.name, open.find(y => String(y.id) === String(yearId))?.name].filter(Boolean).join(' · ')

  if (years.isPending) return <Loader />
  if (years.isError) return <ErrorState onRetry={years.refetch} />
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('year_sections.title')} />
      {!open.length ? <Card><EmptyState title={t('next_year.no_year')} /></Card> : <>
        <Card className="flex flex-wrap gap-3">
          <Select label={t('academic.years.year')} value={yearId} onChange={e => { setYear(e.target.value); reset() }} className="sm:w-48"
            options={open.map(y => ({ value: String(y.id), label: y.is_current ? `${y.name} (${t('academic.years.current')})` : y.name }))} />
          <Select label={term('program')} placeholder={t('common.select')} value={programId} onChange={e => { setProgramId(e.target.value); setGroupId(''); reset() }} className="sm:w-56"
            options={(programs.data ?? []).map(p => ({ value: String(p.id), label: p.name }))} />
          {program?.has_groups && <Select label={t('academic.group')} placeholder={t('common.select')} value={groupId} onChange={e => { setGroupId(e.target.value); reset() }} className="sm:w-48"
            options={(groups.data ?? []).map(g => ({ value: String(g.id), label: g.name }))} />}
        </Card>
        {!ready ? <p className="text-sm text-content-muted">{t('next_year.pick_class')}</p>
          : info.isPending ? <Loader type="skeleton" rows={4} /> : info.isError ? <ErrorState onRetry={info.refetch} /> : <>
            {!info.data.rolls_set && <Card><p role="note">{t('year_sections.rolls_first')}</p></Card>}
            <Card className="flex flex-col gap-3">
              <p className="text-sm" data-testid="section-summary">{t('year_sections.summary', { n: info.data.students, left: info.data.unassigned })}</p>
              {sections.length > 0 && <ul className="flex flex-col gap-2">{sections.map(s => (
                <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 rounded-token bg-surface-muted px-3 py-2 text-sm">
                  <span><b dir="auto">{nameOf(s)}</b>: {t('year_sections.count', { n: s.students })} · <span className="text-content-muted">{s.teacher ? <bdi>{s.teacher}</bdi> : t('year_sections.no_teacher')}</span></span>
                  {!info.data.group_rolls && <select aria-label={t('year_sections.rolls_of', { name: s.name })} value={s.own_rolls ? 'own' : 'main'} disabled={busy} data-write="1"
                    onChange={e => { const own = e.target.value === 'own'; call(() => post('/rolls', { batch_id: s.id, own })) }}
                    className="h-9 rounded-token bg-surface px-2 text-content [border:1px_solid_var(--line)]">
                    <option value="main">{t('year_sections.rolls_main')}</option><option value="own">{t('year_sections.rolls_own')}</option></select>}
                </li>))}</ul>}
              {info.data.rolls_set && <div data-write="1" className="flex flex-wrap items-end gap-2">
                <Input label={t('year_sections.new_names')} value={names} onChange={e => setNames(e.target.value)} className="sm:w-64" />
                <Button onClick={create} loading={busy} disabled={!names.trim()}>{t('year_sections.create')}</Button>
              </div>}
              {noGender.length > 0 && <div data-write="1" className="flex flex-wrap items-center gap-2 text-sm">
                <span>{t('year_sections.no_gender', { n: noGender.length })}</span>
                <Button variant="secondary" onClick={() => setFilling(true)}>{t('year_sections.fill_gender')}</Button>
              </div>}
            </Card>
            {info.data.rolls_set && sections.length > 0 && <Card data-write="1" className="flex flex-col gap-3">
              <Select label={t('year_sections.method')} value={method} onChange={e => setMethod(e.target.value)} className="sm:w-72"
                options={METHODS.map(m => ({ value: m, label: t(`year_sections.methods.${m}`) }))} />
              {method === 'serial' && sections.map(s => (
                <div key={s.id} className="flex flex-wrap items-end gap-2">
                  <span className="w-24" dir="auto">{nameOf(s)}</span>
                  <Input label={t('year_sections.from')} ltr inputMode="numeric" value={form[`from_${s.id}`] ?? ''} onChange={set(`from_${s.id}`)} className="w-24" />
                  <Input label={t('year_sections.to')} ltr inputMode="numeric" value={form[`to_${s.id}`] ?? ''} onChange={set(`to_${s.id}`)} className="w-24" />
                </div>))}
              {['odd_even', 'gender'].includes(method) && <div className="flex flex-wrap gap-2">
                {(method === 'odd_even' ? ['odd', 'even'] : ['male', 'female']).map(k => (
                  <Select key={k} label={t(`year_sections.${k}`)} placeholder={t('common.select')} value={form[k] ?? ''} onChange={set(k)} className="sm:w-48" options={opts} />))}
              </div>}
              {method === 'merit' && <div className="flex flex-wrap gap-2">{meritParts(form, sections, rows.length).map((p, i) => (
                <Input key={p.batch_id} label={t('year_sections.part', { name: nameOf(sections[i]) })} ltr inputMode="numeric" value={form[`count_${p.batch_id}`] ?? String(p.count)} onChange={set(`count_${p.batch_id}`)} className="w-36" />))}</div>}
              {byResult && <p className="text-sm text-content-muted">{t(`year_sections.${method}_hint`)} {!rows.some(r => r.score !== null) && t('year_sections.no_results')}</p>}
              {moving.length > 0 && <p className="text-sm" data-testid="plan">{t('year_sections.plan')} {sections.map(s => `${nameOf(s)}: ${t('year_sections.count', { n: rows.filter(r => (plan[r.id] ?? r.batch) === s.id).length })}`).join(' · ')}</p>}
              <div><Button onClick={divide} loading={busy}>{t('year_sections.divide')}</Button></div>
            </Card>}
            <PrintTable caption={caption} head={[t('next_year.roll'), t('page_print.student'), t('page_print.id'), term('batch'), ...(rows.some(ownRoll) ? [t('year_sections.section_roll')] : [])]}
              rows={rows.map(r => [r.roll, r.name, r.code, sectionName(r.batch) ?? t('year_sections.none'), ...(rows.some(ownRoll) ? [r.sectionRoll] : [])])} />
            <Card className="flex flex-col gap-3" data-noprint>
              <h2 className="font-semibold">{t('year_sections.whole')}</h2>
              {places.isPending ? <Loader type="skeleton" rows={4} /> : places.isError ? <ErrorState onRetry={places.refetch} /> : !rows.length ? <EmptyState title={t('year_sections.nobody')} /> : <>
                {sections.length > 0 && <Select label={t('year_sections.show')} placeholder={t('year_sections.everybody')} value={show} onChange={e => setShow(e.target.value)} className="sm:w-56"
                  options={[{ value: 'none', label: t('year_sections.without') }, ...opts]} />}
                {info.data.rolls_set && <div data-write="1" className="flex flex-col gap-2 rounded-token bg-surface-muted p-3">
                  <p className="text-sm">{t('year_sections.pick_hint')}</p>
                  <div className="flex flex-wrap items-end gap-2">
                    <Button variant="secondary" onClick={() => pick(r => r.roll % 2 === 1)}>{t('year_sections.pick_odd')}</Button>
                    <Button variant="secondary" onClick={() => pick(r => r.roll % 2 === 0)}>{t('year_sections.pick_even')}</Button>
                    <Button variant="secondary" onClick={() => pick(r => r.gender === 'male')}>{t('year_sections.male')}</Button>
                    <Button variant="secondary" onClick={() => pick(r => r.gender === 'female')}>{t('year_sections.female')}</Button>
                    <Button variant="secondary" onClick={() => pick(r => !r.batch)}>{t('year_sections.without')}</Button>
                    <Button variant="ghost" onClick={() => setPicked({})} disabled={!ids.length}>{t('year_sections.clear')}</Button>
                  </div>
                  <div className="flex flex-wrap items-end gap-2">
                    <Input label={t('year_sections.pick_from')} ltr inputMode="numeric" value={range.from} onChange={e => setRange(v => ({ ...v, from: e.target.value }))} className="w-24" />
                    <Input label={t('year_sections.pick_to')} ltr inputMode="numeric" value={range.to} onChange={e => setRange(v => ({ ...v, to: e.target.value }))} className="w-24" />
                    <Button variant="secondary" disabled={!Number(range.from) || !Number(range.to)} onClick={() => pick(r => r.roll >= Number(range.from) && r.roll <= Number(range.to))}>{t('year_sections.pick_range')}</Button>
                  </div>
                  <div className="flex flex-wrap items-end gap-2">
                    <Select label={t('year_sections.move_to')} placeholder={t('common.select')} value={moveTo} onChange={e => setMoveTo(e.target.value)} className="sm:w-56"
                      options={[...opts, { value: 'new', label: t('year_sections.to_new') }, ...(sections.length ? [{ value: 'none', label: t('year_sections.to_none') }] : [])]} />
                    {moveTo === 'new' && <Input label={t('year_sections.new_name')} value={newName} onChange={e => setNewName(e.target.value)} className="w-40" />}
                    <Button onClick={transfer} loading={busy} disabled={!ids.length || !moveTo || (moveTo === 'new' && !newName.trim())}>{t('year_sections.move', { n: ids.length })}</Button>
                  </div>
                </div>}
                <table className="w-full text-sm" data-testid="whole-class">
                  <thead><tr className="border-b text-content-muted"><th className="w-8" data-write="1"><span className="sr-only">{t('year_sections.pick')}</span></th>
                    <th className="w-14 py-2 text-start">{t('next_year.roll')}</th><th className="text-start">{t('page_print.student')}</th><th className="text-start">{term('batch')}</th></tr></thead>
                  <tbody>{listed.map(r => (
                    <tr key={r.id} className="border-b h-row">
                      <td data-write="1"><input type="checkbox" aria-label={r.name} checked={Boolean(picked[r.id])} onChange={e => setPicked(p => ({ ...p, [r.id]: e.target.checked }))} className="h-5 w-5" /></td>
                      <td><Ltr>{r.roll ?? '—'}</Ltr></td>
                      <td className="py-1 pe-2"><span dir="auto">{r.name}</span>
                        <span className="block text-xs text-content-muted">{[r.gender && ['male', 'female'].includes(r.gender) ? t(`year_sections.one_${r.gender}`) : null, byResult && r.score !== null ? `${r.score}%` : null].filter(Boolean).join(' · ')}</span></td>
                      <td><span dir="auto" className={r.batch ? '' : 'text-content-muted'}>{sectionName(r.batch) ?? t('year_sections.none')}</span>
                        {plan[r.id] && plan[r.id] !== r.batch && <b className="text-primary-fg"> → <span dir="auto">{sectionName(plan[r.id])}</span></b>}
                        {ownRoll(r) && <span className="block text-xs text-content-muted">{t('year_sections.section_roll')}: <Ltr>{r.sectionRoll}</Ltr></span>}</td>
                    </tr>))}</tbody>
                </table>
              </>}
            </Card>
            <Modal open={filling} onClose={() => setFilling(false)} title={t('year_sections.fill_gender')}>
              {filling && <GenderFill rows={noGender} busy={busy} onCancel={() => setFilling(false)} onSave={async d => { if (await call(() => post('/genders', d))) setFilling(false) }} />}
            </Modal>
          </>}
      </>}
    </div>
  )
}
