import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import DirIcon from '../../components/DirIcon'

const STEPS = ['ask', 'practice', 'together', 'potential']
const COMMUNITY = [['leaders', '/founders'], ['former', '/former-staff'], ['achievers', '/achievers'], ['families', '/testimonials']]
const safeUrl = (u) => (/^https?:\/\//i.test(u || '') ? u : null)

// D327 WEBD.4: the "discover" public home page after the owner's fourth sample - numbered sections: a hero, "start here" cards to
// admission, notices, teachers and parent comments, four everyday-learning steps, a picture slider (the hero and teachers who agreed to
// be shown, D286), "find and follow" cards from the institution's own contact (Facebook page, address with its map link, phone), the
// community pages and a closing call to action. Texts and pictures come from the institution's own data; a section or card without data
// is hidden; no map iframe or outside CDN (D326, D327); colours from the theme.
export default function DiscoverHome({ site }) {
  const { t } = useTranslation()
  const s = site.settings
  const c = s.contact ?? {}
  const teachers = useQuery({ queryKey: ['public', 'teachers'], retry: false, queryFn: () => api.get('/public/teachers').then(r => r.data.data) })
  const slides = [
    ...(s.hero_url ? [{ key: 'hero', url: s.hero_url, title: site.name, note: t('site_discover.slide_place') }] : []),
    ...(teachers.data ?? []).filter(p => p.photo_url).slice(0, 6).map(p => ({ key: `t${p.id}`, url: p.photo_url, title: p.name, note: p.designation || t('site_discover.slide_teacher') })),
  ]
  const [slide, setSlide] = useState(0)
  const cur = slides[Math.min(slide, Math.max(slides.length - 1, 0))]
  const go = (d) => setSlide(n => (n + d + slides.length) % slides.length)
  const start = [...(s.admission_open ? [['/admission', 'admission']] : []), ['/notices', 'notices'], ['/teachers', 'teachers'], ['/testimonials', 'voices']]
  const facebook = safeUrl(c.facebook_url), map = safeUrl(c.map_url)
  const label = (n, text) => <p className="text-xs font-semibold uppercase tracking-widest text-primary-fg">{String(n).padStart(2, '0')} / {text}</p>
  return (
    <div className="flex flex-col gap-14" data-testid="discover-home">
      <section className="flex flex-col gap-6" data-testid="discover-hero">
        <div className="flex flex-col gap-4">
          {label(1, t('site_discover.eyebrow'))}
          <h1 className="max-w-4xl text-4xl font-bold leading-tight sm:text-6xl" dir="auto">{s.headline || t('site_discover.headline')}</h1>
          <p className="max-w-2xl text-lg text-content-muted" dir="auto">{s.tagline || t('site_discover.tagline', { name: site.name })}</p>
          <div className="flex flex-wrap gap-3">
            {s.admission_open && <Link to="/admission" className="inline-flex h-11 items-center gap-2 rounded-full bg-primary px-6 font-semibold text-on-primary" data-testid="discover-apply">{t('public_site.apply')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
            <a href="#discover-start" className="inline-flex h-11 items-center gap-2 rounded-full border border-line bg-surface px-6 font-semibold">{t('site_discover.explore')}</a>
          </div>
        </div>
        <figure className="relative overflow-hidden rounded-token bg-primary-soft shadow-card">
          {s.hero_url ? <img src={s.hero_url} alt="" className="h-64 w-full object-cover sm:h-[30rem]" />
            : <div className="flex h-64 items-center justify-center text-6xl text-primary-fg sm:h-[30rem]" aria-hidden="true">✳</div>}
          <figcaption className="absolute bottom-4 start-4 rounded-token bg-surface px-4 py-2 text-sm shadow-card" dir="auto">{site.name}{c.address ? ` · ${c.address}` : ''}</figcaption>
        </figure>
      </section>

      <section id="discover-start" className="flex flex-col gap-5" data-testid="discover-start">
        {label(2, t('site_discover.start_eyebrow'))}
        <h2 className="text-2xl font-bold sm:text-3xl">{t('site_discover.start_title')}</h2>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {start.map(([to, k], n) => (
            <Link key={to} to={to} className="site-card flex flex-col gap-2 rounded-token border border-line bg-surface p-5 shadow-card">
              <span className="text-xs font-semibold text-content-muted">{String(n + 1).padStart(2, '0')}</span>
              <h3 className="text-lg font-semibold">{t(`site_discover.start.${k}`)}</h3>
              <p className="flex-1 text-sm text-content-muted">{t(`site_discover.start.${k}_text`)}</p>
              <span className="inline-flex items-center gap-1 text-sm font-semibold text-primary-fg">{t(`site_discover.start.${k}_go`)} <DirIcon icon="next" className="h-4 w-4" /></span>
            </Link>
          ))}
        </div>
      </section>

      <section className="flex flex-col gap-5 rounded-token bg-surface-muted p-6 sm:p-8" data-testid="discover-steps">
        {label(3, t('site_discover.steps_eyebrow'))}
        <h2 className="text-2xl font-bold sm:text-3xl">{t('site_discover.steps_title')}</h2>
        <ol className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {STEPS.map((k, n) => (
            <li key={k} className="flex flex-col gap-1 border-t-2 border-primary pt-3">
              <span className="text-sm font-semibold text-primary-fg">{String(n + 1).padStart(2, '0')}</span>
              <h3 className="font-semibold">{t(`site_discover.steps.${k}`)}</h3>
              <p className="text-sm text-content-muted">{t(`site_discover.steps.${k}_text`)}</p>
            </li>
          ))}
        </ol>
      </section>

      {cur && (
        <section className="flex flex-col gap-5" data-testid="discover-gallery">
          <div className="flex flex-wrap items-end justify-between gap-3">
            <div>{label(4, t('site_discover.gallery_eyebrow'))}<h2 className="text-2xl font-bold sm:text-3xl">{t('site_discover.gallery_title')}</h2></div>
            {slides.length > 1 && (
              <div className="flex gap-2">
                <button type="button" onClick={() => go(-1)} className="h-10 w-10 rounded-full border border-line bg-surface" aria-label={t('site_discover.previous')}><DirIcon icon="prev" className="mx-auto h-4 w-4" /></button>
                <button type="button" onClick={() => go(1)} className="h-10 w-10 rounded-full border border-line bg-surface" aria-label={t('site_discover.next')}><DirIcon icon="next" className="mx-auto h-4 w-4" /></button>
              </div>
            )}
          </div>
          <figure className="overflow-hidden rounded-token border border-line bg-surface shadow-card">
            <img src={cur.url} alt={cur.title} className="h-72 w-full object-cover sm:h-96" />
            <figcaption className="flex flex-wrap justify-between gap-2 p-4"><span className="font-semibold" dir="auto">{cur.title}</span><span className="text-sm text-content-muted" dir="auto">{cur.note}</span></figcaption>
          </figure>
        </section>
      )}

      {(facebook || c.address || map || c.phone) && (
        <section className="flex flex-col gap-5" data-testid="discover-follow">
          {label(5, t('site_discover.follow_eyebrow'))}
          <h2 className="text-2xl font-bold sm:text-3xl">{t('site_discover.follow_title')}</h2>
          <div className="grid gap-4 md:grid-cols-2">
            {facebook && (
              <a href={facebook} target="_blank" rel="noopener noreferrer" className="site-card flex flex-col gap-2 rounded-token bg-primary p-6 text-on-primary" data-testid="discover-facebook">
                <span className="text-xs font-semibold uppercase tracking-widest opacity-80">Facebook</span>
                <span className="text-xl font-semibold">{t('site_discover.facebook_title')}</span>
                <span className="opacity-90">{t('site_discover.facebook_text', { name: site.name })}</span>
                <span className="mt-2 inline-flex items-center gap-1 font-semibold">{t('site_discover.facebook_go')} <DirIcon icon="next" className="h-4 w-4" /></span>
              </a>
            )}
            {(c.address || map || c.phone) && (
              <div className="flex flex-col gap-2 rounded-token border border-line bg-surface p-6 shadow-card" data-testid="discover-location">
                <span className="text-xs font-semibold uppercase tracking-widest text-content-muted">{t('site_discover.location_eyebrow')}</span>
                <span className="text-xl font-semibold">{t('site_discover.location_title')}</span>
                {c.address && <span className="text-content-muted" dir="auto">{c.address}</span>}
                {map && <a href={map} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 font-semibold text-primary-fg">{t('site_discover.map_go')} <DirIcon icon="next" className="h-4 w-4" /></a>}
                {c.phone && <a href={`tel:${c.phone}`} className="font-semibold" dir="ltr">{t('site_discover.phone')}: {c.phone}</a>}
              </div>
            )}
          </div>
        </section>
      )}

      <section className="flex flex-col gap-5" data-testid="discover-community">
        {label(6, t('site_discover.community_eyebrow'))}
        <h2 className="text-2xl font-bold sm:text-3xl">{t('site_discover.community_title')}</h2>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {COMMUNITY.map(([k, to], n) => (
            <Link key={k} to={to} className="site-card flex flex-col gap-1 rounded-token border border-line bg-surface-muted p-4">
              <span className="text-xs font-semibold uppercase tracking-widest text-content-muted">{String(n + 1).padStart(2, '0')}</span>
              <span className="flex items-center justify-between gap-2 font-semibold">{t(`site_discover.community.${k}`)} <DirIcon icon="next" className="h-4 w-4 shrink-0" /></span>
            </Link>
          ))}
        </div>
      </section>

      <section className="flex flex-col items-start gap-3 rounded-token bg-primary p-8 text-on-primary" data-testid="discover-cta">
        <p className="text-xs font-semibold uppercase tracking-widest opacity-80">07 / {t('site_discover.cta_eyebrow')}</p>
        <h2 className="text-2xl font-bold">{t('site_discover.cta_title')}</h2>
        <p>{t('site_discover.cta_text')}</p>
        {s.admission_open && <Link to="/admission" className="inline-flex h-11 items-center gap-2 rounded-full bg-surface px-6 font-semibold text-content">{t('site_discover.cta_button')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
      </section>
    </div>
  )
}
