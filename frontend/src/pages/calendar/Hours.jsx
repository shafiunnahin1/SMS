import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useTerms } from '../../hooks/useTerms'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'

const KINDS = ['teacher', 'staff', 'student']
const FIELDS = KINDS.flatMap(k => [`${k}_start`, `${k}_end`])
let key = 0
// a set in the form: times as text, each row with its own key
const open = (x = {}) => ({ key: ++key, active: !!x.active, name: x.name ?? '', from: x.from ?? '', to: x.to ?? '', ...Object.fromEntries(FIELDS.map(k => [k, x[k] ?? ''])),
  programs: (x.programs ?? []).map(p => ({ key: ++key, program_id: String(p.program_id), start: p.start ?? '', end: p.end ?? '' })) })
const times = (x) => ({ ...Object.fromEntries(FIELDS.map(k => [k, x[k] || null])), programs: x.programs.map(p => ({ program_id: Number(p.program_id), start: p.start || null, end: p.end || null })) })

// D386 (2) HRS.2: the regular hours and special ones by date (winter, Ramadan ...); one save for the whole page
export default function Hours() {
  const q = useQuery({ queryKey: ['institution-hours'], queryFn: () => api.get('/institution-hours').then(r => r.data.data) })
  const programs = useQuery({ queryKey: ['programs', 'all'], queryFn: () => api.get('/programs').then(r => r.data.data) })
  if (q.isLoading || programs.isLoading) return <Card><Loader /></Card>
  if (q.isError || programs.isError) return <ErrorState onRetry={() => { q.refetch(); programs.refetch() }} />
  return <Editor saved={q.data} programs={programs.data} />
}

function Editor({ saved, programs }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [f, setF] = useState(() => ({ regular: open(saved.regular), special: saved.special.map(open) }))
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const special = (n, x) => setF(v => ({ ...v, special: v.special.map((s, i) => (i === n ? x : s)) }))
  const change = (list) => { setErrors({}); setF(v => ({ ...v, special: list(v.special) })) }   // the errors carry the place in the list
  const save = async (e) => {
    e.preventDefault(); setErrors({}); setBusy(true)
    try {
      const r = await api.put('/institution-hours', { regular: times(f.regular), special: f.special.map(x => ({ name: x.name, from: x.from, to: x.to, ...times(x) })) })
      qc.setQueryData(['institution-hours'], r.data.data)
      setF({ regular: open(r.data.data.regular), special: r.data.data.special.map(open) })
      for (const k of ['calendar', 'presence']) qc.invalidateQueries({ queryKey: [k] })
      useUiStore.getState().addToast(t('cal.saved'))
    } catch (err) { setErrors(Object.fromEntries(Object.entries(err.response?.data?.errors ?? {}).map(([k, m]) => [k, [m].flat().join(' ')]))) } finally { setBusy(false) }
  }
  return (
    <form className="flex flex-col gap-4" onSubmit={save} data-testid="hours-form">
      <p className="text-sm text-content-muted">{t('cal.hours.hint')}</p>
      <Card className="flex flex-col gap-3" data-write="1">
        <h2 className="flex flex-wrap items-center gap-2 font-semibold">{t('cal.hours.regular')}{!f.special.some(x => x.active) && <Now />}</h2>
        <Set x={f.regular} at="regular" errors={errors} programs={programs} onChange={x => setF(v => ({ ...v, regular: x }))} />
      </Card>
      {f.special.map((x, n) => (
        <Card key={x.key} className="flex flex-col gap-3" data-write="1" data-testid="hours-special">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="flex flex-wrap items-center gap-2 font-semibold">{x.name || t('cal.hours.special')}{x.active && <Now />}</h2>
            <Button variant="ghost" onClick={() => change(l => l.filter((_, i) => i !== n))}>{t('cal.hours.remove')}</Button>
          </div>
          <div className="grid gap-3 sm:grid-cols-3">
            <Input name="name" required maxLength={60} label={t('cal.hours.name')} value={x.name} onChange={e => special(n, { ...x, name: e.target.value })} error={errors[`special.${n}.name`]} />
            <Input name="from" type="date" required label={t('cal.hours.from')} value={x.from} onChange={e => special(n, { ...x, from: e.target.value })} error={errors[`special.${n}.from`]} />
            <Input name="to" type="date" required min={x.from || undefined} label={t('cal.hours.to')} value={x.to} onChange={e => special(n, { ...x, to: e.target.value })} error={errors[`special.${n}.to`]} />
          </div>
          <Set x={x} at={`special.${n}`} errors={errors} programs={programs} onChange={y => special(n, y)} />
          <p className="text-xs text-content-muted">{t('cal.hours.empty_hint')}</p>
        </Card>
      ))}
      <div className="flex flex-wrap gap-2" data-write="1">
        <Button variant="ghost" onClick={() => change(l => [...l, open()])}>{t('cal.hours.add')}</Button>
        <Button type="submit" loading={busy}>{t('cal.save')}</Button>
      </div>
    </form>
  )
}

function Now() {
  const { t } = useTranslation()
  return <span className="rounded-full bg-primary-soft px-2 py-0.5 text-xs font-medium text-primary-fg">{t('cal.hours.now')}</span>
}

function Set({ x, at, errors, programs, onChange }) {
  const { t } = useTranslation()
  const term = useTerms()
  const time = (label, value, error, put) => <Input type="time" ltr label={label} value={value} onChange={e => put(e.target.value)} error={error} />
  const row = (n, y) => onChange({ ...x, programs: x.programs.map((p, i) => (i === n ? y : p)) })
  return (
    <>
      {KINDS.map(k => (
        <fieldset key={k}>
          <legend className="mb-1 text-sm font-medium">{t(`cal.hours.${k}`)}</legend>
          <div className="grid grid-cols-2 gap-3">
            {['start', 'end'].map(edge => <div key={edge}>{time(t(`cal.hours.${edge}`), x[`${k}_${edge}`], errors[`${at}.${k}_${edge}`], v => onChange({ ...x, [`${k}_${edge}`]: v }))}</div>)}
          </div>
        </fieldset>
      ))}
      {x.programs.map((p, n) => (
        <div key={p.key} className="grid grid-cols-2 items-end gap-3 sm:grid-cols-4" data-testid="hours-class">
          <Select className="col-span-2 sm:col-span-1" label={term('program')} required value={p.program_id} onChange={e => row(n, { ...p, program_id: e.target.value })} error={errors[`${at}.programs.${n}.program_id`]}
            options={[{ value: '', label: t('cal.hours.pick') }, ...programs.map(o => ({ value: String(o.id), label: o.name }))]} />
          {['start', 'end'].map(edge => <div key={edge}>{time(t(`cal.hours.${edge}`), p[edge], errors[`${at}.programs.${n}.${edge}`], v => row(n, { ...p, [edge]: v }))}</div>)}
          <Button variant="ghost" onClick={() => onChange({ ...x, programs: x.programs.filter((_, i) => i !== n) })}>{t('cal.hours.remove')}</Button>
        </div>
      ))}
      <div><Button variant="ghost" onClick={() => onChange({ ...x, programs: [...x.programs, { key: ++key, program_id: '', start: '', end: '' }] })}>{t('cal.hours.add_class', { program: term('program') })}</Button></div>
    </>
  )
}
