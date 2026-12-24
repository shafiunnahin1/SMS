import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { Menu, X } from 'lucide-react'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import DirIcon from '../../components/DirIcon'
import Lightbox from './Lightbox'
import LanguageSwitcher from '../../layouts/parts/LanguageSwitcher'
import { COLOR_MODE_KEY } from '../../layouts/parts/ColorModeSwitch'
import { applyTheme } from '../../theme/applyTheme'
import PoweredBy from '../../layouts/parts/PoweredBy'
import { useInstitutionStore } from '../../store/institutionStore'

const FEATURES = [['learning', '📚'], ['creative', '🧠'], ['values', '🌱'], ['activities', '🏆'], ['parents', '👨‍👩‍👧'], ['safe', '🛡️']]
const safeUrl = (u) => (/^https?:\/\//i.test(u || '') ? u : null)
const CHECKS = ['centred', 'assessment', 'skilled', 'creative']
const digits = (v, locale) => (locale === 'bn' ? String(v).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]) : String(v))
const part = (iso, locale, opts) => new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : locale, { timeZone: 'Asia/Dhaka', ...opts }).format(new Date(iso))
// "a, b, c" is shown on three lines with the middle one in the gradient, as in the sample; any other headline stays as typed
function Headline({ text }) {
  const lines = text.split(/,\s*/)
  if (lines.length !== 3) return text
  return <>{lines[0]},<br /><em className="g-em">{lines[1]}</em>,<br />{lines[2]}</>
}

// the sample's round buttons: one tap changes the language (a list when more than two are on) or day / night
function NavPills() {
  const { t } = useTranslation()
  const { locale, setLocale, enabled } = useLocale()
  const [dark, setDark] = useState(() => document.documentElement.classList.contains('dark'))
  const other = enabled.find(l => l !== locale)
  const flip = () => {
    const next = !dark
    try { localStorage.setItem(COLOR_MODE_KEY, next ? 'dark' : 'light') } catch { /* storage blocked: this page only */ }
    const theme = useInstitutionStore.getState().theme
    if (theme) applyTheme(theme)
    document.documentElement.classList.toggle('dark', next)
    setDark(next)
  }
  const cls = 'g-pill inline-flex h-9 min-w-9 items-center justify-center rounded-full px-2 text-xs'
  return (
    <>
      {enabled.length > 2 ? <LanguageSwitcher /> : other && <button type="button" className={cls} onClick={() => setLocale(other)} aria-label={t('site_glossy.change_language')} data-testid="glossy-lang">{other === 'bn' ? 'বাংলা' : other.toUpperCase()}</button>}
      <button type="button" className={cls} onClick={flip} aria-pressed={dark} aria-label={t('common.color_mode')} data-testid="glossy-mode">{dark ? '☀' : '☾'}</button>
    </>
  )
}

const get = (url) => () => api.get(url).then(r => r.data.data)

// D364 WEBD.7 (after D327 WEBD.5): the glossy public home page made like the owner's sample (owner/islamia-school-landing-page-v2.html):
// its own top bar, navbar and footer; hero with up to two floating cards, statistics, eight shortcuts, why us, about, founder, teachers,
// managing committee, achievers, gallery, notices beside Facebook, parent comments, admission, FAQ, contact, map. Every text and picture
// is the institution's own (settings, D286 people, consenting teachers); a section without data is hidden; no made-up names or figures,
// no sample photos, no demo login form; the map loads only on a tap. Colours live in index.css (.glossy), never here.
export default function GlossyHome({ site }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const theme = useInstitutionStore(st => st.theme)
  const s = site.settings
  const c = s.contact ?? {}
  const q = (key, url) => ({ queryKey: ['public', ...key], retry: false, queryFn: get(url) })
  const teachers = useQuery(q(['teachers'], '/public/teachers')).data ?? []
  const people = useQuery(q(['people'], '/public/people')).data ?? []
  const achievers = useQuery(q(['achievers'], '/public/achievers')).data ?? []
  const [shown, setShown] = useState(null)   // the gallery photo open in the lightbox
  const latest = useQuery(q(['gallery'], '/public/gallery')).data?.latest ?? []
  const voices = useQuery(q(['testimonials'], '/public/testimonials')).data ?? []
  const [open, setOpen] = useState(false)
  const [mapOn, setMapOn] = useState(false)
  const toggle = useRef(null)
  useEffect(() => {
    if (!open) return undefined
    const onKey = (e) => { if (e.key === 'Escape') { setOpen(false); toggle.current?.focus() } }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [open])

  const founder = people.find(p => p.kind === 'founder')
  const committee = people.filter(p => p.kind === 'committee').slice(0, 6)
  const shownTeachers = teachers.slice(0, 4)
  // D364 GAL.1: the newest public gallery photos; without any, the large image and the teachers' own photos
  const gallery = latest.length > 0 ? latest.map(p => ({ key: `g${p.id}`, url: p.url, title: p.caption || t('gallery.photo') })) : [
    ...(s.hero_url ? [{ key: 'hero', url: s.hero_url, title: site.name }] : []),
    ...teachers.filter(p => p.photo_url).slice(0, 4).map(p => ({ key: `t${p.id}`, url: p.photo_url, title: p.name })),
  ]
  const stats = (s.stats ?? []).filter(x => x.value || x.label).slice(0, 4)
  const floats = (s.float_cards ?? []).filter(x => x.value || x.label).slice(0, 2)
  const faq = (s.faq ?? []).filter(x => x.q && x.a).slice(0, 10)
  const facebook = safeUrl(c.facebook_url), map = safeUrl(c.map_url)
  const embed = c.address ? `https://maps.google.com/maps?q=${encodeURIComponent(c.address)}&output=embed` : null
  const notices = site.notices ?? []
  const has = {
    about: true, teachers: shownTeachers.length > 0, gallery: gallery.length > 0, notice: notices.length > 0 || !!facebook,
    achievers: achievers.length > 0, committee: committee.length > 0, testimonials: voices.length > 0,
    contact: !!(c.address || c.phone || c.email), location: !!(map || embed), faq: faq.length > 0,
  }
  const nav = [['home', 'home'], ['about', 'about'], ['teachers', 'teachers'], ['gallery', 'gallery'], ['notice', 'notices'], ['location', 'location'], ['contact', 'contact']]
    .filter(([id]) => id === 'home' || has[id])
  const dock = [['about', 'about', '🏫'], ['teachers', 'teachers', '👩‍🏫'], ['gallery', 'gallery', '🖼️'], ['notice', 'notices', '📢'],
    ['achievers', 'achievers', '🏆'], ['committee', 'committee', '👥'], ['testimonials', 'voices', '💬']].filter(([id]) => has[id])
  const phones = c.phones?.length ? c.phones : (c.phone ? [c.phone] : [])
  const name = site.name

  const head = (kicker, title, text) => (
    <div className="g-reveal mx-auto mb-10 max-w-2xl text-center">
      <span className="g-kicker text-xs font-extrabold uppercase">{kicker}</span>
      <h2 className="g-h2 mt-2 text-3xl font-bold leading-tight sm:text-4xl">{title}</h2>
      {text && <p className="g-muted mt-2 leading-relaxed">{text}</p>}
    </div>
  )
  const personCard = (p, sub, tag) => (
    <article key={p.id} className="g-card g-hover g-person overflow-hidden pb-4 text-center">
      {p.photo_url ? <img src={p.photo_url} alt={p.name} className="block h-44 w-full object-cover sm:h-56" loading="lazy" />
        : <div className="g-ph g-icon flex h-44 items-center justify-center text-4xl font-bold sm:h-56" aria-hidden="true">{p.name?.[0]}</div>}
      <h3 className="mx-2 mt-3 font-semibold" dir="auto">{p.name}</h3>
      {sub && <p className="g-muted mx-2 text-xs" dir="auto">{sub}</p>}
      {tag && <span className="g-tag mt-2 inline-block rounded-full px-3 py-1 text-xs" dir="auto">{tag}</span>}
    </article>
  )
  const anchor = (id, label, cls) => <a key={id} href={`#${id}`} className={cls} onClick={() => setOpen(false)}>{label}</a>

  return (
    <div className="glossy min-h-screen" data-testid="glossy-home">
      <div className="g-top py-2" data-testid="glossy-topbar">
        <div className="g-wrap flex flex-wrap items-center justify-center gap-4 sm:justify-between">
          <span>{t(s.admission_open ? 'site_glossy.top_open' : 'site_glossy.top_contact')}</span>
          <div className="hidden flex-wrap gap-4 sm:flex">
            {phones[0] && <a href={`tel:${phones[0]}`} dir="ltr">☎ {phones[0]}</a>}
            {c.email && <a href={`mailto:${c.email}`} dir="ltr">✉ {c.email}</a>}
            {s.office_hours && <span dir="auto" data-testid="glossy-hours">◷ {s.office_hours}</span>}
          </div>
        </div>
      </div>

      <header className="g-nav sticky top-0 z-30">
        <div className="g-wrap flex h-16 items-center justify-between gap-3 sm:h-20">
          <a href="#home" className="flex min-w-0 items-center gap-3 font-bold">
            {site.logo_url ? <img src={site.logo_url} alt="" className="h-11 w-11 shrink-0 rounded-[18px] object-contain" />
              : <span className="g-logo flex h-11 w-11 shrink-0 items-center justify-center rounded-[18px] text-xl" aria-hidden="true">✦</span>}
            <strong className="g-brand truncate text-base sm:text-lg" dir="auto">{name}</strong>
          </a>
          <nav className="hidden items-center gap-5 text-sm font-semibold xl:flex" aria-label={t('public_site.menu')}>
            {nav.map(([id, k]) => anchor(id, t(`site_glossy.nav.${k}`), 'hover:opacity-80'))}
          </nav>
          <div className="flex shrink-0 items-center gap-2">
            <NavPills />
            <Link to="/login" className="g-pill hidden rounded-full px-3 py-2 text-xs sm:inline-block" data-testid="glossy-login">{t('site_glossy.login')}</Link>
            {s.admission_open && <Link to="/admission" className="g-gold hidden rounded-full px-4 py-2 text-sm font-bold md:inline-block">{t('site_glossy.apply')} ↗</Link>}
            <button ref={toggle} type="button" onClick={() => setOpen(o => !o)} aria-expanded={open} aria-controls="glossy-menu" aria-label={t('public_site.menu')}
              className="g-pill inline-flex h-9 w-9 items-center justify-center rounded-full xl:hidden" data-testid="public-menu-toggle">
              {open ? <X aria-hidden="true" className="h-5 w-5" /> : <Menu aria-hidden="true" className="h-5 w-5" />}
            </button>
          </div>
        </div>
        {open && (
          <>
            <div className="fixed inset-0 -z-10 xl:hidden" aria-hidden="true" onClick={() => setOpen(false)} data-testid="public-menu-backdrop" />
            <nav id="glossy-menu" aria-label={t('public_site.menu')} data-testid="public-menu" className="g-menu absolute inset-x-0 top-full flex max-h-[80vh] flex-col gap-1 overflow-y-auto px-[4%] py-4 xl:hidden">
              {nav.map(([id, k]) => anchor(id, t(`site_glossy.nav.${k}`), 'rounded-[12px] px-3 py-3 font-semibold'))}
              <Link to="/login" onClick={() => setOpen(false)} className="g-pill mt-2 rounded-full px-3 py-3 text-center text-sm font-semibold">{t('site_glossy.login')}</Link>
              {s.admission_open && <Link to="/admission" onClick={() => setOpen(false)} className="g-gold rounded-full px-3 py-3 text-center text-sm font-bold">{t('site_glossy.apply')} ↗</Link>}
            </nav>
          </>
        )}
      </header>

      <main id="home">
        <section className="g-hero py-14 sm:py-20" data-testid="glossy-hero">
          <div className="g-wrap relative z-10 grid items-center gap-10 lg:grid-cols-2">
            <div>
              <span className="g-eyebrow inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm"><span className="g-dot h-2 w-2 rounded-full" />{t('site_glossy.eyebrow')}</span>
              <h1 className="g-h1 mb-4 mt-5 text-4xl font-bold leading-tight sm:text-6xl" dir="auto"><Headline text={s.headline || t('site_glossy.headline')} /></h1>
              <p className="g-hero-p max-w-xl text-base leading-loose sm:text-lg" dir="auto">{s.tagline || t('site_glossy.tagline', { name })}</p>
              <div className="mt-7 flex flex-wrap gap-3">
                {s.admission_open && <Link to="/admission" className="g-gold inline-flex items-center gap-2 rounded-full px-5 py-3 font-bold" data-testid="glossy-apply">{t('site_glossy.apply')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
                <a href="#about" className="g-ghost rounded-full px-5 py-3 font-semibold">{t('site_glossy.discover')}</a>
              </div>
            </div>
            <div className="relative mx-auto min-h-[18rem] w-full max-w-xl sm:min-h-[25rem]">
              <div className="g-photo absolute inset-3 overflow-hidden sm:inset-x-5">
                {s.hero_url ? <img src={s.hero_url} alt="" className="h-full w-full object-cover" />
                  : <div className="g-icon flex h-full w-full items-center justify-center text-6xl" aria-hidden="true">✦</div>}
                <div className="g-overlay absolute inset-x-0 bottom-0 top-[45%]" aria-hidden="true" />
              </div>
              {floats.map((f, n) => (
                <div key={n} className={`g-float g-floaty absolute rounded-[18px] px-4 py-3 ${n ? 'g-floaty-late bottom-8 end-0' : 'start-0 top-10'}`} data-testid="glossy-float">
                  <b className="block text-xl font-extrabold" dir="auto">{f.value}</b><small dir="auto">{f.label}</small>
                </div>
              ))}
            </div>
          </div>
        </section>

        {stats.length > 0 && (
          <div className="g-wrap relative z-20 -mt-9" data-testid="glossy-stats">
            <div className={`grid grid-cols-2 gap-3 ${stats.length > 2 ? 'md:grid-cols-4' : ''}`}>
              {stats.map((x, n) => <div key={n} className="g-card g-stat px-3 py-5 text-center"><b className="block text-2xl font-extrabold" dir="auto">{x.value}</b><span className="g-muted mt-1 block text-sm" dir="auto">{x.label}</span></div>)}
            </div>
          </div>
        )}

        <nav className={`g-wrap g-dock g-card relative z-10 grid grid-cols-2 gap-2 p-3 sm:grid-cols-4 sm:gap-3 sm:p-4 lg:grid-cols-8 ${stats.length ? 'mt-6' : '-mt-9'}`} aria-label={t('site_glossy.dock')} data-testid="glossy-dock">
          {dock.map(([id, k, icon]) => (
            <a key={id} href={`#${id}`} className="g-dock-item min-w-0 rounded-[18px] px-1 py-3 text-center">
              <span className="g-dock-icon mx-auto mb-2 flex h-14 w-14 items-center justify-center rounded-[18px] text-2xl" aria-hidden="true">{icon}</span>
              <b className="text-sm">{t(`site_glossy.dock_items.${k}`)}</b>
            </a>
          ))}
          {facebook && (
            <a href={facebook} target="_blank" rel="noopener noreferrer" className="g-dock-item min-w-0 rounded-[18px] px-1 py-3 text-center">
              <span className="g-dock-icon mx-auto mb-2 flex h-14 w-14 items-center justify-center rounded-[18px] text-2xl font-extrabold" aria-hidden="true">f</span>
              <b className="text-sm">{t('site_glossy.dock_items.facebook')}</b>
            </a>
          )}
        </nav>

        <section className="py-16 sm:py-20" id="why" data-testid="glossy-why">
          <div className="g-wrap">
            {head(t('site_glossy.why_kicker'), t('site_glossy.why_title'), t('site_glossy.why_text'))}
            <div className="grid gap-4 md:grid-cols-3">
              {FEATURES.map(([k, icon]) => (
                <article key={k} className="g-card g-hover g-feature p-6">
                  <span className="g-icon mb-4 flex h-12 w-12 items-center justify-center rounded-[18px] text-2xl" aria-hidden="true">{icon}</span>
                  <h3 className="mb-2 text-lg font-semibold">{t(`site_glossy.why.${k}`)}</h3>
                  <p className="g-muted text-sm leading-relaxed">{t(`site_glossy.why.${k}_text`)}</p>
                </article>
              ))}
            </div>
          </div>
        </section>

        <section id="about" className="g-band py-16 sm:py-20" data-testid="glossy-about">
          <div className="g-wrap grid items-center gap-10 md:grid-cols-2">
            {s.hero_url && <div className="h-72 overflow-hidden rounded-[30px] shadow-card sm:h-[27rem]"><img src={s.hero_url} alt="" className="h-full w-full object-cover" /></div>}
            <div className={s.hero_url ? '' : 'md:col-span-2'}>
              <span className="g-kicker text-xs font-extrabold uppercase">{t('site_glossy.about_kicker')}</span>
              <h2 className="g-h2 mt-2 text-3xl font-bold leading-tight sm:text-4xl">{t('site_glossy.about_title')}</h2>
              <div className="g-muted mt-3 flex flex-col gap-3 leading-loose" dir="auto">
                {(s.about || t('site_glossy.about_text', { name })).split(/\n\s*\n/).map((p, n) => <p key={n} className="whitespace-pre-line">{p}</p>)}
              </div>
              <ul className="mt-5 grid gap-3 sm:grid-cols-2">{CHECKS.map(k => <li key={k} className="g-check text-sm font-semibold">{t(`site_glossy.checks.${k}`)}</li>)}</ul>
              {has.contact && <a href="#contact" className="g-gold mt-6 inline-flex items-center gap-2 rounded-full px-5 py-3 font-bold">{t('site_glossy.learn_more')} ↗</a>}
            </div>
          </div>
        </section>

        {founder && (
          <section id="founder" className="py-16 sm:py-20" data-testid="glossy-founder">
            <div className="g-wrap">
              {head(t('site_glossy.founder_kicker'), t('site_glossy.founder_title'), t('site_glossy.founder_text'))}
              <div className={`g-card grid items-center gap-7 p-5 sm:p-7 ${founder.photo_url ? 'md:grid-cols-[250px_1fr]' : ''}`}>
                {founder.photo_url && <img src={founder.photo_url} alt={founder.name} className="h-60 w-full rounded-[20px] object-cover" />}
                <div>
                  <span className="g-kicker text-xs font-extrabold uppercase" dir="auto">{founder.position || t('site_glossy.founder_kicker')}</span>
                  <h3 className="mt-1 text-2xl font-bold" dir="auto">{founder.name}</h3>
                  {founder.bio && <p className="mt-3 text-lg font-semibold leading-relaxed" dir="auto">“{founder.bio}”</p>}
                </div>
              </div>
            </div>
          </section>
        )}

        {shownTeachers.length > 0 && (
          <section id="teachers" className="g-band py-16 sm:py-20" data-testid="glossy-teachers">
            <div className="g-wrap">
              {head(t('site_glossy.teachers_kicker'), t('site_glossy.teachers_title'), t('site_glossy.teachers_text'))}
              <div className="grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">{shownTeachers.map(p => personCard(p, p.designation, p.subjects?.[0]))}</div>
              <div className="mt-8 text-center"><Link to="/teachers" className="g-ghost inline-flex items-center gap-1 rounded-full px-5 py-3 font-semibold">{t('site_glossy.see_all')} <DirIcon icon="next" className="h-4 w-4" /></Link></div>
            </div>
          </section>
        )}

        {committee.length > 0 && (
          <section id="committee" className="py-16 sm:py-20" data-testid="glossy-committee">
            <div className="g-wrap">
              {head(t('site_glossy.committee_kicker'), t('site_glossy.committee_title'), t('site_glossy.committee_text'))}
              <div className="grid gap-4 md:grid-cols-3">
                {committee.map((p, n) => (
                  <div key={p.id} className="g-card g-hover flex items-center gap-4 p-5">
                    {p.photo_url ? <img src={p.photo_url} alt="" className="h-12 w-12 rounded-full object-cover" />
                      : <span className="g-avatar flex h-12 w-12 shrink-0 items-center justify-center rounded-full font-extrabold" aria-hidden="true">{digits(n + 1, locale)}</span>}
                    <div><h4 className="font-semibold" dir="auto">{p.name}</h4><small className="g-muted" dir="auto">{p.position}</small></div>
                  </div>
                ))}
              </div>
            </div>
          </section>
        )}

        {achievers.length > 0 && (
          <section id="achievers" className="g-band py-16 sm:py-20" data-testid="glossy-achievers">
            <div className="g-wrap">
              {head(t('site_glossy.achievers_kicker'), t('site_glossy.achievers_title'), t('site_glossy.achievers_text'))}
              <div className="grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">{achievers.slice(0, 4).map(a => personCard(a, a.achievement, a.year ? digits(a.year, locale) : null))}</div>
            </div>
          </section>
        )}

        {gallery.length > 0 && (
          <section id="gallery" className="py-16 sm:py-20" data-testid="glossy-gallery">
            <div className="g-wrap">
              {head(t('site_glossy.gallery_kicker'), t('site_glossy.gallery_title'), t('site_glossy.gallery_text'))}
              <div className="g-gallery grid auto-rows-[140px] grid-cols-2 gap-3 md:auto-rows-[190px] md:grid-cols-[1.2fr_1fr_1fr]">
                {gallery.map((g, n) => {
                  const cls = `relative ${n === 0 ? 'row-span-2' : ''}`
                  const inside = <><img src={g.url} alt={g.title} className="h-full w-full object-cover" loading="lazy" /><span className="g-see absolute bottom-3 start-4 font-semibold text-white">{t('site_glossy.see')} ↗</span></>
                  return latest.length > 0 ? <button key={g.key} type="button" className={cls} onClick={() => setShown(n)}>{inside}</button>
                    : <a key={g.key} href={g.url} target="_blank" rel="noopener noreferrer" className={cls}>{inside}</a>
                })}
              </div>
              {latest.length > 0 && <p className="mt-6 text-center"><Link to="/gallery" className="g-ghost inline-flex items-center gap-1 rounded-full px-5 py-3 font-semibold" data-testid="glossy-all-photos">{t('gallery.all')} <DirIcon icon="next" className="h-4 w-4" /></Link></p>}
              {shown !== null && latest[shown] && <Lightbox items={latest} index={shown} onIndex={setShown} onClose={() => setShown(null)} />}
            </div>
          </section>
        )}

        {has.notice && (
          <section id="notice" className="g-band py-16 sm:py-20" data-testid="glossy-notices">
            <div className="g-wrap">
              {head(t('site_glossy.notices_kicker'), t('site_glossy.notices_title'), t('site_glossy.notices_text'))}
              <div className={`grid gap-5 ${notices.length && facebook ? 'md:grid-cols-[1.1fr_.9fr]' : ''}`}>
                {notices.length > 0 && (
                  <div className="g-card p-5">
                    <ul className="flex flex-col">
                      {notices.slice(0, 3).map(n => (
                        <li key={n.id} className="flex gap-4 border-b border-[var(--g-line)] py-4 last:border-0">
                          <time dateTime={n.published_at ?? undefined} title={n.published_at ? fmtDate(n.published_at, locale) : undefined} className="g-date flex h-14 min-w-[3.5rem] flex-col items-center justify-center rounded-[12px] px-1 text-center font-extrabold leading-tight">
                            {n.published_at ? <>{part(n.published_at, locale, { day: 'numeric' })}<small className="text-xs">{part(n.published_at, locale, { month: 'short' })}</small></> : '•'}</time>
                          <div><h4 className="mb-1 font-semibold" dir="auto">{n.title}</h4>{n.excerpt && <p className="g-muted text-sm" dir="auto">{n.excerpt}</p>}</div>
                        </li>
                      ))}
                    </ul>
                    <Link to="/notices" className="g-kicker mt-2 inline-flex items-center gap-1 font-bold">{t('public_site.all_notices')} <DirIcon icon="next" className="h-4 w-4" /></Link>
                  </div>
                )}
                {facebook && (
                  <a href={facebook} target="_blank" rel="noopener noreferrer" className="g-fb flex flex-col gap-3 rounded-[26px] p-6" data-testid="glossy-facebook">
                    <span className="g-fb-icon flex h-14 w-14 items-center justify-center rounded-[12px] text-3xl font-extrabold" aria-hidden="true">f</span>
                    <h3 className="text-2xl font-bold">{t('site_glossy.facebook_title')}</h3>
                    <p className="leading-relaxed opacity-90">{t('site_glossy.facebook_text')}</p>
                    <span className="g-ghost inline-flex w-fit items-center gap-1 rounded-full px-5 py-3 font-semibold">{t('site_glossy.facebook_go')} ↗</span>
                  </a>
                )}
              </div>
            </div>
          </section>
        )}

        {voices.length > 0 && (
          <section id="testimonials" className="py-16 sm:py-20" data-testid="glossy-voices">
            <div className="g-wrap">
              {head(t('site_glossy.voices_kicker'), t('site_glossy.voices_title'), t('site_glossy.voices_text'))}
              <div className="grid gap-4 md:grid-cols-3">
                {voices.slice(0, 3).map(v => (
                  <article key={v.id} className="g-card g-hover g-quote relative p-6 pt-12">
                    <p className="g-muted relative leading-relaxed" dir="auto">“{v.comment}”</p>
                    <b className="mt-3 block text-sm" dir="auto">{v.class_label}</b>
                  </article>
                ))}
              </div>
            </div>
          </section>
        )}

        <section id="admission" className="py-16 sm:py-20" data-testid="glossy-cta">
          <div className="g-wrap">
            <div className="g-cta flex flex-col items-start justify-between gap-6 rounded-[30px] p-7 sm:flex-row sm:items-center sm:p-10">
              <div>
                <span className="g-cta-kicker text-xs font-extrabold uppercase tracking-widest">{t(s.admission_open ? 'site_glossy.cta_open' : 'site_glossy.cta_kicker')}</span>
                <h2 className="mt-2 text-2xl font-bold sm:text-3xl">{t('site_glossy.cta_title')}</h2>
                <p className="mt-2 opacity-90" dir="auto">{s.admission_message || t('site_glossy.cta_text')}</p>
              </div>
              {s.admission_open && <Link to="/admission" className="g-gold inline-flex shrink-0 items-center gap-2 rounded-full px-5 py-3 font-bold">{t('site_glossy.apply')} ↗</Link>}
            </div>
          </div>
        </section>

        {faq.length > 0 && (
          <section id="faq" className="py-16 sm:py-20" data-testid="glossy-faq">
            <div className="g-wrap">
              {head('FAQ', t('site_glossy.faq_title'))}
              <div className="mx-auto max-w-3xl">
                {faq.map((f, n) => (
                  <details key={n} className="g-faq my-2 rounded-[18px] px-5 py-4">
                    <summary className="cursor-pointer font-bold" dir="auto">{f.q}</summary>
                    <p className="g-muted mt-2 whitespace-pre-line leading-relaxed" dir="auto">{f.a}</p>
                  </details>
                ))}
              </div>
            </div>
          </section>
        )}

        {has.contact && (
          <section id="contact" className="pb-16 sm:pb-20" data-testid="glossy-contact">
            <div className="g-wrap">
              {head(t('site_glossy.contact_kicker'), t('site_glossy.contact_title'), t('site_glossy.contact_text'))}
              <div className="grid gap-4 md:grid-cols-3">
                {c.address && <div className="g-card g-hover g-feature p-6"><span className="g-icon mb-4 flex h-12 w-12 items-center justify-center rounded-[18px] text-2xl" aria-hidden="true">📍</span><h3 className="mb-2 font-semibold">{t('site_glossy.address')}</h3><p className="g-muted text-sm" dir="auto">{c.address}</p></div>}
                {phones.length > 0 && <div className="g-card g-hover g-feature p-6"><span className="g-icon mb-4 flex h-12 w-12 items-center justify-center rounded-[18px] text-2xl" aria-hidden="true">☎</span><h3 className="mb-2 font-semibold">{t('site_glossy.phone')}</h3>{phones.map(p => <a key={p} href={`tel:${p}`} className="g-muted block text-sm" dir="ltr">{p}</a>)}</div>}
                {c.email && <div className="g-card g-hover g-feature p-6"><span className="g-icon mb-4 flex h-12 w-12 items-center justify-center rounded-[18px] text-2xl" aria-hidden="true">✉</span><h3 className="mb-2 font-semibold">{t('site_glossy.email')}</h3><a href={`mailto:${c.email}`} className="g-muted break-all text-sm" dir="ltr">{c.email}</a></div>}
              </div>
            </div>
          </section>
        )}

        {has.location && (
          <section id="location" className="g-location py-16 sm:py-20" data-testid="glossy-location">
            <div className="g-wrap">
              {head(t('site_glossy.location_kicker'), t('site_glossy.location_title'))}
              <div className={`grid gap-6 ${embed ? 'lg:grid-cols-[.8fr_1.2fr]' : ''}`}>
                <div className="g-map-copy rounded-[26px] p-7">
                  <div className="text-4xl" aria-hidden="true">📍</div>
                  <h3 className="mt-2 text-2xl font-bold">{t('site_glossy.location_welcome')}</h3>
                  {c.address && <p className="mt-2 leading-relaxed opacity-90" dir="auto">{c.address}</p>}
                  <a href={map || `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(c.address)}`} target="_blank" rel="noopener noreferrer" className="g-gold mt-5 inline-flex items-center gap-1 rounded-full px-5 py-3 font-bold" data-testid="glossy-map">{t('site_glossy.map_go')} ↗</a>
                </div>
                {embed && (
                  <div className="g-map-frame min-h-[22rem] overflow-hidden rounded-[26px]">
                    {mapOn ? <iframe title={t('site_glossy.map_title', { name })} src={embed} loading="lazy" referrerPolicy="no-referrer-when-downgrade" className="block h-full min-h-[22rem] w-full border-0" data-testid="glossy-map-frame" />
                      : <button type="button" onClick={() => setMapOn(true)} className="flex h-full min-h-[22rem] w-full flex-col items-center justify-center gap-2 font-semibold" data-testid="glossy-map-load">
                        <span className="text-4xl" aria-hidden="true">🗺️</span>{t('site_glossy.map_load')}<small className="max-w-xs opacity-80 px-4 text-xs font-normal">{t('site_glossy.map_note')}</small>
                      </button>}
                  </div>
                )}
              </div>
            </div>
          </section>
        )}
      </main>

      <footer className="g-foot pb-5 pt-14" data-testid="glossy-footer">
        <div className="g-wrap">
          <div className="grid grid-cols-2 gap-6 lg:grid-cols-[1.3fr_1fr_1fr_1fr]">
            <div className="col-span-2 lg:col-span-1">
              <div className="flex items-center gap-3 font-bold">
                {site.logo_url ? <img src={site.logo_url} alt="" className="h-11 w-11 rounded-[18px] object-contain" /> : <span className="g-logo flex h-11 w-11 items-center justify-center rounded-[18px] text-xl" aria-hidden="true">✦</span>}
                <strong className="text-lg" dir="auto">{name}</strong>
              </div>
              <p className="mt-3 text-sm leading-loose" dir="auto">{s.tagline || t('site_glossy.foot_text')}</p>
            </div>
            <div className="flex flex-col gap-1 text-sm"><h4 className="mb-2 font-bold">{t('site_glossy.foot_links')}</h4>
              <a href="#about">{t('site_glossy.nav.about')}</a>{has.teachers && <a href="#teachers">{t('site_glossy.nav.teachers')}</a>}<Link to="/notices">{t('site_glossy.dock_items.notices')}</Link>{has.gallery && <a href="#gallery">{t('site_glossy.nav.gallery')}</a>}
            </div>
            <div className="flex flex-col gap-1 text-sm"><h4 className="mb-2 font-bold">{t('site_glossy.foot_family')}</h4>
              <Link to="/admission">{t('site_glossy.foot_admission')}</Link>{has.achievers && <a href="#achievers">{t('site_glossy.dock_items.achievers')}</a>}{has.faq && <a href="#faq">{t('site_glossy.faq_title')}</a>}<Link to="/login">{t('site_glossy.login')}</Link>
            </div>
            <div className="flex flex-col gap-1 text-sm"><h4 className="mb-2 font-bold">{t('site_glossy.nav.contact')}</h4>
              {c.address && <p dir="auto">{c.address}</p>}{phones.map(p => <a key={p} href={`tel:${p}`} dir="ltr">{p}</a>)}{c.email && <a href={`mailto:${c.email}`} dir="ltr" className="break-all">{c.email}</a>}
              {facebook && <a href={facebook} target="_blank" rel="noopener noreferrer">Facebook ↗</a>}
            </div>
          </div>
          <div className="g-foot-line mt-9 flex flex-wrap justify-between gap-3 pt-4 text-xs">
            <span dir="auto">© {name}</span>
            <span className="flex gap-4"><Link to="/privacy" className="underline">{t('legal.privacy')}</Link><Link to="/terms" className="underline">{t('legal.terms')}</Link></span>
          </div>
          <PoweredBy theme={theme} />
        </div>
      </footer>
    </div>
  )
}
