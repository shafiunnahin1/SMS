import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import DirIcon from '../../components/DirIcon'

const WORDS = ['curiosity', 'care', 'discipline', 'potential', 'together']

// D326 WEBD.1: the "modern" public home page after the owner's sample - a hero with a tilted 3D-style picture card (CSS only: no
// three.js, no outside CDN, G7), a running word strip, a rail of cards (teachers, notices, admission), a note for families with the
// latest notices, a gallery (the hero picture and photos of teachers who agreed to be shown, D286) and a closing call to action.
// Colours, font and radius come from the institution's theme; names, pictures and texts from its own data; motion is CSS and stops
// for reduced-motion users (index.css). Institution text is always plain text.
export default function ModernHome({ site }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const s = site.settings
  const teachers = useQuery({ queryKey: ['public', 'teachers'], retry: false, queryFn: () => api.get('/public/teachers').then(r => r.data.data) })
  const gallery = [
    ...(s.hero_url ? [{ key: 'hero', url: s.hero_url, title: site.name, note: t('site_modern.gallery_place') }] : []),
    ...(teachers.data ?? []).filter(p => p.photo_url).slice(0, 8).map(p => ({ key: `t${p.id}`, url: p.photo_url, title: p.name, note: p.designation || t('site_modern.gallery_teacher') })),
  ]
  const [tilt, setTilt] = useState({ x: 0, y: 0 })
  const move = (e) => {
    if (e.pointerType === 'touch') return
    const b = e.currentTarget.getBoundingClientRect()
    setTilt({ x: ((e.clientX - b.left) / b.width - 0.5) * 2, y: ((e.clientY - b.top) / b.height - 0.5) * 2 })
  }
  const rail = useRef(null)
  const scroll = (dir) => rail.current?.scrollBy({ left: dir * rail.current.clientWidth * 0.8, behavior: 'smooth' })
  const [slide, setSlide] = useState(0)
  const cards = [
    { to: '/teachers', num: '01', title: t('site_modern.card_people'), text: t('site_modern.card_people_text') },
    { to: '/notices', num: '02', title: t('site_modern.card_updates'), text: t('site_modern.card_updates_text') },
    { to: '/admission', num: '03', title: t('site_modern.card_admission'), text: t('site_modern.card_admission_text') },
  ]
  return (
    <div className="flex flex-col gap-10" data-testid="modern-home">
      <section className="grid items-center gap-8 lg:grid-cols-2" data-testid="modern-hero">
        <div className="flex flex-col gap-4">
          <p className="text-sm font-semibold uppercase tracking-wide text-primary-fg">{t('site_modern.eyebrow')}</p>
          <h1 className="text-3xl font-bold leading-tight sm:text-5xl" dir="auto">{s.headline || t('site_modern.headline')}</h1>
          <p className="text-lg text-content-muted" dir="auto">{s.tagline || t('site_modern.tagline', { name: site.name })}</p>
          <div className="flex flex-wrap gap-3">
            {s.admission_open && <Link to="/admission" className="inline-flex h-11 items-center gap-2 rounded-token bg-primary px-5 font-semibold text-on-primary" data-testid="modern-apply">{t('public_site.apply')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
            <Link to="/teachers" className="inline-flex h-11 items-center gap-2 rounded-token border border-line bg-surface px-5 font-semibold">{t('site_modern.our_teachers')} <DirIcon icon="next" className="h-4 w-4" /></Link>
          </div>
        </div>
        <div className="site-scene" onPointerMove={move} onPointerLeave={() => setTilt({ x: 0, y: 0 })}>
          <div className="site-tilt relative overflow-hidden rounded-token bg-primary text-on-primary shadow-card" style={{ '--tilt-x': `${(-tilt.y * 5).toFixed(2)}deg`, '--tilt-y': `${(tilt.x * 7).toFixed(2)}deg` }}>
            {s.hero_url ? <img src={s.hero_url} alt="" className="h-72 w-full object-cover opacity-90 sm:h-96" />
              : <div className="flex h-72 items-center justify-center text-6xl sm:h-96" aria-hidden="true">✳</div>}
            <div className="absolute inset-x-4 bottom-4 rounded-token bg-surface p-3 text-content shadow-card">
              <p className="text-xs text-content-muted">{t('site_modern.scene_note')}</p>
              <p className="font-semibold" dir="auto">{site.name}</p>
            </div>
          </div>
        </div>
      </section>

      <div className="site-ticker overflow-hidden rounded-token bg-primary py-3 text-on-primary" aria-hidden="true">
        <div className="site-ticker-inner flex w-max gap-6 whitespace-nowrap font-semibold">
          {[0, 1].map(n => WORDS.map(w => <span key={`${n}${w}`} className="flex gap-6"><span>{t(`site_modern.words.${w}`)}</span><span>✳</span></span>))}
        </div>
      </div>

      <section className="flex flex-col gap-4" data-testid="modern-rail">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="text-sm font-semibold uppercase tracking-wide text-primary-fg">{t('site_modern.explore')}</p>
            <h2 className="text-2xl font-bold">{t('site_modern.rail_title')}</h2>
            <p className="text-content-muted">{t('site_modern.rail_text')}</p>
          </div>
          <div className="flex gap-2">
            <button type="button" onClick={() => scroll(-1)} className="h-10 w-10 rounded-token border border-line bg-surface" aria-label={t('site_modern.previous')}><DirIcon icon="prev" className="mx-auto h-4 w-4" /></button>
            <button type="button" onClick={() => scroll(1)} className="h-10 w-10 rounded-token border border-line bg-surface" aria-label={t('site_modern.next')}><DirIcon icon="next" className="mx-auto h-4 w-4" /></button>
          </div>
        </div>
        <div ref={rail} className="flex snap-x gap-4 overflow-x-auto pb-2">
          {cards.map(c => (
            <Link key={c.to} to={c.to} className="site-card flex min-w-[16rem] flex-1 snap-start flex-col gap-2 rounded-token border border-line bg-surface p-5 shadow-card">
              <span className="text-xs font-semibold text-content-muted">{c.num}</span>
              <h3 className="text-lg font-semibold">{c.title}</h3>
              <p className="text-sm text-content-muted">{c.text}</p>
            </Link>
          ))}
        </div>
      </section>

      <section className="rounded-token bg-primary-soft p-6" data-testid="modern-note">
        <p className="text-sm font-semibold uppercase tracking-wide text-primary-fg">{t('site_modern.families')}</p>
        <p className="mt-1 text-lg">{t('site_modern.families_text')}</p>
        {site.notices?.length > 0 && (
          <ul className="mt-3 flex flex-col gap-1">
            {site.notices.slice(0, 3).map(n => <li key={n.id} className="flex flex-wrap justify-between gap-2"><span dir="auto">{n.title}</span><span className="text-sm text-content-muted">{fmtDate(n.published_at, locale)}</span></li>)}
          </ul>
        )}
        <Link to="/notices" className="mt-3 inline-flex items-center gap-1 font-semibold underline">{t('public_site.all_notices')} <DirIcon icon="next" className="h-4 w-4" /></Link>
      </section>

      {gallery.length > 0 && (
        <section className="flex flex-col gap-4" data-testid="modern-gallery">
          <div>
            <p className="text-sm font-semibold uppercase tracking-wide text-primary-fg">{t('site_modern.gallery_eyebrow')}</p>
            <h2 className="text-2xl font-bold">{t('site_modern.gallery_title')}</h2>
          </div>
          <figure className="overflow-hidden rounded-token border border-line bg-surface shadow-card">
            <img src={gallery[Math.min(slide, gallery.length - 1)].url} alt={gallery[Math.min(slide, gallery.length - 1)].title} className="h-72 w-full object-cover sm:h-96" />
            <figcaption className="p-3"><p className="font-semibold" dir="auto">{gallery[Math.min(slide, gallery.length - 1)].title}</p><p className="text-sm text-content-muted" dir="auto">{gallery[Math.min(slide, gallery.length - 1)].note}</p></figcaption>
          </figure>
          {gallery.length > 1 && (
            <div className="flex flex-wrap justify-center gap-2">
              {gallery.map((g, n) => <button key={g.key} type="button" onClick={() => setSlide(n)} aria-label={g.title} aria-current={n === slide} className={`h-3 w-3 rounded-full ${n === slide ? 'bg-primary' : 'bg-line'}`} />)}
            </div>
          )}
        </section>
      )}

      <section className="flex flex-col items-start gap-3 rounded-token bg-primary p-8 text-on-primary" data-testid="modern-cta">
        <h2 className="text-2xl font-bold">{t('site_modern.cta_title')}</h2>
        <p>{t('site_modern.cta_text')}</p>
        {s.admission_open && <Link to="/admission" className="inline-flex h-11 items-center gap-2 rounded-token bg-surface px-5 font-semibold text-content">{t('site_modern.cta_button')} <DirIcon icon="next" className="h-4 w-4" /></Link>}
      </section>
    </div>
  )
}
