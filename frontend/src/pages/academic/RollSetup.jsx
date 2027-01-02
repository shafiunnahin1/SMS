import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus, X, FileDown, Send, Lock, Unlock } from 'lucide-react'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import { useUiStore } from '../../store/uiStore'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import List from '../../ui/variants/List'
import { Input, Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import { useYears } from '../../features/academic/useYears'
import { usePageAccess } from '../../features/admin-panel/usePageRole'
import { usePrint } from '../../hooks/usePrint'
import { dhakaDay } from '../../i18n/format'

// D300 (5) AY.3: rolls of a class in a coming year - exam groups of the previous year with a percentage each (sum 100);
// the whole class by merit, newcomers after them in admission order. D317 RSU.1: absent/tie rules, hand rolls, finalise. Teachers and all staff; before or after the year starts.
export default function RollSetup() {
  const { t } = useTranslation()
  const term = useTerms()
  const qc = useQueryClient()
  const years = useYears()
  const today = dhakaDay()
  const open = (years.data ?? []).filter(y => y.end_date >= today)
  const [pickedYear, setYear] = useState(null)
  const yearId = pickedYear ?? String((open.find(y => !y.is_current) ?? open[0])?.id ?? '')
  const [programId, setProgramId] = useState('')
  const programs = useQuery({ queryKey: ['programs', {}], queryFn: () => api.get('/programs').then(r => r.data.data) })
  // D351 RPG.1: a class with groups picks a group; rolls are unique per class + group + year
  const [groupId, setGroupId] = useState('')
  const program = (programs.data ?? []).find(p => String(p.id) === programId)
  const academicGroups = useQuery({ queryKey: ['academic-groups'], enabled: Boolean(program?.has_groups), queryFn: () => api.get('/academic-groups', { params: { active: 1 } }).then(r => r.data.data) })
  const ready = Boolean(yearId && programId && (!program?.has_groups || groupId))
  const scope = { program_id: Number(programId), ...(program?.has_groups && groupId ? { group_id: Number(groupId) } : {}) }
  const key = ['roll-setup', yearId, programId, groupId]
  const setup = useQuery({ queryKey: key, enabled: ready,
    queryFn: () => api.get(`/academic/years/${yearId}/roll-setup`, { params: scope }).then(r => r.data.data) })
  const [draft, setDraft] = useState(null)   // null = the saved weights
  // D345 FRR.2: published result sheets of last year; rolls from the picked one (the old percentages stay under Advanced)
  const sheets = useQuery({ queryKey: ['year-result-sheets', yearId], enabled: Boolean(yearId), queryFn: () => api.get(`/academic/years/${yearId}/result-sheets`).then(r => (Array.isArray(r.data.data) ? r.data.data : [])) })
  const sheetId = setup.data?.result_sheet_id ?? null
  const weights = draft ?? (setup.data?.weights ?? []).map(w => ({ exam_group_id: String(w.exam_group_id), percent: String(w.percent) }))
  const [rules, setRules] = useState(null)   // D317 RSU.1: null = the saved rules
  const absentRule = rules?.absent_rule ?? setup.data?.absent_rule ?? 'zero'
  const tieRule = rules?.tie_rule ?? setup.data?.tie_rule ?? 'old_roll'
  const [hand, setHand] = useState({})   // place id -> typed roll
  const locked = Boolean(setup.data?.locked_at)
  const viewOnly = usePageAccess() === 'view'   // D353 (3): picking a sheet saves at once
  const sum = weights.reduce((a, w) => a + (parseInt(w.percent, 10) || 0), 0)
  const [busy, setBusy] = useState(false)
  const { preview, loading: printing } = usePrint()   // D307 AY.6
  const publish = () => useUiStore.getState().openConfirm({ title: t('roll_setup.publish_confirm'), confirmLabel: t('roll_setup.publish'),
    onConfirm: async () => {
      setBusy(true)
      try { const r = await api.post(`/academic/years/${yearId}/roll-list/publish`, scope); useUiStore.getState().addToast(t('roll_setup.published', r.data.data)) }
      catch { /* the interceptor shows it */ } finally { setBusy(false) }
    } })
  const edit = (i, k, v) => setDraft(weights.map((w, j) => (j === i ? { ...w, [k]: v } : w)))

  const call = async (fn) => {
    setBusy(true)
    try { const r = await fn(); qc.setQueryData(key, r.data.data); setDraft(null); setRules(null); setHand({}); useUiStore.getState().addToast(t('common.saved')) }
    catch (e) { const m = e?.response?.status === 422 && e.response.data?.message; if (m) useUiStore.getState().addToast(m, 'error') }   // D351: a duplicate roll is never silent
    finally { setBusy(false) }
  }
  const save = () => call(() => api.put(`/academic/years/${yearId}/roll-setup`, { ...scope,
    weights: weights.map(w => ({ exam_group_id: Number(w.exam_group_id), percent: Number(w.percent) })), ...(sheetId ? { result_sheet_id: null } : {}), ...(rules ?? {}) }))   // the old way again
  const pickSheet = (v) => call(() => api.put(`/academic/years/${yearId}/roll-setup`, { ...scope,
    weights: (setup.data?.weights ?? []).map(w => ({ exam_group_id: Number(w.exam_group_id), percent: Number(w.percent) })), result_sheet_id: v ? Number(v) : null }))
  const saveManual = () => call(() => api.post(`/academic/years/${yearId}/roll-setup/manual`, { ...scope,
    rows: Object.entries(hand).map(([id, v]) => ({ id: Number(id), roll_no: v === '' ? null : Number(v) })) }))
  const lock = () => useUiStore.getState().openConfirm({ title: t('roll_setup.lock_confirm'), confirmLabel: t('roll_setup.lock'),
    onConfirm: () => call(() => api.post(`/academic/years/${yearId}/roll-setup/lock`, scope)) })
  const unlock = () => call(() => api.post(`/academic/years/${yearId}/roll-setup/unlock`, scope))
  const absentLabel = { zero: t('roll_setup.absent_zero'), last: t('roll_setup.absent_last') }
  const tieLabel = { old_roll: t('roll_setup.tie_old_roll'), last_exam_then_old_roll: t('roll_setup.tie_last_exam') }
  const apply = () => useUiStore.getState().openConfirm({ title: t('roll_setup.apply_confirm'), confirmLabel: t('roll_setup.apply'),
    onConfirm: () => call(() => api.post(`/academic/years/${yearId}/roll-setup/apply`, scope)) })

  const groups = setup.data?.exam_groups ?? []
  const columns = [
    { key: 'roll', label: t('roll_setup.new_roll'), render: r => <span><Ltr>{r.roll_no}</Ltr>{r.manual && <span className="text-content-muted text-sm"> ({t('roll_setup.manual')})</span>}</span> },
    { key: 'name', label: t('students.name'), primary: true, render: r => <span dir="auto">{r.student.name} <span className="text-content-muted text-sm"><Ltr>{r.student.student_id}</Ltr></span></span> },
    { key: 'score', label: t('roll_setup.score'), render: r => r.score === null ? <span className="text-content-muted">{t(r.missed ? 'roll_setup.missed' : 'roll_setup.newcomer')}</span> : <span><Ltr>{r.score}</Ltr>{r.missed && <span className="text-content-muted text-sm"> ({t('roll_setup.missed')})</span>}</span> },
    { key: 'old', label: t('roll_setup.old_roll'), render: r => <Ltr>{r.old_roll ?? '—'}</Ltr> },
    { key: 'cur', label: t('roll_setup.saved_roll'), render: r => <Ltr>{r.current_roll ?? '—'}</Ltr> },
    { key: 'hand', label: t('roll_setup.manual_roll'), render: r => <Input aria-label={`${t('roll_setup.manual_roll')} ${r.student.name}`} ltr inputMode="numeric" className="w-20" disabled={locked}
      value={hand[r.id] ?? (r.manual ? String(r.roll_no) : '')} onChange={e => setHand({ ...hand, [r.id]: e.target.value })} /> },
  ]

  if (years.isPending) return <Loader />
  if (years.isError) return <ErrorState onRetry={years.refetch} />
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('roll_setup.title')} />
      {!open.length ? <Card><EmptyState title={t('next_year.no_year')} /></Card> : (
        <Card className="flex flex-col gap-3">
          <div className="flex flex-wrap gap-3">
            <Select label={t('academic.years.year')} value={yearId} onChange={e => { setYear(e.target.value); setDraft(null) }} className="sm:w-48"
              options={open.map(y => ({ value: String(y.id), label: y.is_current ? `${y.name} (${t('academic.years.current')})` : y.name }))} />
            <Select label={term('program')} placeholder={t('common.select')} value={programId} onChange={e => { setProgramId(e.target.value); setGroupId(''); setDraft(null); setHand({}) }} className="sm:w-56"
              options={(programs.data ?? []).map(p => ({ value: String(p.id), label: p.name }))} />
            {program?.has_groups && <Select label={t('academic.group')} placeholder={t('common.select')} value={groupId} onChange={e => { setGroupId(e.target.value); setDraft(null); setHand({}) }} className="sm:w-48"
              options={(academicGroups.data ?? []).map(g => ({ value: String(g.id), label: g.name }))} />}
          </div>
          {!programId ? <p className="text-sm text-content-muted">{t('next_year.pick_class')}</p>
            : !ready ? <p className="text-sm text-content-muted">{t('roll_setup.pick_group')}</p>
            : setup.isPending ? <Loader type="skeleton" rows={4} /> : setup.isError ? <ErrorState onRetry={setup.refetch} /> : <>
              <p className="text-sm text-content-muted">{t('roll_setup.hint')}</p>
              <div className="flex flex-wrap gap-3">
                <Select label={t('roll_setup.absent_rule')} value={absentRule} disabled={locked} onChange={e => setRules({ absent_rule: absentRule, tie_rule: tieRule, absent_rule: e.target.value })} className="sm:w-64"
                  options={Object.entries(absentLabel).map(([value, label]) => ({ value, label }))} />
                <Select label={t('roll_setup.tie_rule')} value={tieRule} disabled={locked} onChange={e => setRules({ absent_rule: absentRule, tie_rule: e.target.value })} className="sm:w-64"
                  options={Object.entries(tieLabel).map(([value, label]) => ({ value, label }))} />
              </div>
              <p className="text-sm" data-testid="rules-now">{t('roll_setup.rules_now', { absent: absentLabel[setup.data.absent_rule ?? 'zero'], tie: tieLabel[setup.data.tie_rule ?? 'old_roll'] })}</p>
              {locked && <p className="text-sm text-danger">{t('roll_setup.locked')}</p>}
              <div className="flex flex-wrap items-end gap-2" data-testid="roll-sheet">
                <Select label={t('roll_setup.from_sheet')} value={sheetId ? String(sheetId) : ''} disabled={locked || busy || viewOnly} onChange={e => pickSheet(e.target.value)} className="sm:w-80"
                  placeholder={t('roll_setup.sheet_none')} options={(sheets.data ?? []).map(x => ({ value: String(x.id), label: `${x.name} v${x.version} · ${x.program ?? ''}` }))} />
                {sheets.isSuccess && !sheets.data.length && <p className="text-sm text-content-muted">{t('roll_setup.no_sheet')}</p>}
              </div>
              {sheetId && <p className="text-sm text-content-muted">{t('roll_setup.sheet_order')}</p>}
              <details open={!sheetId && (setup.data.weights ?? []).length > 0} className="flex flex-col gap-2">
              <summary className="cursor-pointer text-sm font-semibold">{t('roll_setup.advanced')}</summary>
              {weights.map((w, i) => (
                <div key={i} className="flex flex-wrap items-end gap-2">
                  <Select label={t('roll_setup.exam')} value={w.exam_group_id} onChange={e => edit(i, 'exam_group_id', e.target.value)} className="sm:w-64" placeholder={t('common.select')}
                    options={groups.map(g => ({ value: String(g.id), label: `${g.name} (${g.academic_year})` }))} />
                  <Input label={t('roll_setup.percent')} ltr inputMode="numeric" value={w.percent} onChange={e => edit(i, 'percent', e.target.value)} className="sm:w-28" />
                  <Button write variant="ghost" onClick={() => setDraft(weights.filter((_, j) => j !== i))} aria-label={t('common.delete')}><X aria-hidden="true" className="h-4 w-4" /></Button>
                </div>))}
              <div className="flex flex-wrap items-center gap-2">
                <Button write variant="secondary" onClick={() => setDraft([...weights, { exam_group_id: '', percent: '' }])}><Plus aria-hidden="true" className="h-4 w-4" />{t('roll_setup.add_exam')}</Button>
                <span className={sum === 100 ? 'text-sm' : 'text-sm text-danger'} data-testid="percent-sum">{t('roll_setup.sum', { n: sum })}</span>
                <Button write onClick={save} loading={busy} disabled={locked || sum !== 100 || weights.some(w => !w.exam_group_id)}>{t('roll_setup.save')}</Button>
              </div>
              </details>
              <div className="flex flex-wrap items-center gap-2">
                <Button write variant="secondary" onClick={apply} disabled={locked || busy || draft !== null || rules !== null || (!(setup.data.weights ?? []).length && !sheetId)}>{t('roll_setup.apply')}</Button>
              </div>
              {(setup.data.applied_at || (setup.data.rows.length > 0 && setup.data.rows.every(r => r.current_roll != null))) && <div className="flex flex-wrap items-center gap-2">
                <p className="text-sm text-content-muted">{t('roll_setup.applied')}</p>
                <Button variant="secondary" loading={printing} onClick={() => preview(`/academic/years/${yearId}/roll-list`, { ...scope, format: 'pdf' })}><FileDown aria-hidden="true" className="h-4 w-4" />PDF</Button>
                <Button write onClick={publish} loading={busy}><Send aria-hidden="true" className="h-4 w-4" />{t('roll_setup.publish')}</Button>
              </div>}
              <List columns={columns} rows={setup.data.rows} />
              <p className="text-sm text-content-muted">{t('roll_setup.manual_hint')}</p>
              <div className="flex flex-wrap items-center gap-2">
                <Button write variant="secondary" onClick={saveManual} loading={busy} disabled={locked || !Object.keys(hand).length}>{t('roll_setup.save_manual')}</Button>
                {locked ? <Button write variant="secondary" onClick={unlock} loading={busy}><Unlock aria-hidden="true" className="h-4 w-4" />{t('roll_setup.unlock')}</Button>
                  : setup.data.applied_at && <Button write onClick={lock} loading={busy}><Lock aria-hidden="true" className="h-4 w-4" />{t('roll_setup.lock')}</Button>}
              </div>
            </>}
        </Card>)}
    </div>
  )
}
