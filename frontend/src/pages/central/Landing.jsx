import { lazy, Suspense, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Users, CalendarCheck, Wallet, FileCheck2, MoreVertical } from 'lucide-react'
import PlatformMark from '../../features/brand/PlatformMark'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtMoney } from '../../i18n/format'
import LanguageSwitcher from '../../layouts/parts/LanguageSwitcher'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'

// D258/D259: the walkable 3D campus is the landing page where it can run; Three.js loads only inside this lazy chunk
const Campus3D = lazy(() => import('../../features/landing/Campus3D'))
const PLAIN_KEY = 'snlms.landing.plain'
// the campus runs only with WebGL and when the visitor has not asked for less motion (D258)
const can3dDevice = () => {
  if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return false
  try { const c = document.createElement('canvas'); return !!(c.getContext('webgl2') || c.getContext('webgl')) } catch { return false }
}

// the first cards of the module grid; the rest open with "see all" (owner's landing brief, 2026-12-09)
const FIRST_MODULES = 8
const BENEFITS = [['f1', Users], ['f2', CalendarCheck], ['f3', Wallet], ['f4', FileCheck2]]
const wrap = 'w-full max-w-[1180px] mx-auto px-4 sm:px-6'
const btn = 'inline-flex items-center justify-center min-h-10 px-4 rounded-token text-sm font-medium motion-safe:transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2'
const primaryBtn = `${btn} bg-primary text-on-primary hover:opacity-90`
const secondaryBtn = `${btn} bg-surface text-primary-fg border border-line hover:bg-primary-soft`
const card = 'bg-surface border border-line rounded-token shadow-card'

// an abstract window of the product: shapes only - no names, numbers or made-up figures
function ProductPreview({ label }) {
  return (
    <div role="img" aria-label={label} className={`${card} w-full overflow-hidden`} data-testid="landing-preview">
      <div className="flex items-center gap-1.5 px-4 py-3 border-b border-line">
        {[0, 1, 2].map(i => <span key={i} className="h-2.5 w-2.5 rounded-full bg-line" />)}
      </div>
      <div className="grid grid-cols-[5rem_1fr] sm:grid-cols-[7rem_1fr] min-h-[15rem]">
        <div className="flex flex-col gap-3 p-3 bg-surface-muted border-e border-line">
          <span className="h-3 rounded-full bg-primary" />
          {[0, 1, 2, 3, 4].map(i => <span key={i} className="h-2.5 rounded-full bg-line" />)}
        </div>
        <div className="flex flex-col gap-3 p-4">
          <span className="h-3.5 w-1/2 rounded-full bg-line" />
          <div className="grid grid-cols-3 gap-2">
            {[0, 1, 2].map(i => <span key={i} className="h-14 rounded-token bg-primary-soft" />)}
          </div>
          {[0, 1, 2, 3].map(i => (
            <div key={i} className="flex items-center gap-2">
              <span className="h-6 w-6 shrink-0 rounded-full bg-surface-muted border border-line" />
              <span className="h-2.5 flex-1 rounded-full bg-line" />
              <span className="h-2.5 w-10 rounded-full bg-primary-soft" />
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}

// D251 LND.2: the SN-LMS landing page on the central host - what it does, the institution types and their modules with each
// module's one price (D47), the promotional video, login and institution registration (only while registration is open)
export default function Landing() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const q = useQuery({ queryKey: ['public', 'platform'], queryFn: () => api.get('/public/platform').then(r => r.data.data) })
  const [type, setType] = useState('school')
  const [allModules, setAllModules] = useState(false)
  const [device3d] = useState(can3dDevice)
  const [three, setThree] = useState(() => device3d && !window.sessionStorage?.getItem(PLAIN_KEY))
  const toPlain = (why) => { if (why === 'user') window.sessionStorage?.setItem(PLAIN_KEY, '1'); setThree(false) }
  const to3d = () => { window.sessionStorage?.removeItem(PLAIN_KEY); setThree(true) }
  const d = q.data
  const current = d?.types.find(x => x.key === type) ?? d?.types[0]
  const label = (x) => x.label[locale] ?? x.label.en
  // one price format: core modules are free; a priced module shows its monthly price; no price row yet says so, never "৳0"
  const price = (m) => m.free ? t('lnd.free')
    : Number(m.monthly_price) > 0 ? t('lnd.per_month', { price: fmtMoney(m.monthly_price, locale) }) : t('lnd.v2.price_unset')
  const shown = current ? (allModules ? current.modules : current.modules.slice(0, FIRST_MODULES)) : []

  const show3d = three && !!d
  return (
    <>
    {show3d && <Suspense fallback={null}><Campus3D data={d} onPlain={toPlain} /></Suspense>}
    {/* the plain page stays in the DOM under the 3D campus, for screen readers and search engines (D259) */}
    <div className={show3d ? 'sr-only' : 'min-h-screen bg-surface-muted text-content overflow-x-hidden'} data-testid="landing">
      <header className="sticky top-0 z-20 bg-surface border-b border-line">
        <div className={`${wrap} flex items-center justify-between gap-2 py-3`}>
          <Link to="/" className="min-w-0 rounded-token focus-visible:outline focus-visible:outline-2"><PlatformMark /></Link>
          <nav className="flex items-center gap-2" aria-label={t('lnd.v2.footer_nav')}>
            <LanguageSwitcher />
            {!three && device3d && (
              <>
                <button type="button" className={`${secondaryBtn} hidden sm:inline-flex`} onClick={to3d} data-action="campus">{t('lnd3d.view_3d')}</button>
                {/* below 640px the 3D link moves into a small menu, so the login button keeps its room */}
                <details className="relative sm:hidden">
                  <summary className="list-none inline-flex items-center justify-center h-10 w-10 rounded-token border border-line cursor-pointer" aria-label={t('lnd.v2.menu')}>
                    <MoreVertical aria-hidden="true" className="h-4 w-4" />
                  </summary>
                  <div className={`${card} absolute end-0 mt-2 p-1 w-44`}>
                    <button type="button" className={`${btn} w-full justify-start text-content hover:bg-primary-soft`} onClick={to3d}>{t('lnd3d.view_3d')}</button>
                  </div>
                </details>
              </>
            )}
            <Link to="/login" className={primaryBtn}>{t('central.login')}</Link>
          </nav>
        </div>
      </header>

      <main className="flex flex-col gap-16 sm:gap-24 py-10 sm:py-16">
        {/* 2. hero */}
        <section className={`${wrap} grid gap-10 lg:grid-cols-2 lg:items-center`} aria-labelledby="lnd-h1">
          <div className="flex flex-col gap-5">
            <p className="text-sm font-medium text-primary-fg">{t('lnd.v2.eyebrow')}</p>
            <h1 id="lnd-h1" className="text-3xl sm:text-4xl lg:text-5xl font-bold leading-tight">{t('lnd.v2.h1')}</h1>
            <p className="text-lg leading-relaxed text-content-muted">{t('lnd.v2.lead')}</p>
            <div className="flex flex-wrap gap-3">
              {device3d
                ? <button type="button" className={primaryBtn} onClick={to3d} data-action="hero-view">{t('lnd.v2.cta_view')}</button>
                : <a href="#lnd-modules" className={primaryBtn} data-action="hero-view">{t('lnd.v2.cta_view')}</a>}
              <a href="#lnd-features" className={secondaryBtn}>{t('lnd.v2.cta_features')}</a>
            </div>
            <p className="text-sm text-content-muted">{t('lnd.v2.for_whom')}</p>
          </div>
          <div className="min-w-0">
            {d?.video ? (
              <div className={`${card} w-full aspect-video overflow-hidden`} data-testid="landing-video">
                <iframe className="w-full h-full" src={d.video.embed_url} title={t('lnd.video')} loading="lazy"
                  allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowFullScreen referrerPolicy="strict-origin-when-cross-origin" />
              </div>
            ) : <ProductPreview label={t('lnd.v2.preview')} />}
          </div>
        </section>

        {/* 3. the four things the platform does */}
        <section id="lnd-features" className={`${wrap} scroll-mt-24`} aria-labelledby="lnd-benefits">
          <h2 id="lnd-benefits" className="sr-only">{t('lnd.v2.benefits')}</h2>
          <ul className="grid gap-4 grid-cols-2 lg:grid-cols-4">
            {BENEFITS.map(([k, Icon]) => (
              <li key={k} className={`${card} flex flex-col sm:flex-row sm:items-center gap-3 p-4`}>
                <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-token bg-primary-soft text-primary-fg"><Icon aria-hidden="true" className="h-5 w-5" /></span>
                <span className="font-medium leading-snug">{t(`lnd.features.${k}`)}</span>
              </li>
            ))}
          </ul>
        </section>

        {q.isPending ? <div className={wrap}><Loader type="page" /></div> : q.isError ? <div className={wrap}><ErrorState onRetry={q.refetch} /></div> : (
          <>
            {/* 4. institution type */}
            <section className={`${wrap} flex flex-col gap-5`} aria-labelledby="lnd-types">
              <div className="flex flex-col gap-2">
                <h2 id="lnd-types" className="text-2xl sm:text-3xl font-bold">{t('lnd.v2.types_title')}</h2>
                <p className="leading-relaxed text-content-muted">{t('lnd.v2.types_hint')}</p>
              </div>
              <div className="grid grid-cols-2 sm:flex sm:flex-wrap gap-2" role="tablist" aria-label={t('lnd.v2.types_title')}>
                {d.types.map(x => {
                  const on = x.key === current.key
                  return (
                    <button key={x.key} type="button" role="tab" aria-selected={on} aria-controls="lnd-modules" onClick={() => { setType(x.key); setAllModules(false) }} data-type={x.key}
                      className={`${btn} ${on ? 'bg-primary text-on-primary' : 'bg-surface text-content border border-line hover:bg-primary-soft'}`}>{label(x)}</button>
                  )
                })}
              </div>
            </section>

            {/* 5. modules and prices of the chosen type */}
            <section id="lnd-modules" className={`${wrap} flex flex-col gap-5 scroll-mt-24`} role="tabpanel" aria-labelledby="lnd-mod-title">
              <div className="flex flex-col gap-2">
                <h2 id="lnd-mod-title" className="text-2xl sm:text-3xl font-bold">{t('lnd.v2.modules_title')}</h2>
                <p className="leading-relaxed text-content-muted">{t('lnd.v2.modules_hint')}</p>
                <p className="text-sm leading-relaxed text-content-muted">{t('lnd.packages_hint')}</p>
              </div>
              <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" data-testid="landing-modules">
                {shown.map(m => (
                  <li key={m.key} className={`${card} flex flex-col gap-2 p-4`}>
                    <span className="font-medium leading-snug">{t(`subscription.module_names.${m.key}`, { defaultValue: m.key })}</span>
                    <span className={`text-sm ${m.free ? 'text-primary-fg font-medium' : 'text-content-muted'}`}>{price(m)}</span>
                  </li>
                ))}
              </ul>
              {current.modules.length > FIRST_MODULES && (
                <div>
                  <button type="button" className={secondaryBtn} aria-expanded={allModules} aria-controls="lnd-modules" onClick={() => setAllModules(v => !v)}>
                    {allModules ? t('lnd.v2.show_less') : t('lnd.v2.show_all', { count: current.modules.length })}
                  </button>
                </div>
              )}
            </section>

            {/* 6. how to start: the registration steps only while registration is open; otherwise say it is not open yet */}
            <section className={`${wrap} flex flex-col gap-5`} aria-labelledby="lnd-steps">
              <h2 id="lnd-steps" className="text-2xl sm:text-3xl font-bold">{t('lnd.v2.steps_title')}</h2>
              {d.signup_open ? (
                <ol className="grid gap-4 md:grid-cols-3">
                  {['step1', 'step2', 'step3'].map((k, i) => (
                    <li key={k} className={`${card} flex items-start gap-3 p-5`}>
                      <span className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary text-on-primary font-bold">{i + 1}</span>
                      <span className="leading-relaxed">{t(`lnd.v2.${k}`)}</span>
                    </li>
                  ))}
                </ol>
              ) : <p className={`${card} p-5 leading-relaxed`}>{t('lnd.v2.signup_soon')}</p>}
              <div>
                <Link to="/learner-signup" className={secondaryBtn}>{t('learner.signup_link')}</Link>
              </div>
            </section>

            {/* 7. final call */}
            <section className={wrap} aria-labelledby="lnd-final">
              <div className={`${card} flex flex-col items-center gap-5 px-6 py-10 text-center`}>
                <h2 id="lnd-final" className="text-2xl sm:text-3xl font-bold">{t('lnd.v2.final_title')}</h2>
                <div className="flex flex-wrap justify-center gap-3">
                  {d.signup_open && <Link to="/signup" className={primaryBtn} data-action="signup">{t('lnd.register')}</Link>}
                  <Link to="/login" className={d.signup_open ? secondaryBtn : primaryBtn}>{t('central.login')}</Link>
                </div>
              </div>
            </section>
          </>
        )}
      </main>

      <footer className="bg-surface border-t border-line">
        <div className={`${wrap} flex flex-col sm:flex-row sm:items-center justify-between gap-4 py-8`}>
          <PlatformMark />
          <nav aria-label={t('lnd.v2.footer_nav')}>
            <ul className="flex flex-wrap gap-x-5 gap-y-2 text-sm">
              <li><Link to="/login" className="underline-offset-4 hover:underline">{t('central.login')}</Link></li>
              {device3d && <li><button type="button" className="underline-offset-4 hover:underline" onClick={to3d}>{t('lnd3d.view_3d')}</button></li>}
              <li><Link to="/learner-signup" className="underline-offset-4 hover:underline">{t('learner.signup_link')}</Link></li>
              <li><Link to="/privacy" className="underline-offset-4 hover:underline">{t('legal.privacy')}</Link></li>
              <li><Link to="/terms" className="underline-offset-4 hover:underline">{t('legal.terms')}</Link></li>
            </ul>
          </nav>
        </div>
      </footer>
    </div>
    </>
  )
}
