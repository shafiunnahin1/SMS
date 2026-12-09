import { useEffect, useMemo, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useLocale } from '../../ui/I18nProvider'
import { fmtMoney } from '../../i18n/format'
import LanguageSwitcher from '../../layouts/parts/LanguageSwitcher'
import { PLACE_COLOURS } from '../../theme/campus3d/scene'

// D258/D259: the walkable 3D campus on the SN-LMS landing page. Three.js and the scene load only here, through dynamic
// import(); words drawn on the billboards come from t() and the platform data, and are redrawn when the language changes.
// The page keeps the plain D251 content in the DOM for screen readers and search engines; `onPlain` switches to it.
const FREE_ITEMS = [[0, 0, 0], [1, 1, 1], [0, 0, 0], [0, 0, 0], [0, 0, 0], [0, 0, 0], []]

const loadLib = () => Promise.all([
  import('three'),
  import('three/addons/objects/Sky.js'),
  import('three/addons/postprocessing/EffectComposer.js'),
  import('three/addons/postprocessing/RenderPass.js'),
  import('three/addons/postprocessing/UnrealBloomPass.js'),
  import('three/addons/postprocessing/OutputPass.js'),
  import('../../theme/campus3d/scene.js'),
]).then(([T, s, ec, rp, ub, op, scene]) => ({
  lib: { T, Sky: s.Sky, EffectComposer: ec.EffectComposer, RenderPass: rp.RenderPass, UnrealBloomPass: ub.UnrealBloomPass, OutputPass: op.OutputPass },
  createCampus: scene.createCampus,
}))

export default function Campus3D({ data, onPlain }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const host = useRef(null), joy = useRef(null), knob = useRef(null), campus = useRef(null)
  const [ready, setReady] = useState(false)
  const [objective, setObjective] = useState(0)
  const [near, setNear] = useState(-1)
  const [video, setVideo] = useState(false)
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
    loadLib().then(({ lib, createCampus }) => {
      if (!alive || !host.current) return
      campus.current = createCampus(lib, {
        host: host.current, joyEl: joy.current, knobEl: knob.current, ...content,
        onObjective: setObjective, onNear: setNear, onSlow: () => onPlain('slow'),
      })
      setReady(true)
    }).catch(() => alive && onPlain('error'))
    return () => { alive = false; campus.current?.dispose(); campus.current = null }
    // the scene is built once; later language or data changes go through setText below
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  useEffect(() => { campus.current?.setText(content.rooms, content.text, content.modules) }, [content])
  useEffect(() => { campus.current?.setPaused(video) }, [video])

  const places = content.rooms
  const btn = 'inline-flex items-center justify-center h-10 px-4 rounded-token text-sm font-medium'
  return (
    <div className="fixed inset-0 bg-surface-muted text-content" data-testid="campus-3d">
      <div ref={host} className="absolute inset-0 touch-none" role="img" aria-label={t('lnd3d.scene')} />
      {!ready && <p className="absolute inset-0 flex items-center justify-center text-content-muted" role="status">{t('lnd3d.loading')}</p>}

      <header className="absolute inset-x-0 top-0 flex flex-wrap items-center justify-between gap-2 px-4 py-3">
        <span className="px-3 py-1 rounded-token bg-surface text-lg font-bold text-primary-fg">SN-LMS</span>
        <div className="flex items-center gap-2">
          <LanguageSwitcher />
          <button type="button" className={`${btn} bg-surface text-content`} onClick={() => onPlain('user')} data-action="plain">{t('lnd3d.normal_view')}</button>
          <Link to="/login" className={`${btn} bg-surface text-primary-fg`}>{t('central.login')}</Link>
          {data.signup_open && <Link to="/signup" className={`${btn} bg-primary text-on-primary`}>{t('lnd.register')}</Link>}
        </div>
      </header>

      {ready && (
        <p className="absolute top-16 start-4 flex items-center gap-2 px-3 py-1.5 rounded-full bg-surface text-sm shadow font-medium" data-testid="campus-objective">
          <span className="w-2.5 h-2.5 rounded-full" style={{ background: PLACE_COLOURS[objective] }} aria-hidden="true" />
          {t('lnd3d.objective', { name: places[objective].name })}
        </p>
      )}

      {ready && near === 4 && data.video && (
        <button type="button" className={`${btn} absolute inset-x-0 mx-auto top-1/3 w-max bg-primary text-on-primary`} onClick={() => setVideo(true)}>{t('lnd.video')}</button>
      )}
      {video && (
        <div className="absolute inset-0 flex items-center justify-center p-4 bg-surface-muted" role="dialog" aria-label={t('lnd.video')}>
          <div className="w-full max-w-3xl flex flex-col gap-2">
            <button type="button" className={`${btn} self-end bg-surface text-content`} onClick={() => setVideo(false)}>{t('lnd3d.view_3d')}</button>
            <div className="aspect-video rounded-token overflow-hidden bg-surface">
              <iframe className="w-full h-full" src={data.video.embed_url} title={t('lnd.video')} loading="lazy"
                allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowFullScreen referrerPolicy="strict-origin-when-cross-origin" />
            </div>
          </div>
        </div>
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
