import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import { useUiStore } from '../../store/uiStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { Input, Select, Textarea } from '../../components/FormField'
import { ErrorState } from '../../components/StateViews'
import { toFormData, multipart } from '../students/formData'
import PhotoField from '../photo/PhotoField'
import PushChoice from '../push/PushChoice'
import AlarmChoice from '../alarm/AlarmChoice'

const PUBLIC = ['qualification', 'bio', 'phone']
const errorOf = (e, t) => e?.response?.data?.message ?? t('common.error')

// D287 (3) / D292 PRF.1: own profile for teachers, staff and the admin. Photo, address, qualification and bio save at once;
// phone / email change only after the code sent to the NEW one; designation, joining date and employee ID are read only.
export default function OwnProfile() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const me = useQuery({ queryKey: ['own-profile'], queryFn: () => api.get('/profile').then(r => r.data.data) })
  const [form, setForm] = useState(null)
  const [broken, setBroken] = useState(null)   // D293: the avatar link that failed to load shows the blank avatar instead
  const saved = (d) => { qc.setQueryData(['own-profile'], d); useUiStore.getState().addToast(t('common.saved')) }
  const save = useMutation({ mutationFn: v => api.put('/profile', v).then(r => r.data.data), onSuccess: d => { setForm(null); saved(d) } })
  const photo = useMutation({ mutationFn: f => api.post('/profile', toFormData({ avatar: f }, 'put'), multipart).then(r => r.data.data), onSuccess: saved })
  const pub = useMutation({ mutationFn: fields => api.put('/profile', { public_fields: fields }).then(r => r.data.data), onSuccess: saved })

  if (me.isPending) return <Loader type="form" fields={6} />
  if (me.isError) return <ErrorState onRetry={me.refetch} />
  const p = me.data
  const val = form ?? { address: p.address ?? '', qualification: p.qualification ?? '', bio: p.bio ?? '' }
  const set = k => e => setForm({ ...val, [k]: e.target.value })
  const readOnly = [['prf.employee_id', p.employee_id], ['prf.designation', p.designation], ['prf.joining_date', p.joining_date]].filter(([, v]) => v)

  return (
    <div className="flex flex-col gap-4" data-testid="own-profile">
      <Card className="flex flex-col gap-4 sm:flex-row sm:items-start">
        <div className="flex flex-col items-center gap-2">
          {p.avatar_url && broken !== p.avatar_url
            ? <img src={p.avatar_url} alt={p.name} onError={() => setBroken(p.avatar_url)} className="h-24 w-24 rounded-full object-cover" />
            : <div className="h-24 w-24 rounded-full bg-surface-muted" aria-hidden="true" data-testid="blank-avatar" />}
          {/* D354 PHOTO.1: the photo is placed in the circle before it is saved; the saved one can be placed again */}
          <PhotoField preview={false} currentUrl={p.avatar_url && broken !== p.avatar_url ? p.avatar_url : null} onPicked={f => photo.mutate(f)} />
          {photo.isError && <p className="text-sm text-danger" role="alert">{errorOf(photo.error, t)}</p>}
        </div>
        <div className="flex-1">
          <p className="text-lg font-semibold" dir="auto">{p.name}</p>
          {readOnly.length > 0 && (
            <dl className="mt-2 grid gap-x-6 gap-y-1 sm:grid-cols-3">
              {readOnly.map(([k, v]) => <div key={k}><dt className="text-xs text-content-muted">{t(k)}</dt><dd dir="auto">{v}</dd></div>)}
            </dl>
          )}
          <p className="mt-2 text-xs text-content-muted">{t('prf.admin_only')}</p>
        </div>
      </Card>

      <Card>
        <form className="flex flex-col gap-3" data-testid="own-profile-form" onSubmit={e => { e.preventDefault(); save.mutate({ address: val.address || null, qualification: val.qualification || null, bio: val.bio || null }) }}>
          <Textarea label={t('prf.address')} value={val.address} onChange={set('address')} rows={2} maxLength={500} />
          <Textarea label={t('prf.qualification')} value={val.qualification} onChange={set('qualification')} rows={2} maxLength={1000} />
          <Textarea label={t('prf.bio')} hint={t('prf.bio_hint')} value={val.bio} onChange={set('bio')} rows={3} maxLength={2000} />
          {save.isError && <p className="text-sm text-danger" role="alert">{errorOf(save.error, t)}</p>}
          <div><Button type="submit" loading={save.isPending} disabled={!form} data-action="save">{t('common.save')}</Button></div>
        </form>
      </Card>

      <ContactCard p={p} />

      {p.public && (
        <Card data-testid="public-fields">
          <h2 className="font-semibold">{t('prf.public_title')}</h2>
          <p className="mb-2 text-sm text-content-muted">{p.public.listed ? t('prf.public_listed') : t('prf.public_not_listed')}</p>
          <div className="flex flex-col gap-2">
            {PUBLIC.map(k => (
              <label key={k} className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={p.public.fields.includes(k)} disabled={pub.isPending} data-field={k}
                  onChange={e => pub.mutate(e.target.checked ? [...p.public.fields, k] : p.public.fields.filter(x => x !== k))} />
                {t(`prf.show_${k}`)}
              </label>
            ))}
          </div>
          <p className="mt-2 text-xs text-content-muted">{t('prf.public_always')}</p>
        </Card>
      )}
      <PushChoice />
      <AlarmChoice />
    </div>
  )
}

function ContactCard({ p }) {
  const { t } = useTranslation()
  const [kind, setKind] = useState('phone')
  const [value, setValue] = useState('')
  const [otp, setOtp] = useState('')
  const [sent, setSent] = useState(null)
  const request = useMutation({ mutationFn: () => api.post('/profile/contact', { kind, value }).then(r => r.data.data), onSuccess: setSent })
  const verify = useMutation({
    mutationFn: () => api.post('/profile/contact/verify', { otp }).then(r => r.data.data),
    // a changed login phone / email signs out everywhere: sign in again with the new one
    onSuccess: () => { useUiStore.getState().addToast(t('prf.contact_changed')); useAuthStore.getState().clearAuth() },
  })
  return (
    <Card data-testid="contact-card">
      <h2 className="font-semibold">{t('prf.contact_title')}</h2>
      <dl className="my-2 grid gap-x-6 gap-y-1 sm:grid-cols-2">
        <div><dt className="text-xs text-content-muted">{t('prf.phone')}</dt><dd><Ltr>{p.phone ?? '—'}</Ltr></dd></div>
        <div><dt className="text-xs text-content-muted">{t('prf.email')}</dt><dd><Ltr>{p.email ?? '—'}</Ltr></dd></div>
      </dl>
      {!sent ? (
        <form className="grid gap-3 sm:grid-cols-3 sm:items-end" onSubmit={e => { e.preventDefault(); request.mutate() }}>
          <Select aria-label={t('prf.change_what')} value={kind} onChange={e => setKind(e.target.value)} data-testid="contact-kind"
            options={[{ value: 'phone', label: t('prf.phone') }, { value: 'email', label: t('prf.email') }]} />
          <Input label={kind === 'phone' ? t('prf.new_phone') : t('prf.new_email')} value={value} onChange={e => setValue(e.target.value)} ltr required maxLength={100}
            type={kind === 'email' ? 'email' : 'tel'} />
          <div><Button type="submit" loading={request.isPending} data-action="send-code">{t('prf.send_code')}</Button></div>
          {request.isError && <p className="text-sm text-danger sm:col-span-3" role="alert">{errorOf(request.error, t)}</p>}
          <p className="text-xs text-content-muted sm:col-span-3">{t('prf.contact_hint')}</p>
        </form>
      ) : (
        <form className="grid gap-3 sm:grid-cols-3 sm:items-end" onSubmit={e => { e.preventDefault(); verify.mutate() }}>
          <p className="text-sm sm:col-span-3">{t('prf.code_sent', { to: sent.sent_to })}</p>
          <Input label={t('prf.code')} value={otp} onChange={e => setOtp(e.target.value)} ltr required maxLength={12} inputMode="numeric" autoComplete="one-time-code" />
          <div className="flex gap-2">
            <Button type="submit" loading={verify.isPending} data-action="verify">{t('prf.confirm')}</Button>
            <Button type="button" variant="ghost" onClick={() => { setSent(null); setOtp('') }}>{t('common.cancel')}</Button>
          </div>
          {verify.isError && <p className="text-sm text-danger sm:col-span-3" role="alert">{errorOf(verify.error, t)}</p>}
        </form>
      )}
    </Card>
  )
}
