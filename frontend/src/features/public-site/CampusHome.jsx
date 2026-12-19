import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import DirIcon from '../../components/DirIcon'

const STEPS = ['curiosity', 'practice', 'confidence', 'potential']
const PEOPLE = [['teachers', '/teachers'], ['founders', '/founders'], ['achievers', '/achievers'], ['former', '/former-staff']]

// D327 WEBD.2: the "campus" public home page after the owner's second sample - a bright editorial layout: hero beside the picture in a
// curved frame, an introduction, a four-step learning journey, useful links, the latest notices on a dark band, a gallery (the hero and
// teachers who agreed to be shown, D286), links to the people pages, one approved parent comment and a closing call to action. Texts and
// pictures come from the institution's own data; a section without data is hidden; colours from the theme; no outside CDN (D326).
export default function CampusHome({ site }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const s = site.settings
  const teachers = useQuery({ queryKey: ['public', 'teachers'], retry: false, queryFn: () => api.get('/public/teachers').then(r => r.data.data) })
  const voices = useQuery({ queryKey: ['public', 'testimonials'], retry: false, queryFn: () => api.get('/public/testimonials').then(r => r.data.data) })
  const gallery = [
    ...(s.hero_url ? [{ key: 'hero', url: s.hero_url, title: site.name }] : []),
    ...(teachers.data ?? []).filter(p => p.photo_url).slice(0, 5).map(p => ({ key: `t${p.id}`, url: p.photo_url, title: p.name, note: p.designation || t('site_campus.gallery_teacher') })),
  ]
  const voice = (voices.data ?? [])[0]
  const links = [
    ...(s.admission_open ? [['/admission', 'admission']] : []),
    ['/notices', 'notices'], ['/teachers', 'teachers'],
  ]
  const head = (eyebrow, title) => (
    <div>
      <p className="text-sm font-semibold uppercase tracking-wide text-primary-fg">{eyebrow}</p>
      <h2 className="text-2xl font-bold sm:text-3xl">{title}</h2>
    </div>
  )
  return (
    <div className="flex flex-col gap-14" data-testid="campus-home">
      <section className="grid items-center gap-8 lg:grid-cols-2" data-testid="campus-hero">
        <div className="flex flex-col gap-4">
          <p className="text-sm font-semibold uppercase tracking-wide text-primary-fg">{t('site_campus.eyebrow')}</p>
          <h1 className="text-3xl font-bold leading-tight sm:text-5xl" dir="auto">{s.headline || t('site_campus.headline')}</h1>
          <p className="text-lg text-content-muted" dir="auto">{s.tagline || t('site_campus.tagline', { name: site.name })}</p>
          <div className="flex flex-wrap gap-3">
            {s.admission_open && <Link to="/admission" className="inline-flex h-11 items-center gap-2 rounded-full bg-primary px-6 font-semibold text-on-primary" data-testid="campus-apply">{t('public_site.apply')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
            <Link to="/teachers" className="inline-flex h-11 items-center gap-2 rounded-full border border-line bg-surface px-6 font-semibold">{t('site_campus.teachers')}</Link>
          </div>
        </div>
        <div className="site-campus-frame overflow-hidden bg-primary-soft shadow-card">
          {s.hero_url ? <img src={s.hero_url} alt="" className="h-72 w-full object-cover sm:h-[26rem]" />
            : <div className="flex h-72 items-center justify-center text-6xl text-primary-fg sm:h-[26rem]" aria-hidden="true">✳</div>}
        </div>
      </section>

      <section className="grid gap-6 rounded-token bg-surface p-6 shadow-card md:grid-cols-3" data-testid="campus-intro">
        {head(t('site_campus.intro_eyebrow'), t('site_campus.intro_title'))}
        <div className="flex flex-col gap-3 text-content-muted md:col-span-2" dir="auto">
          {(s.about || t('site_campus.intro_text')).split(/\n\s*\n/).map((p, n) => <p key={n} className="whitespace-pre-line">{p}</p>)}
        </div>
      </section>

      <section className="flex flex-col gap-5" data-testid="campus-journey">
        {head(t('site_campus.journey_eyebrow'), t('site_campus.journey_title'))}
        <ol className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {STEPS.map((k, n) => (
            <li key={k} className="site-card flex flex-col gap-2 rounded-token border border-line bg-surface p-5">
              <span className="flex h-10 w-10 items-center justify-center rounded-full bg-primary font-bold text-on-primary">{n + 1}</span>
              <h3 className="text-lg font-semibold">{t(`site_campus.steps.${k}`)}</h3>
              <p className="text-sm text-content-muted">{t(`site_campus.steps.${k}_text`)}</p>
            </li>
          ))}
        </ol>
      </section>

      <section className="flex flex-col gap-5" data-testid="campus-links">
        {head(t('site_campus.links_eyebrow'), t('site_campus.links_title'))}
        <div className="grid gap-4 sm:grid-cols-3">
          {links.map(([to, k]) => (
            <Link key={to} to={to} className="site-card flex items-center justify-between gap-3 rounded-token border border-line bg-surface p-5 shadow-card">
              <span><span className="block font-semibold">{t(`site_campus.link_${k}`)}</span><span className="text-sm text-content-muted">{t(`site_campus.link_${k}_text`)}</span></span>
              <DirIcon icon="next" className="h-5 w-5 shrink-0 text-primary-fg" />
            </Link>
          ))}
        </div>
      </section>

      {site.notices?.length > 0 && (
        <section className="flex flex-col gap-4 rounded-token bg-primary p-6 text-on-primary sm:p-8" data-testid="campus-news">
          <div>
            <p className="text-sm font-semibold uppercase tracking-wide opacity-80">{t('site_campus.news_eyebrow')}</p>
            <h2 className="text-2xl font-bold sm:text-3xl">{t('site_campus.news_title')}</h2>
          </div>
          <ul className="grid gap-3 md:grid-cols-3">
            {site.notices.slice(0, 3).map(n => (
              <li key={n.id}><Link to="/notices" className="flex h-full flex-col gap-1 rounded-token bg-surface p-4 text-content">
                <span className="text-xs text-content-muted">{fmtDate(n.published_at, locale)}</span>
                <span className="font-semibold" dir="auto">{n.title}</span>
              </Link></li>
            ))}
          </ul>
          <Link to="/notices" className="inline-flex items-center gap-1 font-semibold underline">{t('public_site.all_notices')} <DirIcon icon="next" className="h-4 w-4" /></Link>
        </section>
      )}

      {gallery.length > 0 && (
        <section className="flex flex-col gap-5" data-testid="campus-gallery">
          {head(t('site_campus.gallery_eyebrow'), t('site_campus.gallery_title'))}
          <div className="grid auto-rows-[10rem] grid-cols-2 gap-3 md:grid-cols-3">
            {gallery.map((g, n) => (
              <figure key={g.key} className={`relative overflow-hidden rounded-token bg-surface-muted ${n === 0 ? 'row-span-2' : ''}`}>
                <img src={g.url} alt={g.title} className="h-full w-full object-cover" />
                {g.note && <figcaption className="absolute inset-x-2 bottom-2 rounded-token bg-surface p-2 text-xs"><span className="font-semibold" dir="auto">{g.title}</span></figcaption>}
              </figure>
            ))}
          </div>
        </section>
      )}

      <section className="flex flex-col gap-5" data-testid="campus-people">
        {head(t('site_campus.people_eyebrow'), t('site_campus.people_title'))}
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {PEOPLE.map(([k, to]) => (
            <Link key={k} to={to} className="site-card flex items-center justify-between gap-2 rounded-token border border-line bg-surface-muted p-4 font-semibold">
              {t(`site_campus.people.${k}`)} <DirIcon icon="next" className="h-4 w-4 shrink-0" />
            </Link>
          ))}
        </div>
      </section>

      {voice && (
        <section className="flex flex-col gap-3 rounded-token bg-primary-soft p-6 sm:p-8" data-testid="campus-voice">
          <p className="text-sm font-semibold uppercase tracking-wide text-primary-fg">{t('site_campus.voice_eyebrow')}</p>
          <blockquote className="text-xl font-semibold leading-relaxed" dir="auto">“{voice.comment}”</blockquote>
          <p className="text-sm text-content-muted" dir="auto">{voice.class_label}</p>
          <Link to="/testimonials" className="inline-flex items-center gap-1 font-semibold underline">{t('site_campus.voice_more')} <DirIcon icon="next" className="h-4 w-4" /></Link>
        </section>
      )}

      <section className="flex flex-col items-start gap-3 rounded-token bg-primary p-8 text-on-primary" data-testid="campus-cta">
        <h2 className="text-2xl font-bold">{t('site_campus.cta_title')}</h2>
        <p>{t('site_campus.cta_text')}</p>
        {s.admission_open && <Link to="/admission" className="inline-flex h-11 items-center gap-2 rounded-full bg-surface px-6 font-semibold text-content">{t('site_campus.cta_button')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
      </section>
    </div>
  )
}
