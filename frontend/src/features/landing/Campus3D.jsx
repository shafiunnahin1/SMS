import { useEffect, useMemo, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { LayoutList, LogIn, UserPlus } from 'lucide-react'
import DirIcon from '../../components/DirIcon'
import { useLocale } from '../../ui/I18nProvider'
import { fmtMoney, fmtNumber } from '../../i18n/format'
import PlatformMark, { DEFAULT_MARK, usePlatformLogo } from '../brand/PlatformMark'
import LanguageSwitcher from '../../layouts/parts/LanguageSwitcher'
import { PLACE_COLOURS } from '../../theme/campus3d/scene'

// D258/D259: the walkable 3D campus on the SN-LMS landing page. Three.js and the scene load only here, through dynamic
// import(); words drawn on the billboards come from t() and the platform data, and are redrawn when the language changes.
// The page keeps the plain D251 content in the DOM for screen readers and search engines; `onPlain` switches to it.
const FREE_ITEMS = [[0, 0, 0], [1, 1, 1], [0, 0, 0], [0, 0, 0], [0, 0, 0], [0, 0, 0], []]

// every part of the campus counts toward the loading bar, like a game starting: the libraries (three is the heavy one), then the
// scene build and its first frame
const MODULES = [
  [() => import('three'), 50],
  [() => import('three/addons/objects/Sky.js'), 4],
  [() => import('three/addons/postprocessing/EffectComposer.js'), 4],
  [() => import('three/addons/postprocessing/RenderPass.js'), 2],
  [() => import('three/addons/postprocessing/UnrealBloomPass.js'), 4],
  [() => import('three/addons/postprocessing/OutputPass.js'), 2],
  [() => import('three/addons/renderers/CSS3DRenderer.js'), 4],
  [() => import('../../theme/campus3d/scene.js'), 10],
]
const loadLib = (progress) => {
  let done = 0
  return Promise.all(MODULES.map(([load, w]) => load().then(m => { done += w; progress(done); return m })))
    .then(([T, s, ec, rp, ub, op, c3, scene]) => ({
      lib: { T, Sky: s.Sky, EffectComposer: ec.EffectComposer, RenderPass: rp.RenderPass, UnrealBloomPass: ub.UnrealBloomPass, OutputPass: op.OutputPass, CSS3DRenderer: c3.CSS3DRenderer, CSS3DObject: c3.CSS3DObject },
      createCampus: scene.createCampus,
    }))
}

// the game-style start screen: a big counting percentage, a bar and a rotating tip; it fades away once the first frame is drawn
export function LoadingScreen({ target, done, logo = DEFAULT_MARK }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [shown, setShown] = useState(0)
  const [tip, setTip] = useState(0)
  const tips = t('lnd3d.tips', { returnObjects: true })
  useEffect(() => {
    if (shown >= target) return undefined
    const id = setTimeout(() => setShown(v => Math.min(target, v + Math.max(1, Math.round((target - v) / 6)))), 30)
    return () => clearTimeout(id)
  }, [shown, target])
  useEffect(() => { const id = setInterval(() => setTip(v => v + 1), 2600); return () => clearInterval(id) }, [])
  const pct = done ? 100 : shown
  return (
    <div className={`absolute inset-0 z-10 flex flex-col items-center justify-center gap-6 px-6 bg-primary text-on-primary transition-opacity duration-700 ${done ? 'opacity-0 pointer-events-none' : 'opacity-100'}`}
      role="status" aria-live="polite" aria-label={t('lnd3d.loading_pct', { pct: fmtNumber(pct, locale) })} data-testid="campus-loading">
      <span className="inline-flex items-center gap-2"><img src={logo} alt="" className="h-20 w-20 sm:h-24 sm:w-24 shrink-0 rounded-token object-contain" /><span className="text-4xl sm:text-6xl font-bold tracking-wide">SN-LMS</span></span>
      <p className="text-base sm:text-lg">{t('lnd3d.loading')}</p>
      <div className="w-full max-w-md flex flex-col gap-2">
        <div className="h-4 w-full rounded-full border-2 border-surface p-0.5 overflow-hidden">
          <div className="h-full rounded-full bg-surface transition-all duration-200" style={{ width: `${pct}%` }} />
        </div>
        <p className="text-end text-3xl font-bold tabular-nums">{fmtNumber(pct, locale)}%</p>
      </div>
      {Array.isArray(tips) && tips.length > 0 && <p className="max-w-md text-center text-sm">{tips[tip % tips.length]}</p>}
    </div>
  )
}


export default function Campus3D({ data, onPlain }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const host = useRef(null), joy = useRef(null), knob = useRef(null), campus = useRef(null)
  const logo = usePlatformLogo()
  const [ready, setReady] = useState(false)
  const [progress, setProgress] = useState(3)
  const [objective, setObjective] = useState(0)
  const [, setNear] = useState(-1)
  const coarse = typeof window !== 'undefined' && window.matchMedia?.('(pointer: coarse)').matches

  const content = useMemo(() => {
    const domain = data.base_domain
    const places = t('lnd3d.places', { returnObjects: true, domain })
    const rooms = places.map((p, i) => ({ name: p.name, title: p.title, sub: p.sub, items: p.items.map((x, j) => [x, FREE_ITEMS[i][j]]) }))
    const seen = new Map()
    for (const type of data.types) for (const m of type.modules) if (!seen.has(m.key)) seen.set(m.key, m)
    const name = (m) => t(`subscription.module_names.${m.key}`, { defaultValue: m.key })
    const all = [...seen.values()]
    const modules = {
      free: all.filter(m => m.free).map(name),
      paid: all.filter(m => !m.free).map(m => `${name(m)} · ${t('lnd.per_month', { price: fmtMoney(m.monthly_price, locale) })}`),
    }
    const text = {
      brand: 'SN-LMS', schoolName: t('lnd3d.school_name'), primaryName: t('lnd3d.primary_name'), primaryEst: t('lnd3d.primary_est'),
      notice: t('lnd3d.notice'), notes: t('lnd3d.notes', { returnObjects: true }), free: t('lnd.free'), monthly: t('lnd3d.monthly'),
      ctaLine: t('lnd3d.cta_line', { domain }), footer: t('lnd3d.footer', { domain }),
    }
    return { rooms, modules, text }
  }, [t, locale, data])

  useEffect(() => {
    let alive = true
    loadLib(p => alive && setProgress(Math.min(88, p))).then(({ lib, createCampus }) => {
      if (!alive || !host.current) return
      campus.current = createCampus(lib, {
        host: host.current, joyEl: joy.current, knobEl: knob.current, ...content,
        onObjective: setObjective, onNear: setNear, onSlow: () => onPlain('slow'),
      })
      setProgress(95)
      // the first frame is drawn on the next animation frames; only then does the start screen go
      requestAnimationFrame(() => requestAnimationFrame(() => { if (alive) { setProgress(100); setReady(true) } }))
    }).catch(() => alive && onPlain('error'))
    return () => { alive = false; campus.current?.dispose(); campus.current = null }
    // the scene is built once; later language or data changes go through setText below
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  useEffect(() => { campus.current?.setText(content.rooms, content.text, content.modules) }, [content])
  // the promo video plays on the 3D screen while the visitor stands there (place 4)
  const videoUrl = data.video?.embed_url
  // owner, 2026-12-09: the video loads from the start and plays (muted, looping) on the screen; it is seen only where the screen is in view
  const vid = data.video?.id
  const screenUrl = videoUrl && vid ? `${videoUrl}?autoplay=1&mute=1&loop=1&playlist=${vid}&playsinline=1&rel=0` : null
  useEffect(() => { if (ready) campus.current?.showVideo(screenUrl, t('lnd.video')) }, [ready, screenUrl, t])

  const places = content.rooms
  const btn = 'inline-flex items-center justify-center h-10 px-4 rounded-token text-sm font-medium'
  const ico = 'inline-flex items-center justify-center h-10 w-10 sm:w-auto sm:px-4 rounded-token text-sm font-medium'   // a square icon button on phones
  return (
    <div className="fixed inset-0 bg-surface-muted text-content" data-testid="campus-3d">
      <div ref={host} className="absolute inset-0 touch-none" role="img" aria-label={t('lnd3d.scene')} />
      <LoadingScreen target={progress} done={ready} logo={logo} />

      <header className="absolute inset-x-0 top-0 flex flex-wrap items-center justify-between gap-2 px-4 py-3">
        <PlatformMark className="px-2 py-1 rounded-token bg-surface" size="h-8 w-8" />
        <div className="flex items-center gap-2">
          <LanguageSwitcher className="bg-surface text-content px-2 h-10 rounded-token" />
          {/* owner 2026-12-11: on phones these show only their icon (the name stays as the accessible label), so the bar keeps one row */}
          <button type="button" className={`${ico} bg-surface text-content`} onClick={() => onPlain('user')} data-action="plain" aria-label={t('lnd3d.normal_view')} title={t('lnd3d.normal_view')}>
            <LayoutList aria-hidden="true" className="h-5 w-5 shrink-0 sm:hidden" /><span className="hidden sm:inline">{t('lnd3d.normal_view')}</span></button>
          <Link to="/login" className={`${ico} bg-surface text-primary-fg`} aria-label={t('central.login')} title={t('central.login')}>
            <DirIcon icon={LogIn} className="h-5 w-5 shrink-0 sm:hidden" /><span className="hidden sm:inline">{t('central.login')}</span></Link>
          {data.signup_open && <Link to="/signup" className={`${ico} bg-primary text-on-primary`} aria-label={t('lnd.register')} title={t('lnd.register')}>
            <UserPlus aria-hidden="true" className="h-5 w-5 shrink-0 sm:hidden" /><span className="hidden sm:inline">{t('lnd.register')}</span></Link>}
        </div>
      </header>

      {ready && (
        <p className="absolute top-20 sm:top-[4.5rem] start-4 flex items-center gap-2 px-3 py-1.5 rounded-full bg-surface text-sm shadow font-medium" data-testid="campus-objective">
          <span className="w-2.5 h-2.5 rounded-full" style={{ background: PLACE_COLOURS[objective] }} aria-hidden="true" />
          {t('lnd3d.objective', { name: places[objective].name })}
        </p>
      )}

      <div ref={joy} className={`${coarse ? 'block' : 'hidden'} absolute inset-x-0 mx-auto bottom-24 w-[104px] h-[104px] rounded-full border-2 border-border bg-surface-muted opacity-70 touch-none`} aria-label={t('lnd3d.joystick')}>
        <i ref={knob} className="absolute inset-0 m-auto w-11 h-11 rounded-full bg-surface" />
      </div>

      <nav className="absolute inset-x-0 bottom-0 flex items-center justify-between sm:justify-center gap-3 p-4 bg-surface sm:bg-transparent" aria-label={t('lnd3d.next')}>
        <button type="button" className={`${btn} bg-surface text-content border border-border`} onClick={() => campus.current?.prev()}>{t('lnd3d.prev')}</button>
        <div className="hidden sm:flex gap-1.5 px-2.5 py-2 rounded-full bg-surface-muted">
          {places.map((p, i) => (
            <button key={i} type="button" aria-label={t('lnd3d.go_to', { name: p.name })} aria-current={i === objective}
              className={`w-7 h-7 rounded-full border-2 border-border ${i === objective ? 'bg-primary' : 'bg-surface'}`} onClick={() => campus.current?.goTo(i)} />
          ))}
        </div>
        <button type="button" className={`${btn} bg-primary text-on-primary`} onClick={() => campus.current?.next()} data-action="next">{t('lnd3d.next')}</button>
      </nav>
    </div>
  )
}
