import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import { useLocale } from '../../ui/I18nProvider'
import { fmtMoney } from '../../i18n/format'
import { useUiStore } from '../../store/uiStore'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import { useYears } from '../academic/useYears'

// D304 FCS.1: a fee head's amount per class; tick several classes and give them one amount. 0 = not for that class.
// D324 FEE.1: the amount may be for everyone, boys only or girls only; no separate amount = boys and girls pay the everyone amount.
export default function ClassAmounts({ category }) {
  const { t } = useTranslation()
  const term = useTerms()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const years = useYears()
  const [yearId, setYearId] = useState('0')
  const [picked, setPicked] = useState({})
  const [amount, setAmount] = useState('')
  const [gender, setGender] = useState('all')
  const [busy, setBusy] = useState(false)
  const key = ['class-amounts', category.id, yearId]
  const q = useQuery({ queryKey: key, queryFn: () => api.get(`/fees/categories/${category.id}/class-amounts`, { params: { academic_year_id: yearId } }).then(r => r.data.data) })
  const ids = Object.keys(picked).filter(k => picked[k]).map(Number)
  const all = (on) => setPicked(Object.fromEntries((q.data?.classes ?? []).map(c => [c.program_id, on])))
  const save = async () => {
    setBusy(true)
    try {
      await api.put(`/fees/categories/${category.id}/class-amounts`, { academic_year_id: Number(yearId), program_ids: ids, amount, ...(gender === 'all' ? {} : { gender }) })
      useUiStore.getState().addToast(t('common.saved')); setPicked({}); setAmount('')
      qc.invalidateQueries({ queryKey: ['class-amounts', category.id] })
    } catch { /* the interceptor shows it */ } finally { setBusy(false) }
  }
  return (
    <div className="flex flex-col gap-3">
      <p className="text-sm text-content-muted">{t('fees.class_amounts.hint', { unit: term('program'), amount: fmtMoney(category.amount, locale) })}</p>
      <Select label={t('academic.years.year')} value={yearId} onChange={e => { setYearId(e.target.value); setPicked({}) }}
        options={[{ value: '0', label: t('fees.class_amounts.every_year') }, ...(years.data ?? []).map(y => ({ value: String(y.id), label: y.name }))]} />
      {q.isPending ? <Loader type="skeleton" rows={5} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : (
        <div className="flex flex-col gap-1">
          <div data-write="1" className="flex gap-2"><Button variant="ghost" onClick={() => all(true)}>{t('next_year.all')}</Button><Button variant="ghost" onClick={() => all(false)}>{t('next_year.none')}</Button></div>
          {q.data.classes.map(c => (
            <label key={c.program_id} className="flex items-center justify-between gap-2 h-row">
              <span className="flex items-center gap-2"><input type="checkbox" checked={Boolean(picked[c.program_id])} onChange={e => setPicked(p => ({ ...p, [c.program_id]: e.target.checked }))} />
                <span dir="auto">{c.name}</span></span>
              <span className="flex flex-col items-end text-sm" data-testid="class-amount">
                {c.amount === null ? <span className="text-content-muted">{t('fees.class_amounts.default')}</span> : <Ltr>{fmtMoney(c.amount, locale)}</Ltr>}
                {['male', 'female'].filter(g => c[`amount_${g}`] !== null && c[`amount_${g}`] !== undefined).map(g => (
                  <span key={g} className="text-xs text-content-muted" data-gender={g}>{t(`fees.class_amounts.g_${g}`)}: <Ltr>{fmtMoney(c[`amount_${g}`], locale)}</Ltr></span>))}
              </span>
            </label>))}
        </div>)}
      <div data-write="1" className="flex flex-wrap items-end gap-2">
        <Select label={t('fees.class_amounts.for_whom')} value={gender} onChange={e => setGender(e.target.value)} className="sm:w-40" data-testid="amount-gender"
          options={['all', 'male', 'female'].map(g => ({ value: g, label: t(`fees.class_amounts.g_${g}`) }))} />
        <Input label={t('fees.class_amounts.amount_for', { n: ids.length })} ltr inputMode="decimal" value={amount} onChange={e => setAmount(e.target.value)} className="sm:w-48" />
        <Button onClick={save} loading={busy} disabled={!ids.length || amount === ''}>{t('fees.class_amounts.apply')}</Button>
      </div>
    </div>
  )
}
