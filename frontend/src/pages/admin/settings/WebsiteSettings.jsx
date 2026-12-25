import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useForm } from 'react-hook-form'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import Ltr from '../../../components/bidi/Ltr'
import { ErrorState } from '../../../components/StateViews'
import { Input, Select, Textarea } from '../../../components/FormField'
import { useUiStore } from '../../../store/uiStore'
import { useInstitutionStore } from '../../../store/institutionStore'
import { useTerms } from '../../../hooks/useTerms'
import { usePageAccess } from '../../../features/admin-panel/usePageRole'
import InstitutionLogoCard from '../../../features/brand/InstitutionLogoCard'
import BrandIcons from '../../../features/brand/BrandIcons'
import SitePeopleAdmin, { SITE_TABS } from './SitePeopleAdmin'
import { mapPage, placeText } from '../../../features/public-site/mapPlace'
import { ExternalLink, Globe, ImagePlus, Image as ImageIcon, ClipboardList, Phone, Search, LayoutGrid } from 'lucide-react'

const CONTACT = ['phone', 'whatsapp', 'email', 'address', 'map_url', 'map_place', 'facebook_url']
// D364 WEBD.7: the glossy home's own figures and answers - fixed slots, an empty one is not shown
const SLOTS = { stats: [4, 'value', 'label'], float_cards: [2, 'value', 'label'], faq: [10, 'q', 'a'] }
const pad = (d) => ({ ...d, ...Object.fromEntries(Object.entries(SLOTS).map(([k, [n]]) => [k, Array.from({ length: n }, (_, i) => d[k]?.[i] ?? {})])) })
const SITE_CONTACT = ['whatsapp', 'facebook_url', 'map_url']   // D328 CONT.1: address, phone and email live in the general settings; map_place comes after its link (D371)

// D202 PUB.3 (docs/modules/public-website.md "Admin UI"): /admin/settings/website - switch the public site on or off, its texts
// (with a character count), hero image, contact, admission open/closed and its message, the Google preview (SEO), the new-application
// SMS, and a link to the site. Every text is plain text: what is typed is what visitors see.
// one titled block of the form: an icon, a short title and a helper line, then its fields
function Section({ icon: Icon, title, hint, id, children }) {
  return (
    <Card className="flex flex-col gap-4" aria-labelledby={id}>
      <div className="flex items-start gap-3">
        <span aria-hidden="true" className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-token bg-primary-soft text-primary-fg"><Icon className="h-5 w-5" /></span>
        <div className="min-w-0">
          <h2 id={id} className="font-semibold">{title}</h2>
          <p className="text-sm text-content-muted">{hint}</p>
        </div>
      </div>
      {children}
    </Card>
  )
}

function GeneralSettings() {
  const { t } = useTranslation()
  const term = useTerms()
  const qc = useQueryClient()
  const toast = (m) => useUiStore.getState().addToast(m)
  const q = useQuery({ queryKey: ['settings', 'website'], queryFn: () => api.get('/admin/settings/website').then(r => r.data.data) })
  const { register, handleSubmit, reset, watch, setError, formState: { errors, isSubmitting } } = useForm()
  const [uploading, setUploading] = useState(false)
  useEffect(() => { if (q.data) reset(pad(q.data)) }, [q.data, reset])
  const v = watch()
  const done = (data) => {
    qc.setQueryData(['settings', 'website'], data)
    qc.invalidateQueries({ queryKey: ['public-site'] })
    useInstitutionStore.setState(s => ({ settings: { ...s.settings, public_site: { enabled: Boolean(data.enabled) } } }))
  }
  const onSubmit = async (f) => {
    const text = (k) => f[k] || null
    try {
      const r = await api.put('/admin/settings/website', {
        enabled: Boolean(f.enabled), admission_open: Boolean(f.admission_open), show_programs: Boolean(f.show_programs), show_notices: Boolean(f.show_notices), alert_sms: Boolean(f.alert_sms), home_design: DESIGNS.includes(f.home_design) ? f.home_design : 'classic',
        headline: text('headline'), tagline: text('tagline'), about: text('about'), admission_message: text('admission_message'),
        contact: Object.fromEntries(CONTACT.map(k => [k, f.contact?.[k] || null])), seo: { title: f.seo?.title || null, description: f.seo?.description || null },
        office_hours: text('office_hours'),
        ...Object.fromEntries(Object.entries(SLOTS).map(([k, [, a, b]]) => [k, (f[k] ?? []).map(x => ({ [a]: x?.[a] || null, [b]: x?.[b] || null })).filter(x => x[a] || x[b])])),
      })
      done(r.data.data)
      toast(t('common.saved'))
    } catch (e) { Object.entries(e.response?.data?.errors ?? {}).forEach(([k, m]) => setError(k, { message: m[0] })) }
  }
  const upload = async (file) => {
    if (!file) return
    const body = new FormData(); body.append('hero', file)
    setUploading(true)
    try {
      const r = await api.post('/admin/settings/website/hero', body)
      done({ ...q.data, hero_url: r.data.data.hero_url })
      toast(t('website.hero_done'))
    } catch { /* the interceptor shows it */ } finally { setUploading(false) }
  }
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  // the label holds only the checkbox and its name (that is the field's name for screen readers); a helper line sits below it
  const box = (name, label, hint) => (
    <div className="flex flex-col gap-1 rounded-token p-3 text-sm [border:1px_solid_var(--line)]">
      <label className="flex cursor-pointer items-start gap-3 font-medium">
        <input type="checkbox" className="mt-0.5 h-5 w-5 shrink-0 accent-[var(--color-primary)]" aria-describedby={hint ? `ws-${name}-hint` : undefined} {...register(name)} />{label}
      </label>
      {hint && <div id={`ws-${name}-hint`} className="flex flex-col gap-1 ps-8">{hint}</div>}
    </div>
  )
  const count = (s, max) => t('website.chars', { n: (s ?? '').length, max })
  const seoTitle = v.seo?.title || v.headline || ''
  const seoDesc = (v.seo?.description || v.about || v.headline || '').slice(0, 160)
  const failed = Object.keys(errors).length > 0
  const place = placeText(v.contact?.map_place)
  return (
    <form onSubmit={handleSubmit(onSubmit)} className="mx-auto flex w-full max-w-4xl flex-col gap-4 min-w-0" noValidate data-testid="website-settings">
      <PageHeader title={t('website.title')} subtitle={t('website.subtitle')} actions={q.data.site_url && (
        <a href={q.data.site_url} target="_blank" rel="noopener noreferrer" className="inline-flex h-10 items-center gap-2 rounded-token px-3 text-sm font-medium bg-primary-soft text-primary-fg">
          <ExternalLink aria-hidden="true" className="h-4 w-4" />{t('website.view_site')}</a>)} />

      <Section id="ws-public" icon={Globe} title={t('website.sec_public')} hint={t('website.sec_public_hint')}>
        {box('enabled', t('website.enabled'), <>
          <span className="text-content-muted">{t('website.enabled_hint')}</span>
          {q.data.site_url && <span className="break-all text-content"><Ltr>{q.data.site_url}</Ltr></span>}
        </>)}
        <Select label={t('website.home_design')} hint={t('website.home_design_hint')} options={DESIGNS.map(v => ({ value: v, label: t(`website.home_designs.${v}`) }))} {...register('home_design')} data-testid="home-design" />
        <div className="grid gap-3 sm:grid-cols-2">{box('show_programs', t('website.show_programs', { programs: term('programs') }))}{box('show_notices', t('website.show_notices'))}</div>
      </Section>

      <Section id="ws-identity" icon={ImageIcon} title={t('website.sec_identity')} hint={t('website.sec_identity_hint')}>
        <div className="grid gap-3 md:grid-cols-2">
          <InstitutionLogoCard bare />
          <BrandIcons />
          <div className="flex flex-col gap-3 rounded-token p-3 [border:1px_solid_var(--line)]">
            <h3 className="text-sm font-medium">{t('website.hero')}</h3>
            {q.data.hero_url
              ? <img src={q.data.hero_url} alt="" className="aspect-[3/1] w-full rounded-token object-cover" data-testid="hero-img" />
              : <div className="flex aspect-[3/1] w-full flex-col items-center justify-center gap-1 rounded-token bg-surface-muted text-sm text-content-muted" data-testid="hero-empty">
                  <ImageIcon aria-hidden="true" className="h-6 w-6" />{t('website.hero_none')}</div>}
            <label data-write="1" className={`inline-flex w-fit cursor-pointer items-center gap-2 rounded-token px-3 h-10 text-sm font-medium bg-primary-soft text-primary-fg focus-within:ring-2 focus-within:ring-primary-fg ${uploading ? 'opacity-60' : ''}`}>
              <ImagePlus aria-hidden="true" className="h-4 w-4 shrink-0" />{t(uploading ? 'website.uploading' : q.data.hero_url ? 'website.hero_change' : 'website.hero_add')}
              <input type="file" className="sr-only" accept="image/png,image/jpeg,image/webp" disabled={uploading} onChange={e => upload(e.target.files?.[0])} data-testid="hero-input" />
            </label>
            <span className="text-xs text-content-muted">{t('website.hero_hint')}</span>
          </div>
        </div>
        <Input label={t('website.headline')} hint={count(v.headline, 150)} maxLength={150} error={errors.headline?.message} {...register('headline')} />
        <Input label={t('website.tagline')} hint={count(v.tagline, 200)} maxLength={200} error={errors.tagline?.message} {...register('tagline')} />
        <Textarea rows={6} label={t('website.about')} hint={`${count(v.about, 1500)} · ${t('website.about_hint')}`} maxLength={1500} error={errors.about?.message} {...register('about')} />
      </Section>

      <Section id="ws-admission" icon={ClipboardList} title={t('website.admission')} hint={t('website.sec_admission_hint')}>
        {box('admission_open', t('website.admission_open'))}
        <Input label={t('website.admission_message')} hint={count(v.admission_message, 300)} maxLength={300} error={errors.admission_message?.message} {...register('admission_message')} />
        {box('alert_sms', t('website.alert_sms'))}
      </Section>

      <Section id="ws-contact" icon={Phone} title={t('website.contact')} hint={t('website.sec_contact_hint')}>
        <div className="grid gap-4 sm:grid-cols-2">
          {SITE_CONTACT.map(k => <Input key={k} ltr label={t(`website.c_${k}`)} hint={k === 'facebook_url' ? t('website.c_facebook_url_hint') : undefined}
            placeholder={k.endsWith('_url') ? 'https://' : undefined} error={errors.contact?.[k]?.message} {...register(`contact.${k}`)} />)}
          <div className="flex flex-col gap-1">
            <Input dir="auto" maxLength={200} label={t('website.c_map_place')} hint={t('website.c_map_place_hint')} error={errors.contact?.map_place?.message} {...register('contact.map_place')} />
            {place && <a href={mapPage(place)} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-10 w-fit items-center gap-2 text-sm font-medium text-primary-fg" data-testid="map-place-look">
              <ExternalLink aria-hidden="true" className="h-4 w-4 shrink-0" />{t('website.map_place_look')}</a>}
          </div>
        </div>
      </Section>

      <Section id="ws-home" icon={LayoutGrid} title={t('website.sec_home')} hint={t('website.sec_home_hint')}>
        <fieldset className="flex flex-col gap-2" data-testid="ws-stats"><legend className="mb-1 text-sm font-medium">{t('website.stats')}</legend>
          {Array.from({ length: SLOTS.stats[0] }, (_, i) => (
            <div key={i} className="grid gap-2 sm:grid-cols-[10rem_1fr]">
              <Input label={t('website.stat_value', { n: i + 1 })} maxLength={20} error={errors.stats?.[i]?.value?.message} {...register(`stats.${i}.value`)} />
              <Input label={t('website.stat_label', { n: i + 1 })} maxLength={60} error={errors.stats?.[i]?.label?.message} {...register(`stats.${i}.label`)} />
            </div>))}
        </fieldset>
        <fieldset className="flex flex-col gap-2"><legend className="mb-1 text-sm font-medium">{t('website.float_cards')}</legend>
          {Array.from({ length: SLOTS.float_cards[0] }, (_, i) => (
            <div key={i} className="grid gap-2 sm:grid-cols-[10rem_1fr]">
              <Input label={t('website.float_value', { n: i + 1 })} maxLength={20} {...register(`float_cards.${i}.value`)} />
              <Input label={t('website.float_label', { n: i + 1 })} maxLength={60} {...register(`float_cards.${i}.label`)} />
            </div>))}
        </fieldset>
        <Input label={t('website.office_hours')} hint={count(v.office_hours, 120)} maxLength={120} error={errors.office_hours?.message} {...register('office_hours')} />
        <fieldset className="flex flex-col gap-2" data-testid="ws-faq"><legend className="mb-1 text-sm font-medium">{t('website.faq')}</legend>
          {Array.from({ length: SLOTS.faq[0] }, (_, i) => (i === 0 || v.faq?.[i - 1]?.q || v.faq?.[i]?.q) && (
            <div key={i} className="flex flex-col gap-2 rounded-token p-3 [border:1px_solid_var(--line)]">
              <Input label={t('website.faq_q', { n: i + 1 })} maxLength={200} {...register(`faq.${i}.q`)} />
              <Textarea rows={2} label={t('website.faq_a', { n: i + 1 })} maxLength={1000} {...register(`faq.${i}.a`)} />
            </div>))}
        </fieldset>
      </Section>

      <Section id="ws-seo" icon={Search} title={t('website.seo')} hint={t('website.sec_seo_hint')}>
        <Input label={t('website.seo_title')} hint={count(v.seo?.title, 70)} maxLength={70} error={errors.seo?.title?.message} {...register('seo.title')} />
        <Textarea rows={2} label={t('website.seo_description')} hint={count(v.seo?.description, 160)} maxLength={160} error={errors.seo?.description?.message} {...register('seo.description')} />
        <div className="flex flex-col gap-1 rounded-token bg-surface-muted p-4" data-testid="seo-preview">
          <p className="text-xs font-medium text-content-muted">{t('website.seo_preview')}</p>
          <div className="flex min-w-0 flex-col gap-1 rounded-token bg-surface p-3 shadow-card">
            <p className="truncate text-xs text-content-muted"><Ltr>{q.data.site_url}</Ltr></p>
            <p className="text-lg leading-snug text-primary-fg break-words" dir="auto">{seoTitle}</p>
            <p className="text-sm text-content-muted break-words" dir="auto">{seoDesc}</p>
          </div>
        </div>
      </Section>

      <Card className="flex flex-wrap items-center justify-between gap-3">
        <p className={`min-w-0 flex-1 text-sm ${failed ? 'text-red-600' : 'text-content-muted'}`} role={failed ? 'alert' : undefined}>
          {t(failed ? 'website.save_error' : 'website.save_hint')}</p>
        <Button type="submit" loading={isSubmitting}>{t('common.save')}</Button>
      </Card>
    </form>
  )
}

// D286 (5) WEB.3: the website page has tabs - the general settings above, then the people shown on the site
const DESIGNS = ['classic', 'modern', 'campus', 'atlas', 'discover', 'glossy', 'bright']   // D326 WEBD.1, D327 WEBD.2-6

export default function WebsiteSettings() {
  const { t } = useTranslation()
  const [tab, setTab] = useState('general')
  // D353 (3): the achievers are a page of their own on the access page (/admin/achievers); their tab here needs that tick
  const here = usePageAccess()
  const achievers = usePageAccess('achievers')
  const tabs = ['general', ...SITE_TABS.filter(k => k !== 'achievers' || !here || achievers)]
  return (
    <div className="mx-auto flex w-full max-w-4xl flex-col gap-4 min-w-0">
      <div role="tablist" aria-label={t('site_admin.tabs')} className="flex flex-wrap gap-1">
        {tabs.map(k => (
          <button key={k} type="button" role="tab" aria-selected={tab === k} onClick={() => setTab(k)}
            className={`px-3 h-9 rounded-token text-sm ${tab === k ? 'bg-primary text-on-primary' : 'bg-surface [border:1px_solid_var(--line)] hover:bg-surface-muted'}`}>
            {t(`site_admin.tab_${k}`)}
          </button>
        ))}
      </div>
      {tab === 'general' ? <GeneralSettings /> : <SitePeopleAdmin tab={tab} />}
    </div>
  )
}
