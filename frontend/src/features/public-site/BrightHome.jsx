import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import DirIcon from '../../components/DirIcon'

const safeUrl = (u) => (/^https?:\/\//i.test(u || '') ? u : null)
// The first part of a headline (up to its first comma) is the bright part; the rest is dark.
const split = (h) => { const m = /^(.+?[,،])\s*(.+)$/u.exec(h || ''); return m ? [m[1], m[2]] : [h, ''] }

// D327 WEBD.6: the "bright" public home page after the hero style the owner liked (a screenshot): a very large two-tone headline, the
// institution's hero picture blending into a soft sky background, and a row of colourful curved-top cards (programs, admission, notices,
// teachers, achievers, contact); then notices, teachers, parent comments and contact in the same bright style. Only the style is taken -
// never another site's logo, pictures, characters or texts. Texts and pictures come from the institution's own data; a section without
// data is hidden; colours from the theme; no outside CDN (D326, D327).
export default function BrightHome({ site }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const s = site.settings
  const c = s.contact ?? {}
  const teachers = useQuery({ queryKey: ['public', 'teachers'], retry: false, queryFn: () => api.get('/public/teachers').then(r => r.data.data) }).data ?? []
  const achievers = useQuery({ queryKey: ['public', 'achievers'], retry: false, queryFn: () => api.get('/public/achievers').then(r => r.data.data) }).data ?? []
  const voices = useQuery({ queryKey: ['public', 'testimonials'], retry: false, queryFn: () => api.get('/public/testimonials').then(r => r.data.data) }).data ?? []
  const [bright, dark] = s.headline ? split(s.headline) : [t('site_bright.headline_bright'), t('site_bright.headline_dark')]
  const cards = [
    ['/#programs', 'programs', '🎒', s.show_programs && site.programs?.length > 0],
    ['/admission', 'admission', '🎯', s.admission_open],
    ['/notices', 'notices', '📢', true],
    ['/teachers', 'teachers', '💡', true],
    ['/achievers', 'achievers', '🏆', achievers.length > 0],
    ['/#contact', 'contact', '📞', !!(c.phone || c.address || c.email)],
  ].filter(x => x[3])
  const map = safeUrl(c.map_url)
  const head = (title) => <h2 className="text-2xl font-bold sm:text-4xl"><span className="text-primary-fg">{title}</span></h2>
  return (
    <div className="flex flex-col gap-14" data-testid="bright-home">
      <section className="site-bright-sky relative overflow-hidden rounded-token bg-primary-soft" data-testid="bright-hero">
        {s.hero_url && <img src={s.hero_url} alt="" className="site-bright-photo absolute inset-y-0 end-0 h-full w-full object-cover sm:w-3/5" />}
        <div className="relative flex min-h-[22rem] flex-col justify-center gap-5 p-6 sm:min-h-[30rem] sm:p-12">
          <h1 className="max-w-3xl font-black leading-tight" dir="auto">
            <span className="block text-5xl text-primary-fg sm:text-7xl">{bright}</span>
            {dark && <span className="mt-2 block text-3xl text-content sm:text-5xl">{dark}</span>}
          </h1>
          {s.tagline && <p className="max-w-xl text-lg text-content-muted" dir="auto">{s.tagline}</p>}
          <div className="flex flex-wrap gap-3">
            {s.admission_open && <Link to="/admission" className="inline-flex h-12 items-center gap-2 rounded-full bg-primary px-6 font-bold text-on-primary shadow-card" data-testid="bright-apply">{t('site_bright.apply')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
            <Link to="/login" className="inline-flex h-12 items-center rounded-full bg-surface px-6 font-bold shadow-card">{t('site_bright.login')}</Link>
          </div>
        </div>
      </section>

      <nav className="-mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6" aria-label={t('site_bright.cards')} data-testid="bright-cards">
        {cards.map(([to, k, icon], n) => {
          const inner = (
            <>
              <span className={`site-bright-top flex h-24 items-center justify-center text-5xl ${n % 2 ? 'bg-primary-soft' : 'bg-primary'}`} aria-hidden="true">{icon}</span>
              <span className="mx-3 my-3 block rounded-full border-2 border-primary px-2 py-1 text-center font-bold text-primary-fg">{t(`site_bright.card.${k}`)}</span>
            </>
          )
          const cls = 'site-card block overflow-hidden rounded-token border border-line bg-surface shadow-card'
          return to.startsWith('/#') ? <a key={k} href={to.slice(1)} className={cls}>{inner}</a> : <Link key={k} to={to} className={cls}>{inner}</Link>
        })}
      </nav>

      {s.show_programs && site.programs?.length > 0 && (
        <section id="programs" className="flex flex-col gap-5" data-testid="bright-programs">
          {head(t('site_bright.programs_title'))}
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {site.programs.slice(0, 6).map(p => (
              <article key={p.id} className="site-card rounded-token border border-line bg-surface p-5 shadow-card">
                <h3 className="text-lg font-bold" dir="auto">{p.name}</h3>
                {p.public_description && <p className="mt-1 text-sm text-content-muted" dir="auto">{p.public_description}</p>}
              </article>
            ))}
          </div>
        </section>
      )}

      {site.notices?.length > 0 && (
        <section className="flex flex-col gap-5" data-testid="bright-notices">
          {head(t('site_bright.notices_title'))}
          <ul className="grid gap-3 md:grid-cols-3">
            {site.notices.slice(0, 3).map(n => (
              <li key={n.id} className="rounded-token border-t-4 border-primary bg-surface p-4 shadow-card">
                <span className="text-xs text-content-muted">{fmtDate(n.published_at, locale)}</span>
                <p className="font-semibold" dir="auto">{n.title}</p>
              </li>
            ))}
          </ul>
          <Link to="/notices" className="inline-flex items-center gap-1 font-bold text-primary-fg">{t('public_site.all_notices')} <DirIcon icon="next" className="h-4 w-4" /></Link>
        </section>
      )}

      {teachers.length > 0 && (
        <section className="flex flex-col gap-5" data-testid="bright-teachers">
          {head(t('site_bright.teachers_title'))}
          <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
            {teachers.slice(0, 4).map(p => (
              <article key={p.id} className="site-card overflow-hidden rounded-token bg-surface text-center shadow-card">
                {p.photo_url ? <img src={p.photo_url} alt={p.name} className="h-44 w-full object-cover" />
                  : <div className="flex h-44 items-center justify-center bg-primary-soft text-4xl font-bold text-primary-fg" aria-hidden="true">{p.name?.[0]}</div>}
                <p className="mt-2 px-2 font-bold" dir="auto">{p.name}</p>
                <p className="mb-3 px-2 text-sm text-content-muted" dir="auto">{p.designation}</p>
              </article>
            ))}
          </div>
        </section>
      )}

      {voices.length > 0 && (
        <section className="flex flex-col gap-5 rounded-token bg-primary-soft p-6 sm:p-8" data-testid="bright-voices">
          {head(t('site_bright.voices_title'))}
          <div className="grid gap-4 md:grid-cols-2">
            {voices.slice(0, 2).map(v => (
              <blockquote key={v.id} className="rounded-token bg-surface p-5 shadow-card">
                <p className="text-lg" dir="auto">“{v.comment}”</p>
                <footer className="mt-2 text-sm font-semibold text-content-muted" dir="auto">{v.class_label}</footer>
              </blockquote>
            ))}
          </div>
        </section>
      )}

      {(c.phone || c.address || c.email) && (
        <section id="contact" className="flex flex-col items-start gap-3 rounded-token bg-primary p-8 text-on-primary" data-testid="bright-contact">
          <h2 className="text-2xl font-bold sm:text-3xl">{t('site_bright.contact_title')}</h2>
          {c.address && <p dir="auto">{c.address}</p>}
          <div className="flex flex-wrap gap-3">
            {c.phone && <a href={`tel:${c.phone}`} className="rounded-full bg-surface px-5 py-2 font-bold text-content" dir="ltr">{c.phone}</a>}
            {c.email && <a href={`mailto:${c.email}`} className="rounded-full bg-surface px-5 py-2 font-bold text-content" dir="ltr">{c.email}</a>}
            {map && <a href={map} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 rounded-full border border-current px-5 py-2 font-bold" data-testid="bright-map">{t('site_bright.map')} <DirIcon icon="next" className="h-4 w-4" /></a>}
          </div>
        </section>
      )}
    </div>
  )
}
