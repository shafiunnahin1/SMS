import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { useForm } from 'react-hook-form'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import { ErrorState } from '../../../components/StateViews'
import { Input, Select } from '../../../components/FormField'
import { useUiStore } from '../../../store/uiStore'
import { useAuthStore } from '../../../store/authStore'
import InstitutionNameFields from '../../../features/brand/InstitutionNameFields'
import { useInstitutionStore } from '../../../store/institutionStore'
import LegalTextsCard from '../../../features/legal/LegalTextsCard'
import WebAddressCard from '../../../features/landing/WebAddressCard'

// /admin/settings/general (GET|PUT /admin/settings/general): fee proration, GPA, student portal, programs; D197 AAD.1 the dues block
export default function GeneralSettings() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['settings', 'general'], queryFn: () => api.get('/admin/settings/general').then(r => r.data.data) })
  const hasReceiptPage = q.data?.fees?.receipt_page !== undefined   // D324 FEE.4: the receipt's QR page on / off (the server always reports it)
  const { register, handleSubmit, reset, watch, setError, formState: { errors, isSubmitting } } = useForm()
  useEffect(() => {
    if (q.data) reset({ ...q.data, name: q.data.name ?? '', name_en: q.data.name_en ?? '', name_ar: q.data.name_ar ?? '', fee_proration: q.data.fee_proration, mode: q.data.fees.block_threshold.mode, value: q.data.fees.block_threshold.value ?? '',
      block_admit_card: q.data.fees.block_admit_card, block_result: q.data.fees.block_result, receipt_page: q.data.fees.receipt_page !== false, receipt_footer: q.data.fees.receipt_footer ?? '', receipt_footer_en: q.data.fees.receipt_footer_en ?? '', block_message: q.data.fees.block_message ?? '',
      location_union: q.data.location?.union ?? '', location_upazila: q.data.location?.upazila ?? '', location_district: q.data.location?.district ?? '',
      contact_address_bn: q.data.contact?.address_bn ?? '', contact_address_en: q.data.contact?.address_en ?? '', contact_email: q.data.contact?.email ?? '',
      contact_phone0: q.data.contact?.phones?.[0] ?? '', contact_phone1: q.data.contact?.phones?.[1] ?? '', contact_phone2: q.data.contact?.phones?.[2] ?? '' })
  }, [q.data, reset])
  const canRename = useAuthStore(s => s.user?.role) === 'admin'   // CONT.1: a person who works here by a tick saves the rest of the page
  const mode = watch('mode')
  const onSubmit = async (v) => {
    try {
      await api.put('/admin/settings/general', { ...(canRename && q.data.name !== undefined ? { name: v.name.trim(), name_en: v.name_en?.trim() || null, ...(q.data.alt_name_locale === 'ar' ? { name_ar: v.name_ar?.trim() || null } : {}) } : {}), fee_proration: v.fee_proration, use_gpa: Boolean(v.use_gpa), student_portal: Boolean(v.student_portal), use_programs: Boolean(v.use_programs), roll_scope: v.roll_scope || 'section',
        fees: { block_admit_card: Boolean(v.block_admit_card), block_result: Boolean(v.block_result), block_threshold: { mode: v.mode, value: v.mode === 'any' ? null : String(v.value) }, block_message: v.block_message || null, ...(hasReceiptPage ? { receipt_page: Boolean(v.receipt_page), receipt_footer: v.receipt_footer?.trim() || null, receipt_footer_en: v.receipt_footer_en?.trim() || null } : {}) },
        location: { union: v.location_union?.trim() || null, upazila: v.location_upazila?.trim() || null, district: v.location_district?.trim() || null },
        contact: { address_bn: v.contact_address_bn?.trim() || null, address_en: v.contact_address_en?.trim() || null, email: v.contact_email?.trim() || null,   // D328 CONT.1
          phones: [v.contact_phone0, v.contact_phone1, v.contact_phone2].map(x => x?.trim()).filter(Boolean) } })
      useUiStore.getState().addToast(t('common.saved'))
      useAuthStore.getState().updateUser({ institution_location: { union: v.location_union?.trim() || null, upazila: v.location_upazila?.trim() || null, district: v.location_district?.trim() || null } })   // the admission form reads it
      qc.invalidateQueries({ queryKey: ['settings', 'general'] })
      if (canRename) { useInstitutionStore.getState().loadBootstrap(); qc.invalidateQueries({ queryKey: ['public-site'] }) }   // the header, the tab and the papers follow at once
    } catch (e) { Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => setError(f.replace('fees.block_threshold.', '').replace(/^contact\.phones\.(\d)$/, 'contact_phone$1').replace('contact.', 'contact_'), { message: m[0] })) }
  }
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const box = (name, label) => <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="h-4 w-4 accent-[var(--color-primary)]" {...register(name)} />{label}</label>
  return (
    <div className="flex flex-col gap-4">
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4" noValidate>
      <PageHeader title={t('general_settings.title')} />
      <InstitutionNameFields register={register} errors={errors} data={q.data} canRename={canRename} />
      <WebAddressCard />
      <Card className="grid gap-3 sm:grid-cols-2">
        <Select label={t('general_settings.fee_proration')} options={['none', 'half_after_15'].map(x => ({ value: x, label: t(`general_settings.proration.${x}`) }))} {...register('fee_proration')} />
        <div className="flex flex-col gap-1">   {/* D296 GRP.5 */}
          <Select label={t('general_settings.roll_scope')} options={['section', 'group'].map(x => ({ value: x, label: t(`general_settings.roll_scopes.${x}`) }))} {...register('roll_scope')} />
          <p className="text-xs text-content-muted">{t('general_settings.roll_scope_hint')}</p>
        </div>
        <div className="grid gap-2">{box('use_gpa', t('general_settings.use_gpa'))}{box('student_portal', t('general_settings.student_portal'))}{box('use_programs', t('general_settings.use_programs'))}</div>
      </Card>
      <Card className="grid gap-3 sm:grid-cols-2" data-testid="student-area-settings">   {/* owner 2026-12-13 (SF.2) */}
        <h2 className="font-semibold sm:col-span-2">{t('sf.location_title')}</h2>
        <p className="text-sm text-content-muted sm:col-span-2">{t('sf.location_hint')}</p>
        <Input label={t('saf.addr.union')} {...register('location_union')} />
        <Input label={t('saf.addr.upazila')} {...register('location_upazila')} />
        <Input label={t('saf.addr.district')} {...register('location_district')} />
      </Card>
      <Card className="grid gap-3 sm:grid-cols-2" data-testid="institution-contact">   {/* D328 CONT.1 */}
        <h2 className="font-semibold sm:col-span-2">{t('general_settings.contact_title')}</h2>
        <p className="text-sm text-content-muted sm:col-span-2">{t('general_settings.contact_hint')}</p>
        <Input label={t('general_settings.address_bn')} error={errors.contact_address_bn?.message} {...register('contact_address_bn')} />
        <Input label={t('general_settings.address_en')} error={errors.contact_address_en?.message} {...register('contact_address_en')} />
        {[0, 1, 2].map(n => <Input key={n} ltr inputMode="tel" label={t('general_settings.phone_n', { n: n + 1 })} error={errors[`contact_phone${n}`]?.message} {...register(`contact_phone${n}`)} />)}
        <Input ltr type="email" label={t('general_settings.email')} error={errors.contact_email?.message} {...register('contact_email')} />
      </Card>
      <Card className="grid gap-3 sm:grid-cols-2" data-testid="due-block-settings">
        <h2 className="font-semibold sm:col-span-2">{t('due_block.settings_title')}</h2>
        <p className="text-sm text-content-muted sm:col-span-2">{t('due_block.settings_hint')}</p>
        {box('block_admit_card', t('due_block.block_admit_card'))}
        {box('block_result', t('due_block.block_result'))}
        {hasReceiptPage && box('receipt_page', t('fees.receipt_view.page_setting'))}
        {hasReceiptPage && <Input className="sm:col-span-2" maxLength={200} label={t('fees.receipt_view.footer_setting')} error={errors['fees.receipt_footer']?.message} {...register('receipt_footer')} />}
        {hasReceiptPage && <Input className="sm:col-span-2" maxLength={200} label={t('fees.receipt_view.footer_en_setting')} error={errors['fees.receipt_footer_en']?.message} {...register('receipt_footer_en')} />}   {/* D328 RCT.5 */}
        <Select label={t('due_block.mode')} options={['amount', 'months', 'any'].map(x => ({ value: x, label: t(`due_block.modes.${x}`) }))} {...register('mode')} />
        {mode !== 'any' && <Input ltr inputMode="decimal" label={t(mode === 'months' ? 'due_block.months_value' : 'due_block.amount_value')} error={errors.value?.message} {...register('value')} />}
        <Input className="sm:col-span-2" label={t('due_block.message')} hint={t('due_block.message_hint')} {...register('block_message')} />
      </Card>
      <div className="flex justify-end"><Button type="submit" loading={isSubmitting}>{t('common.save')}</Button></div>
    </form>
    {canRename && <LegalTextsCard />}   {/* D379 LGL.1: the real admin only */}
    </div>
  )
}
