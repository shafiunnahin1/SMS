import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useForm } from 'react-hook-form'
import { Plus, Pencil, Layers } from 'lucide-react'
import { useLocale } from '../../../ui/I18nProvider'
import { useTerms } from '../../../hooks/useTerms'
import { fmtMoney } from '../../../i18n/format'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import List from '../../../ui/variants/List'
import Modal from '../../../ui/variants/Modal'
import { Input, Select } from '../../../components/FormField'
import Ltr from '../../../components/bidi/Ltr'
import { useCrud, clean } from '../../../features/academic/useCrud'
import Check from '../../../features/academic/Check'
import ClassAmounts from '../../../features/fees/ClassAmounts'
import ExamineeFees from '../../../features/fees/ExamineeFees'
import PastYearDues from '../../../features/fees/PastYearDues'

const FREQUENCIES = ['monthly', 'yearly', 'once']

// Step 4.4 /admin/fees/categories: the institution's fee heads. No delete in R1 (money points at them, D32); once money was
// collected the frequency is fixed (the API answers 422 in_use) - the field is disabled for such a head.
export default function FeeCategories() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const term = useTerms()
  const { list, save } = useCrud('fees/categories')
  const [editing, setEditing] = useState(null)
  const [perClass, setPerClass] = useState(null)   // D304 FCS.1
  const { register, handleSubmit, reset, setError, watch, formState: { errors, isSubmitting } } = useForm()
  const open = (row) => { reset(row?.id ? row : { frequency: 'monthly', applicable_to: 'all', completes_admission: false }); setEditing(row ?? {}) }
  // D275 ADF.4: only a one-time or yearly head can complete an admission (the API answers 422 completes_admission_frequency otherwise)
  const frequency = watch('frequency') ?? editing?.frequency
  const onSubmit = async (v) => {
    const f = v.frequency ?? editing.frequency
    if (await save(clean({ name: v.name, amount: v.amount, frequency: f, applicable_to: v.applicable_to, completes_admission: f !== 'monthly' && Boolean(v.completes_admission) }), editing?.id, setError)) setEditing(null)
  }
  const columns = [
    { key: 'name', label: t('fees.category'), primary: true, render: r => <span className="inline-flex flex-wrap items-center gap-2"><span dir="auto">{r.name}</span>
      {r.completes_admission && <span className="rounded-full bg-primary-soft text-primary-fg px-2 py-0.5 text-xs" data-testid="completes-admission">{t('fees.completes_admission')}</span>}</span> },
    { key: 'amount', label: t('fees.amount'), numeric: true, render: r => <Ltr>{fmtMoney(r.amount, locale)}</Ltr> },
    { key: 'frequency', label: t('fees.frequency'), render: r => t(`fees.frequencies.${r.frequency}`) },
    { key: 'applicable_to', label: t('fees.applies_to'), render: r => t(`fees.applies.${r.applicable_to}`, { unit: term('program') }) },
    { key: 'actions', label: t('common.actions'), action: true, render: r => (
      <span className="inline-flex gap-1">
        <Button write variant="ghost" onClick={() => open(r)} aria-label={`${t('common.edit')} ${r.name}`}><Pencil aria-hidden="true" className="h-4 w-4" /></Button>
        <Button variant="ghost" onClick={() => setPerClass(r)} aria-label={`${t('fees.class_amounts.title', { unit: term('program') })} ${r.name}`}><Layers aria-hidden="true" className="h-4 w-4" /></Button>
      </span>
    ) },
  ]
  return (
    <div>
      <PageHeader title={t('fees.categories_title')} actions={<Button onClick={() => open()}><Plus aria-hidden="true" className="h-4 w-4" />{t('fees.add_category')}</Button>} />
      <Card><List columns={columns} rows={list.data ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch} /></Card>
      <PastYearDues />
      <ExamineeFees />
      <Modal open={editing !== null} onClose={() => setEditing(null)} title={t(editing?.id ? 'fees.edit_category' : 'fees.add_category')}>
        <form onSubmit={handleSubmit(onSubmit)} className="grid gap-3 sm:grid-cols-2" noValidate>
          <Input label={t('fees.category')} error={errors.name?.message} {...register('name', { required: t('fees.category') })} />
          <Input label={t('fees.amount')} ltr inputMode="decimal" error={errors.amount?.message} {...register('amount', { required: t('fees.amount') })} />
          <Select label={t('fees.frequency')} disabled={Boolean(editing?.in_use)}
            error={errors.frequency?.message} options={FREQUENCIES.map(f => ({ value: f, label: t(`fees.frequencies.${f}`) }))} {...register('frequency')} />
          <Select label={t('fees.applies_to')} error={errors.applicable_to?.message}
            options={['all', 'program_specific'].map(a => ({ value: a, label: t(`fees.applies.${a}`, { unit: term('program') }) }))} {...register('applicable_to')} />
          {frequency !== 'monthly' && <div className="sm:col-span-2 flex flex-col gap-1">
            <Check label={t('fees.completes_admission')} {...register('completes_admission')} />
            <p className="text-xs text-content-muted">{t('fees.completes_admission_hint')}</p>
            {errors.completes_admission && <p className="text-xs text-red-600">{errors.completes_admission.message}</p>}
          </div>}
          {editing?.in_use && <p className="sm:col-span-2 text-sm text-content-muted">{t('fees.frequency_locked')}</p>}
          <p className="sm:col-span-2 text-sm text-content-muted">{t('fees.amount_hint')}</p>
          <div className="sm:col-span-2 flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setEditing(null)}>{t('common.cancel')}</Button>
            <Button type="submit" loading={isSubmitting}>{t('common.save')}</Button>
          </div>
        </form>
      </Modal>
      <Modal open={perClass !== null} onClose={() => setPerClass(null)} title={perClass ? `${t('fees.class_amounts.title', { unit: term('program') })}: ${perClass.name}` : ''}>
        {perClass && <ClassAmounts category={perClass} />}
      </Modal>
    </div>
  )
}
