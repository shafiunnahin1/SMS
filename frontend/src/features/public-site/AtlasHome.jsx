import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import DirIcon from '../../components/DirIcon'

const CHAPTERS = ['curiosity', 'practice', 'together', 'discover']
const MARKS = ['ক', 'খ', 'গ', 'ঘ']
const COMMUNITY = [['teachers', '/teachers'], ['former', '/former-staff'], ['achievers', '/achievers'], ['voices', '/testimonials']]

// D327 WEBD.3: the "atlas" public home page after the owner's third sample - a numbered, map-like editorial layout: a dark hero with a
// chapter index, an introduction, an index of useful paths, four chapters of a school day, the latest notices, a gallery (the hero and
// teachers who agreed to be shown, D286), the community pages, one approved parent comment and a closing call to action. Texts and
// pictures come from the institution's own data; a section without data is hidden; colours from the theme; no outside CDN (D326).
export default function AtlasHome({ site }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const s = site.settings
  const teachers = useQuery({ queryKey: ['public', 'teachers'], retry: false, queryFn: () => api.get('/public/teachers').then(r => r.data.data) })
  const voices = useQuery({ queryKey: ['public', 'testimonials'], retry: false, queryFn: () => api.get('/public/testimonials').then(r => r.data.data) })
  const gallery = [
    ...(s.hero_url ? [{ key: 'hero', url: s.hero_url, title: site.name }] : []),
    ...(teachers.data ?? []).filter(p => p.photo_url).slice(0, 4).map(p => ({ key: `t${p.id}`, url: p.photo_url, title: p.name })),
  ]
  const voice = (voices.data ?? [])[0]
  const paths = [...(s.admission_open ? [['/admission', 'admission']] : []), ['/notices', 'notices'], ['/teachers', 'teachers'], ['/founders', 'founders']]
  const label = (n, text) => <p className="text-xs font-semibold uppercase tracking-widest text-primary-fg">{String(n).padStart(2, '0')} / {text}</p>
  return (
    <div className="flex flex-col gap-14" data-testid="atlas-home">
      <section className="grid items-center gap-8 rounded-token bg-primary p-6 text-on-primary sm:p-10 lg:grid-cols-5" data-testid="atlas-hero">
        <div className="flex flex-col gap-4 lg:col-span-2">
          <p className="text-xs font-semibold uppercase tracking-widest opacity-80">01 / {t('site_atlas.eyebrow')}</p>
          <h1 className="text-3xl font-bold leading-tight sm:text-5xl" dir="auto">{s.headline || t('site_atlas.headline')}</h1>
          <p className="text-lg opacity-90" dir="auto">{s.tagline || t('site_atlas.tagline', { name: site.name })}</p>
          <div className="flex flex-wrap gap-3">
            {s.admission_open && <Link to="/admission" className="inline-flex h-11 items-center gap-2 bg-surface px-5 font-semibold text-content" data-testid="atlas-apply">{t('public_site.apply')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
            <a href="#atlas-index" className="inline-flex h-11 items-center gap-2 border border-current px-5 font-semibold">{t('site_atlas.explore')}</a>
          </div>
          <ol className="mt-4 flex flex-wrap gap-x-6 gap-y-1 border-t border-current pt-3 text-xs opacity-80">
            {['welcome', 'learning', 'community'].map((k, n) => <li key={k}>{String(n + 1).padStart(2, '0')} — {t(`site_atlas.index.${k}`)}</li>)}
          </ol>
        </div>
        <figure className="overflow-hidden rounded-token bg-primary-soft lg:col-span-3">
          {s.hero_url ? <img src={s.hero_url} alt="" className="h-72 w-full object-cover sm:h-[28rem]" />
            : <div className="flex h-72 items-center justify-center text-6xl text-primary-fg sm:h-[28rem]" aria-hidden="true">✳</div>}
          <figcaption className="bg-surface p-3 text-sm text-content" dir="auto">{site.name}{site.settings.contact?.address ? ` · ${site.settings.contact.address}` : ''}</figcaption>
        </figure>
      </section>

      <section className="grid gap-4 md:grid-cols-3" data-testid="atlas-intro">
        <div>{label(2, t('site_atlas.intro_eyebrow'))}<h2 className="text-2xl font-bold sm:text-3xl">{t('site_atlas.intro_title')}</h2></div>
        <div className="flex flex-col gap-3 text-lg text-content-muted md:col-span-2" dir="auto">
          {(s.about || t('site_atlas.intro_text')).split(/\n\s*\n/).map((p, n) => <p key={n} className="whitespace-pre-line">{p}</p>)}
        </div>
      </section>

      <section id="atlas-index" className="flex flex-col gap-4 rounded-token bg-surface-muted p-6 sm:p-8" data-testid="atlas-index">
        {label(3, t('site_atlas.paths_eyebrow'))}
        <h2 className="text-2xl font-bold sm:text-3xl">{t('site_atlas.paths_title')}</h2>
        <ul className="flex flex-col divide-y divide-line border-y border-line">
          {paths.map(([to, k], n) => (
            <li key={to}><Link to={to} className="flex items-center gap-4 py-4">
              <span className="w-8 text-sm font-semibold text-content-muted">{String(n + 1).padStart(2, '0')}</span>
              <span className="flex-1"><span className="block text-lg font-semibold">{t(`site_atlas.paths.${k}`)}</span><span className="text-sm text-content-muted">{t(`site_atlas.paths.${k}_text`)}</span></span>
              <DirIcon icon="next" className="h-5 w-5 text-primary-fg" />
            </Link></li>
          ))}
        </ul>
      </section>

      <section className="flex flex-col gap-5" data-testid="atlas-chapters">
        {label(4, t('site_atlas.day_eyebrow'))}
        <h2 className="text-2xl font-bold sm:text-3xl">{t('site_atlas.day_title')}</h2>
        <ol className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {CHAPTERS.map((k, n) => (
            <li key={k} className="site-card flex flex-col gap-2 rounded-token border border-line bg-surface p-5">
              <span className="text-xs font-semibold uppercase tracking-widest text-content-muted">{t('site_atlas.chapter', { n: n + 1 })}</span>
              <span className="text-4xl font-bold text-primary-fg" aria-hidden="true">{MARKS[n]}</span>
              <h3 className="text-lg font-semibold">{t(`site_atlas.chapters.${k}`)}</h3>
              <p className="text-sm text-content-muted">{t(`site_atlas.chapters.${k}_text`)}</p>
            </li>
          ))}
        </ol>
      </section>

      {site.notices?.length > 0 && (
        <section className="grid gap-6 rounded-token bg-primary-soft p-6 sm:p-8 md:grid-cols-3" data-testid="atlas-notices">
          <div>{label(5, t('site_atlas.news_eyebrow'))}<h2 className="text-2xl font-bold sm:text-3xl">{t('site_atlas.news_title')}</h2>
            <Link to="/notices" className="mt-4 inline-flex items-center gap-2 bg-primary px-4 py-2 font-semibold text-on-primary">{t('public_site.all_notices')} <DirIcon icon="next" className="h-4 w-4" /></Link></div>
          <ul className="flex flex-col divide-y divide-line md:col-span-2">
            {site.notices.slice(0, 4).map(n => (
              <li key={n.id} className="flex flex-wrap justify-between gap-2 py-3"><span className="font-semibold" dir="auto">{n.title}</span><span className="text-sm text-content-muted">{fmtDate(n.published_at, locale)}</span></li>
            ))}
          </ul>
        </section>
      )}

      {gallery.length > 0 && (
        <section className="flex flex-col gap-5" data-testid="atlas-gallery">
          {label(6, t('site_atlas.gallery_eyebrow'))}
          <h2 className="text-2xl font-bold sm:text-3xl">{t('site_atlas.gallery_title')}</h2>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {gallery.map((g, n) => (
              <figure key={g.key} className={`overflow-hidden rounded-token bg-surface ${n === 0 ? 'sm:col-span-2 sm:row-span-2' : ''}`}>
                <img src={g.url} alt={g.title} className={`w-full object-cover ${n === 0 ? 'h-64 sm:h-full' : 'h-48'}`} />
              </figure>
            ))}
          </div>
        </section>
      )}

      <section className="flex flex-col gap-5 rounded-token bg-primary p-6 text-on-primary sm:p-8" data-testid="atlas-community">
        <p className="text-xs font-semibold uppercase tracking-widest opacity-80">07 / {t('site_atlas.community_eyebrow')}</p>
        <h2 className="text-2xl font-bold sm:text-3xl">{t('site_atlas.community_title')}</h2>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {COMMUNITY.map(([k, to]) => (
            <Link key={k} to={to} className="flex items-center justify-between gap-2 rounded-token bg-surface p-4 font-semibold text-content">
              {t(`site_atlas.community.${k}`)} <DirIcon icon="next" className="h-4 w-4 shrink-0" />
            </Link>
          ))}
        </div>
      </section>

      {voice && (
        <section className="flex flex-col items-center gap-3 px-4 text-center" data-testid="atlas-quote">
          <span className="text-5xl text-primary-fg" aria-hidden="true">“</span>
          <blockquote className="max-w-3xl text-xl font-semibold leading-relaxed sm:text-2xl" dir="auto">{voice.comment}</blockquote>
          <p className="text-sm text-content-muted" dir="auto">{voice.class_label}</p>
        </section>
      )}

      <section className="flex flex-col items-start gap-3 rounded-token border border-line bg-surface p-8 shadow-card" data-testid="atlas-cta">
        <h2 className="text-2xl font-bold">{t('site_atlas.cta_title')}</h2>
        <p className="text-content-muted">{t('site_atlas.cta_text')}</p>
        {s.admission_open && <Link to="/admission" className="inline-flex h-11 items-center gap-2 bg-primary px-5 font-semibold text-on-primary">{t('site_atlas.cta_button')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
      </section>
    </div>
  )
}
