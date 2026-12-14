import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import DirIcon from '../../components/DirIcon'

const FEATURES = [['learning', '📚'], ['creative', '🧠'], ['values', '🌱'], ['activities', '🏆'], ['parents', '👨‍👩‍👧'], ['safe', '🛡️']]
const safeUrl = (u) => (/^https?:\/\//i.test(u || '') ? u : null)
const get = (url) => () => api.get(url).then(r => r.data.data)

// D327 WEBD.5: the "glossy" public home page after the owner's fifth sample - a bright, card-rich page: hero with floating cards, a
// shortcut dock, six reasons, about, the founder's message, teachers, the managing committee, achievers, a gallery, notices beside the
// Facebook box, parent comments, admission, contact cards and the map link. Every text and picture comes from the institution's own data
// (D286 people, achievers and approved comments; teachers who agreed to be shown); a section without data is hidden; no made-up figures,
// sample pictures or fake comments; no demo login form or map iframe (D327); colours from the theme.
export default function GlossyHome({ site }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const s = site.settings
  const c = s.contact ?? {}
  const q = (key, url) => ({ queryKey: ['public', ...key], retry: false, queryFn: get(url) })
  const teachers = useQuery(q(['teachers'], '/public/teachers')).data ?? []
  const people = useQuery(q(['people'], '/public/people')).data ?? []
  const achievers = useQuery(q(['achievers'], '/public/achievers')).data ?? []
  const voices = useQuery(q(['testimonials'], '/public/testimonials')).data ?? []
  const founder = people.find(p => p.kind === 'founder')
  const committee = people.filter(p => p.kind === 'committee').slice(0, 6)
  const shownTeachers = teachers.slice(0, 4)
  const gallery = [
    ...(s.hero_url ? [{ key: 'hero', url: s.hero_url, title: site.name }] : []),
    ...teachers.filter(p => p.photo_url).slice(0, 4).map(p => ({ key: `t${p.id}`, url: p.photo_url, title: p.name })),
  ]
  const facebook = safeUrl(c.facebook_url), map = safeUrl(c.map_url)
  const dock = [
    ['/teachers', 'teachers', '👩‍🏫', true], ['/notices', 'notices', '📢', true], ['/achievers', 'achievers', '🏆', achievers.length > 0],
    ['/founders', 'committee', '👥', committee.length > 0 || !!founder], ['/testimonials', 'voices', '💬', voices.length > 0],
    ['/admission', 'admission', '📝', s.admission_open],
  ].filter(d => d[3])
  const head = (kicker, title) => (
    <div className="mx-auto max-w-2xl text-center">
      <p className="text-xs font-bold uppercase tracking-widest text-primary-fg">{kicker}</p>
      <h2 className="mt-1 text-2xl font-bold sm:text-4xl">{title}</h2>
    </div>
  )
  const card = 'rounded-token border border-line bg-surface shadow-card'
  const personCard = (p, sub, tag) => (
    <article key={p.id} className={`site-card overflow-hidden text-center ${card}`}>
      {p.photo_url ? <img src={p.photo_url} alt={p.name} className="h-48 w-full border-b-4 border-primary object-cover" />
        : <div className="flex h-48 items-center justify-center border-b-4 border-primary bg-primary-soft text-4xl font-bold text-primary-fg" aria-hidden="true">{p.name?.[0]}</div>}
      <h3 className="mt-3 px-2 font-semibold" dir="auto">{p.name}</h3>
      {sub && <p className="px-2 text-sm text-content-muted" dir="auto">{sub}</p>}
      {tag && <span className="mb-3 mt-2 inline-block rounded-full bg-primary-soft px-3 py-1 text-xs text-primary-fg" dir="auto">{tag}</span>}
      {!tag && <div className="pb-3" />}
    </article>
  )
  return (
    <div className="flex flex-col gap-16" data-testid="glossy-home">
      <section className="relative grid items-center gap-10 overflow-hidden rounded-token bg-primary-soft p-6 sm:p-10 lg:grid-cols-2" data-testid="glossy-hero">
        <div className="flex flex-col gap-4">
          <span className="inline-flex w-fit items-center gap-2 rounded-full bg-surface px-4 py-2 text-sm font-semibold text-primary-fg shadow-card"><span className="h-2 w-2 rounded-full bg-primary" />{t('site_glossy.eyebrow')}</span>
          <h1 className="text-4xl font-bold leading-tight sm:text-6xl" dir="auto">{s.headline || t('site_glossy.headline')}</h1>
          <p className="text-lg text-content-muted" dir="auto">{s.tagline || t('site_glossy.tagline', { name: site.name })}</p>
          <div className="flex flex-wrap gap-3">
            {s.admission_open && <Link to="/admission" className="inline-flex h-12 items-center gap-2 rounded-full bg-primary px-6 font-bold text-on-primary shadow-card" data-testid="glossy-apply">{t('site_glossy.apply')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
            <a href="#glossy-about" className="inline-flex h-12 items-center rounded-full bg-surface px-6 font-semibold text-primary-fg shadow-card">{t('site_glossy.discover')}</a>
            <Link to="/login" className="inline-flex h-12 items-center rounded-full border border-line bg-surface px-6 font-semibold">{t('site_glossy.login')}</Link>
          </div>
        </div>
        <div className="relative px-4 py-6">
          <div className="overflow-hidden rounded-token border-8 border-surface shadow-card">
            {s.hero_url ? <img src={s.hero_url} alt="" className="h-72 w-full object-cover sm:h-96" />
              : <div className="flex h-72 items-center justify-center bg-surface text-6xl text-primary-fg sm:h-96" aria-hidden="true">✦</div>}
          </div>
          {site.programs?.length > 0 && <div className="site-float absolute start-0 top-2 rounded-token bg-surface px-4 py-3 shadow-card"><b className="block text-xl text-primary-fg">{site.programs.length}</b><small className="text-content-muted">{t('site_glossy.float_programs')}</small></div>}
          <div className="site-float absolute bottom-2 end-0 rounded-token bg-surface px-4 py-3 shadow-card"><b className="block text-primary-fg">✦ 360°</b><small className="text-content-muted">{t('site_glossy.float_care')}</small></div>
        </div>
      </section>

      {dock.length > 0 && (
        <nav className={`-mt-10 grid grid-cols-2 gap-3 p-4 sm:grid-cols-3 lg:grid-cols-6 ${card}`} aria-label={t('site_glossy.dock')} data-testid="glossy-dock">
          {dock.map(([to, k, icon], n) => (
            <Link key={to} to={to} className="site-card flex flex-col items-center gap-2 rounded-token bg-surface-muted p-3 text-center">
              <span className={`flex h-12 w-12 items-center justify-center rounded-token text-2xl ${n % 2 ? 'bg-primary-soft' : 'bg-primary'}`} aria-hidden="true">{icon}</span>
              <b className="text-sm">{t(`site_glossy.dock_items.${k}`)}</b>
            </Link>
          ))}
        </nav>
      )}

      <section className="flex flex-col gap-8" data-testid="glossy-why">
        {head(t('site_glossy.why_kicker'), t('site_glossy.why_title'))}
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {FEATURES.map(([k, icon]) => (
            <article key={k} className={`site-card p-6 ${card}`}>
              <span className="mb-4 flex h-12 w-12 items-center justify-center rounded-token bg-primary-soft text-2xl" aria-hidden="true">{icon}</span>
              <h3 className="text-lg font-semibold">{t(`site_glossy.why.${k}`)}</h3>
              <p className="mt-1 text-sm text-content-muted">{t(`site_glossy.why.${k}_text`)}</p>
            </article>
          ))}
        </div>
      </section>

      <section id="glossy-about" className="grid items-center gap-8 lg:grid-cols-2" data-testid="glossy-about">
        {s.hero_url && <img src={s.hero_url} alt="" className="h-72 w-full rounded-token object-cover shadow-card sm:h-96" />}
        <div className={s.hero_url ? '' : 'lg:col-span-2'}>
          <p className="text-xs font-bold uppercase tracking-widest text-primary-fg">{t('site_glossy.about_kicker')}</p>
          <h2 className="mt-1 text-2xl font-bold sm:text-4xl">{t('site_glossy.about_title')}</h2>
          <div className="mt-3 flex flex-col gap-3 text-content-muted" dir="auto">
            {(s.about || t('site_glossy.about_text', { name: site.name })).split(/\n\s*\n/).map((p, n) => <p key={n} className="whitespace-pre-line">{p}</p>)}
          </div>
        </div>
      </section>

      {founder && (
        <section className="flex flex-col gap-8" data-testid="glossy-founder">
          {head(t('site_glossy.founder_kicker'), t('site_glossy.founder_title'))}
          <div className={`grid items-center gap-6 p-6 md:grid-cols-4 ${card}`}>
            {founder.photo_url && <img src={founder.photo_url} alt={founder.name} className="h-60 w-full rounded-token object-cover" />}
            <div className={founder.photo_url ? 'md:col-span-3' : 'md:col-span-4'}>
              <p className="text-xs font-bold uppercase tracking-widest text-primary-fg" dir="auto">{founder.position || t('site_glossy.founder_kicker')}</p>
              <h3 className="text-2xl font-bold" dir="auto">{founder.name}</h3>
              {founder.bio && <p className="mt-3 text-lg leading-relaxed" dir="auto">“{founder.bio}”</p>}
            </div>
          </div>
        </section>
      )}

      {shownTeachers.length > 0 && (
        <section className="flex flex-col gap-8" data-testid="glossy-teachers">
          {head(t('site_glossy.teachers_kicker'), t('site_glossy.teachers_title'))}
          <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{shownTeachers.map(p => personCard(p, p.designation, p.subjects?.[0]))}</div>
          <Link to="/teachers" className="mx-auto inline-flex items-center gap-1 font-semibold text-primary-fg">{t('site_glossy.see_all')} <DirIcon icon="next" className="h-4 w-4" /></Link>
        </section>
      )}

      {committee.length > 0 && (
        <section className="flex flex-col gap-8" data-testid="glossy-committee">
          {head(t('site_glossy.committee_kicker'), t('site_glossy.committee_title'))}
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {committee.map((p, n) => (
              <div key={p.id} className={`flex items-center gap-3 p-4 ${card}`}>
                {p.photo_url ? <img src={p.photo_url} alt="" className="h-12 w-12 rounded-full object-cover" />
                  : <span className="flex h-12 w-12 items-center justify-center rounded-full bg-primary-soft font-bold text-primary-fg" aria-hidden="true">{n + 1}</span>}
                <div><h4 className="font-semibold" dir="auto">{p.name}</h4><small className="text-content-muted" dir="auto">{p.position}</small></div>
              </div>
            ))}
          </div>
        </section>
      )}

      {achievers.length > 0 && (
        <section className="flex flex-col gap-8" data-testid="glossy-achievers">
          {head(t('site_glossy.achievers_kicker'), t('site_glossy.achievers_title'))}
          <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{achievers.slice(0, 4).map(a => personCard(a, a.achievement, a.year ? String(a.year) : null))}</div>
        </section>
      )}

      {gallery.length > 0 && (
        <section className="flex flex-col gap-8" data-testid="glossy-gallery">
          {head(t('site_glossy.gallery_kicker'), t('site_glossy.gallery_title'))}
          <div className="grid auto-rows-[11rem] grid-cols-2 gap-3 md:grid-cols-3">
            {gallery.map((g, n) => <img key={g.key} src={g.url} alt={g.title} className={`h-full w-full rounded-token border-4 border-surface object-cover shadow-card ${n === 0 ? 'row-span-2' : ''}`} />)}
          </div>
        </section>
      )}

      {(site.notices?.length > 0 || facebook) && (
        <section className="flex flex-col gap-8" data-testid="glossy-notices">
          {head(t('site_glossy.notices_kicker'), t('site_glossy.notices_title'))}
          <div className="grid gap-5 lg:grid-cols-2">
            {site.notices?.length > 0 && (
              <div className={`p-5 ${card}`}>
                <ul className="flex flex-col divide-y divide-line">
                  {site.notices.slice(0, 3).map(n => {
                    const d = n.published_at ? new Date(n.published_at) : null
                    return (
                      <li key={n.id} className="flex gap-4 py-3">
                        <span className="flex h-14 w-14 shrink-0 flex-col items-center justify-center rounded-token bg-primary-soft text-sm font-bold text-primary-fg">{d ? fmtDate(n.published_at, locale) : '•'}</span>
                        <div><h4 className="font-semibold" dir="auto">{n.title}</h4>{n.excerpt && <p className="text-sm text-content-muted" dir="auto">{n.excerpt}</p>}</div>
                      </li>
                    )
                  })}
                </ul>
                <Link to="/notices" className="mt-2 inline-flex items-center gap-1 font-semibold text-primary-fg">{t('public_site.all_notices')} <DirIcon icon="next" className="h-4 w-4" /></Link>
              </div>
            )}
            {facebook && (
              <a href={facebook} target="_blank" rel="noopener noreferrer" className="flex flex-col gap-3 rounded-token bg-primary p-6 text-on-primary shadow-card" data-testid="glossy-facebook">
                <span className="flex h-12 w-12 items-center justify-center rounded-token bg-surface text-2xl font-bold text-primary-fg" aria-hidden="true">f</span>
                <h3 className="text-2xl font-bold">{t('site_glossy.facebook_title')}</h3>
                <p className="opacity-90">{t('site_glossy.facebook_text')}</p>
                <span className="inline-flex items-center gap-1 font-semibold">{t('site_glossy.facebook_go')} <DirIcon icon="next" className="h-4 w-4" /></span>
              </a>
            )}
          </div>
        </section>
      )}

      {voices.length > 0 && (
        <section className="flex flex-col gap-8" data-testid="glossy-voices">
          {head(t('site_glossy.voices_kicker'), t('site_glossy.voices_title'))}
          <div className="grid gap-4 md:grid-cols-3">
            {voices.slice(0, 3).map(v => (
              <article key={v.id} className={`relative p-6 ${card}`}>
                <span className="absolute end-4 top-0 text-6xl text-primary-soft" aria-hidden="true">“</span>
                <p className="leading-relaxed text-content-muted" dir="auto">“{v.comment}”</p>
                <p className="mt-3 text-sm font-semibold" dir="auto">{v.class_label}</p>
              </article>
            ))}
          </div>
        </section>
      )}

      <section className="flex flex-col items-start justify-between gap-5 rounded-token bg-primary p-8 text-on-primary sm:flex-row sm:items-center sm:p-10" data-testid="glossy-cta">
        <div>
          <p className="text-xs font-bold uppercase tracking-widest opacity-80">{t(s.admission_open ? 'site_glossy.cta_open' : 'site_glossy.cta_kicker')}</p>
          <h2 className="mt-1 text-2xl font-bold sm:text-3xl">{t('site_glossy.cta_title')}</h2>
          <p className="mt-2 opacity-90">{t('site_glossy.cta_text')}</p>
        </div>
        {s.admission_open && <Link to="/admission" className="inline-flex h-12 shrink-0 items-center gap-2 rounded-full bg-surface px-6 font-bold text-content">{t('site_glossy.apply')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
      </section>

      {(c.address || c.phone || c.email || map) && (
        <section className="flex flex-col gap-8" data-testid="glossy-contact">
          {head(t('site_glossy.contact_kicker'), t('site_glossy.contact_title'))}
          <div className="grid gap-4 md:grid-cols-3">
            {c.address && <div className={`p-6 ${card}`}><span className="text-2xl" aria-hidden="true">📍</span><h3 className="mt-2 font-semibold">{t('site_glossy.address')}</h3><p className="text-sm text-content-muted" dir="auto">{c.address}</p>{map && <a href={map} target="_blank" rel="noopener noreferrer" className="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-primary-fg" data-testid="glossy-map">{t('site_glossy.map_go')} <DirIcon icon="next" className="h-4 w-4" /></a>}</div>}
            {c.phone && <div className={`p-6 ${card}`}><span className="text-2xl" aria-hidden="true">☎</span><h3 className="mt-2 font-semibold">{t('site_glossy.phone')}</h3><a href={`tel:${c.phone}`} className="text-sm text-content-muted" dir="ltr">{c.phone}</a></div>}
            {c.email && <div className={`p-6 ${card}`}><span className="text-2xl" aria-hidden="true">✉</span><h3 className="mt-2 font-semibold">{t('site_glossy.email')}</h3><a href={`mailto:${c.email}`} className="break-all text-sm text-content-muted" dir="ltr">{c.email}</a></div>}
            {!c.address && map && <div className={`p-6 ${card}`}><a href={map} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 font-semibold text-primary-fg" data-testid="glossy-map">{t('site_glossy.map_go')} <DirIcon icon="next" className="h-4 w-4" /></a></div>}
          </div>
        </section>
      )}
    </div>
  )
}
