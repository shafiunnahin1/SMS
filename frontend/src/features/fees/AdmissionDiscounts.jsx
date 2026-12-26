import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { Input, Select } from '../../components/FormField'
import Check from '../academic/Check'

const BASES = ['amount', 'percent']
const VALIDITIES = ['year', 'until', 'always']

// D275 ADF.4: the principal's discounts given with an admission (POST /students `waivers[]`), on the fees that complete the
// admission and on the monthly fee. A monthly discount carries its validity; the server computes every amount.
// `value` is { [categoryId]: { on, monthly, basis, value, validity, valid_until } }.
export default function AdmissionDiscounts({ value, onChange, errors = {} }) {
  const { t } = useTranslation()
  const cats = useQuery({ queryKey: ['fees/categories', {}], queryFn: () => api.get('/fees/categories').then(r => r.data.data) })
  const list = (cats.data ?? []).filter(c => c.completes_admission || c.frequency === 'monthly')
  if (!list.length) return null
  const row = (id) => value[id] ?? { on: false, basis: 'percent', value: '', validity: 'year', valid_until: '' }
  const set = (id, k, v) => onChange({ ...value, [id]: { ...row(id), [k]: v } })
  return (
    <fieldset className="sm:col-span-2 flex flex-col gap-2" data-testid="admission-discounts">
      <legend className="text-sm font-medium mb-1">{t('students.discounts')}</legend>
      <p className="text-xs text-content-muted">{t('students.discounts_hint')}</p>
      {list.map(c => {
        const r = row(c.id)
        return (
          <div key={c.id} className="flex flex-col gap-2 rounded-token p-2 [border:1px_solid_var(--line)]" data-category={c.id}>
            <Check label={t('students.discount_on', { name: c.name })} checked={r.on} onChange={e => onChange({ ...value, [c.id]: { ...r, on: e.target.checked, monthly: c.frequency === 'monthly' } })} />
            {r.on && <div className="grid gap-2 sm:grid-cols-4">
              <Select label={t('fees.waivers.basis')} value={r.basis} onChange={e => set(c.id, 'basis', e.target.value)} name={`basis-${c.id}`}
                options={BASES.map(b => ({ value: b, label: t(`fees.waivers.bases.${b}`) }))} />
              <Input label={t('fees.waivers.value')} ltr inputMode="decimal" value={r.value} onChange={e => set(c.id, 'value', e.target.value)} name={`value-${c.id}`} />
              {c.frequency === 'monthly' && <Select label={t('fees.waivers.validity')} value={r.validity} onChange={e => set(c.id, 'validity', e.target.value)} name={`validity-${c.id}`}
                options={VALIDITIES.map(v => ({ value: v, label: t(`fees.waivers.validities.${v}`) }))} />}
              {c.frequency === 'monthly' && r.validity === 'until' && <Input label={t('fees.waivers.valid_until')} type="date" ltr value={r.valid_until}
                onChange={e => set(c.id, 'valid_until', e.target.value)} name={`until-${c.id}`} />}
            </div>}
          </div>
        )
      })}
      {errors.waivers && <p className="text-xs text-red-600">{errors.waivers}</p>}
    </fieldset>
  )
}
