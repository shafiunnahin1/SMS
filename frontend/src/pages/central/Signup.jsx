import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import api from '../../api/axios'
import { ensureCsrf } from '../../store/authStore'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import Button from '../../components/Button'
import { LandingSubmit } from '../../features/landing/LandingButton'
import { Input, PasswordInput, Select } from '../../components/FormField'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import Ltr from '../../components/bidi/Ltr'
import AuthFrame from '../auth/AuthFrame'
import { hostUrl } from '../../features/landing/hostUrl'

// D251 LND.2 /signup (central host): the principal registers the institution, gets a code on their mobile and enters it;
// the institution is then active at once on <slug>.<base domain> (D251 (2)), or waits for review where the server still asks for it
const SIGNUP_FIELDS = ['name', 'institution_type', 'slug', 'principal.name', 'principal.contact.value', 'principal.password', 'principal.password_confirmation']
const ALIASES = { password: 'principal.password', password_confirmation: 'principal.password_confirmation', value: 'principal.contact.value',
  channel: 'principal.contact.value', 'principal.contact': 'principal.contact.value', 'principal.contact.channel': 'principal.contact.value' }

// the same rules the server applies to a first admin's password (PolicyPassword: 10+, letters and digits, not the name / phone),
// checked here first so the applicant sees them in Bengali under the field
const PHONE = /^(\+?88)?01[3-9]\d{8}$/
function passwordProblem(v, name, phone, t) {
  if (v.length < 10) return t('lnd.f.pw_min')
  if (!/\p{L}/u.test(v) || !/\d/.test(v)) return t('lnd.f.pw_mix')
  const lower = v.toLowerCase(), digits = (phone ?? '').replace(/\D/g, '').replace(/^88/, '')
  if ((digits.length >= 4 && lower.includes(digits)) || ((name ?? '').trim().length >= 4 && lower.includes(name.trim().toLowerCase()))) return t('lnd.f.pw_personal')
  return null
}

const SENT_MS = 600

export default function Signup() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const platform = useQuery({ queryKey: ['public', 'platform'], queryFn: () => api.get('/public/platform').then(r => r.data.data) })
  const [pending, setPending] = useState(null)   // { institution_id, public_id, phone, slug }
  const [done, setDone] = useState(null)         // { status, slug }
  const { register, handleSubmit, setError, watch, formState: { errors, isSubmitting } } = useForm({ defaultValues: { institution_type: 'school' } })
  const [sent, setSent] = useState(false)        // D396: the server took the form; the button says so for a moment
  const code = useForm()
  // owner (2026-12-10): the server checks the password policy and the mobile number again under short keys (`password`, `value`);
  // those are shown under the matching field, and an error no field shows becomes a message, so a refusal is never silent
  const fieldErrors = (e, set, fields = SIGNUP_FIELDS) => {
    const errs = e.response?.data?.errors
    if (!errs) { useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error'); return }
    const unshown = []
    Object.entries(errs).forEach(([k, m]) => {
      const field = fields === SIGNUP_FIELDS ? (ALIASES[k] ?? k) : k
      if (fields.includes(field)) set(field, { message: m[0] }); else unshown.push(m[0])
    })
    if (unshown.length) useUiStore.getState().addToast(unshown[0], 'error')
  }
  const err = (path) => path.split('.').reduce((o, k) => o?.[k], errors)?.message

  if (platform.isPending) return <Loader type="page" />
  if (platform.isError) return <ErrorState onRetry={platform.refetch} />
  const domain = platform.data.base_domain
  const label = (x) => x.label[locale] ?? x.label.en

  // owner (2026-12-10): typed like an e-mail address - only the name part, the domain fixed after it, the full address below
  const slugField = register('slug', { required: t('auth.required'), pattern: { value: /^[a-z0-9]+(-[a-z0-9]+)*$/, message: t('lnd.f.slug_rule') } })
  const submit = async (v) => {
    try {
      await ensureCsrf()
      const body = { ...v, principal: { ...v.principal, contact: { channel: 'phone', value: v.principal.contact.value } } }
      const { data } = await api.post('/public/institutions', body)
      setSent(true)
      await new Promise(r => setTimeout(r, SENT_MS))
      setPending({ ...data.data, phone: v.principal.contact.value, slug: v.slug })
    } catch (e) { fieldErrors(e, setError) }
  }
  const verify = async (v) => {
    try {
      const { data } = await api.post(`/public/institutions/${pending.institution_id}/verify`, { public_id: pending.public_id, code: v.code })
      setDone({ status: data.data.status, slug: pending.slug })
    } catch (e) { fieldErrors(e, code.setError, ['code']) }
  }
  const resend = async () => {
    try {
      await api.post(`/public/institutions/${pending.institution_id}/verification`, { public_id: pending.public_id, contact: { channel: 'phone', value: pending.phone } })
      useUiStore.getState().addToast(t('learner.code_resent'))
    } catch (e) { fieldErrors(e, code.setError, ['code']) }
  }

  if (!platform.data.signup_open) {
    return (
      <AuthFrame title={t('lnd.signup_title')}>
        <p className="text-sm text-content-muted" data-testid="signup-closed">{t('central.signup_soon')}</p>
        <Link to="/" className="text-sm text-primary-fg">{t('common.back')}</Link>
      </AuthFrame>
    )
  }

  const address = done ? `${done.slug}.${domain}` : null
  return (
    <AuthFrame title={t('lnd.signup_title')}>
      {done ? (
        <div className="flex flex-col gap-3 text-sm" role="status" data-testid="signup-done">
          {done.status === 'consumed' ? (
            <>
              <p>{t('lnd.done')}</p>
              <p>{t('lnd.your_address')} <Ltr className="font-semibold">{address}</Ltr></p>
              <a href={hostUrl(address, '/login')} className="text-primary-fg" data-action="go-login">{t('learner.go_login')}</a>
            </>
          ) : <p>{t('lnd.waiting')}</p>}
        </div>
      ) : pending ? (
        <form onSubmit={code.handleSubmit(verify)} className="flex flex-col gap-4" noValidate data-testid="signup-verify">
          <p className="text-sm">{t('learner.code_sent', { phone: pending.phone })}</p>
          <Input label={t('learner.code')} ltr inputMode="numeric" autoComplete="one-time-code" error={code.formState.errors.code?.message}
            {...code.register('code', { required: t('auth.required') })} />
          <Button type="submit" loading={code.formState.isSubmitting} className="w-full">{t('learner.verify')}</Button>
          <Button type="button" variant="ghost" onClick={resend} data-action="resend">{t('learner.resend')}</Button>
        </form>
      ) : (
        <form onSubmit={handleSubmit(submit)} className="flex flex-col gap-4" noValidate data-testid="signup-form">
          <Input label={t('lnd.f.name')} error={err('name')} {...register('name', { required: t('auth.required') })} />
          <Select label={t('lnd.f.type')} error={err('institution_type')} options={platform.data.types.map(x => ({ value: x.key, label: label(x) }))}
            {...register('institution_type', { required: t('auth.required') })} />
          <Input label={t('lnd.f.slug')} ltr autoCapitalize="none" autoComplete="off" spellCheck={false} placeholder={t('lnd.f.slug_placeholder')} suffix={`.${domain}`} error={err('slug')}
            hint={watch('slug') ? <span data-testid="signup-address">{t('lnd.your_address')} <Ltr className="font-semibold text-content">{watch('slug')}.{domain}</Ltr></span> : t('lnd.f.slug_hint')}
            {...slugField} onChange={(e) => { e.target.value = e.target.value.toLowerCase().replace(/\s+/g, '-'); return slugField.onChange(e) }} />
          <Input label={t('lnd.f.principal')} autoComplete="name" error={err('principal.name')} {...register('principal.name', { required: t('auth.required') })} />
          <Input label={t('learner.phone')} ltr inputMode="tel" autoComplete="tel" placeholder="01XXXXXXXXX" error={err('principal.contact.value')}
            {...register('principal.contact.value', { required: t('auth.required'), validate: v => PHONE.test(v.replace(/[\s-]/g, '')) || t('lnd.f.phone_rule') })} />
          <PasswordInput label={t('learner.password')} autoComplete="new-password" hint={t('lnd.f.pw_hint')} error={err('principal.password')}
            {...register('principal.password', { required: t('auth.required'), validate: v => passwordProblem(v, watch('principal.name'), watch('principal.contact.value'), t) || true })} />
          <PasswordInput label={t('learner.password_again')} autoComplete="new-password" error={err('principal.password_confirmation')}
            {...register('principal.password_confirmation', { required: t('auth.required'), validate: v => v === watch('principal.password') || t('learner.password_mismatch') })} />
          <p className="text-xs text-content-muted">{t('lnd.core_hint')}</p>
          <LandingSubmit state={sent ? 'done' : isSubmitting ? 'busy' : 'idle'} idle={t('lnd.register')} busy={t('lnd.sending')} done={t('lnd.sent')} className="w-full mb-1" />
          <Link to="/" className="text-sm text-primary-fg text-center">{t('common.back')}</Link>
        </form>
      )}
    </AuthFrame>
  )
}
