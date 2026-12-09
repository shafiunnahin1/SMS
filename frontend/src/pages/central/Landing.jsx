import { lazy, Suspense, useState } from 'react'
import PlatformMark from '../../features/brand/PlatformMark'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtMoney } from '../../i18n/format'
import LanguageSwitcher from '../../layouts/parts/LanguageSwitcher'
import Card from '../../components/Card'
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

// D251 LND.2: the SN-LMS landing page on the central host - what it does, the institution types and their modules with each
// module's one price (D47), the promotional video, login and institution registration
export default function Landing() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const q = useQuery({ queryKey: ['public', 'platform'], queryFn: () => api.get('/public/platform').then(r => r.data.data) })
  const [type, setType] = useState('school')
  const [device3d] = useState(can3dDevice)
  const [three, setThree] = useState(() => device3d && !window.sessionStorage?.getItem(PLAIN_KEY))
  const toPlain = (why) => { if (why === 'user') window.sessionStorage?.setItem(PLAIN_KEY, '1'); setThree(false) }
  const to3d = () => { window.sessionStorage?.removeItem(PLAIN_KEY); setThree(true) }
  const d = q.data
  const current = d?.types.find(x => x.key === type) ?? d?.types[0]
  const label = (x) => x.label[locale] ?? x.label.en
  const btn = 'inline-flex items-center h-10 px-4 rounded-token text-sm font-medium'

  const show3d = three && !!d
  return (
    <>
    {show3d && <Suspense fallback={null}><Campus3D data={d} onPlain={toPlain} /></Suspense>}
    {/* the plain page stays in the DOM under the 3D campus, for screen readers and search engines (D259) */}
    <div className={show3d ? 'sr-only' : 'min-h-screen bg-surface-muted text-content'} data-testid="landing">
      <header className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 bg-surface border-b border-border">
        <PlatformMark />
        <div className="flex items-center gap-2">
          <LanguageSwitcher />
          {!three && device3d && <button type="button" className={`${btn} text-primary-fg hover:bg-primary-soft`} onClick={to3d} data-action="campus">{t('lnd3d.view_3d')}</button>}
          <Link to="/login" className={`${btn} text-primary-fg hover:bg-primary-soft`}>{t('central.login')}</Link>
          {d?.signup_open && <Link to="/signup" className={`${btn} bg-primary text-on-primary hover:opacity-90`} data-action="signup">{t('lnd.register')}</Link>}
        </div>
      </header>

      <main className="max-w-5xl mx-auto flex flex-col gap-8 px-4 py-8">
        <section className="flex flex-col items-center gap-3 text-center">
          <h1 className="text-2xl sm:text-3xl font-bold">{t('lnd.headline')}</h1>
          <p className="text-content-muted max-w-2xl">{t('central.tagline')}</p>
          <ul className="flex flex-wrap justify-center gap-2 text-sm">
            {['f1', 'f2', 'f3', 'f4'].map(k => <li key={k} className="px-3 py-1 rounded-token bg-primary-soft text-primary-fg">{t(`lnd.features.${k}`)}</li>)}
          </ul>
        </section>

        {q.isPending ? <Loader type="page" /> : q.isError ? <ErrorState onRetry={q.refetch} /> : (
          <>
            {d.video && (
              <section className="w-full aspect-video rounded-token overflow-hidden bg-surface" data-testid="landing-video">
                <iframe className="w-full h-full" src={d.video.embed_url} title={t('lnd.video')} loading="lazy"
                  allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowFullScreen referrerPolicy="strict-origin-when-cross-origin" />
              </section>
            )}

            <section className="flex flex-col gap-3">
              <h2 className="text-xl font-semibold">{t('lnd.who')}</h2>
              <div className="flex flex-wrap gap-2" role="tablist">
                {d.types.map(x => (
                  <button key={x.key} type="button" role="tab" aria-selected={x.key === current.key} onClick={() => setType(x.key)} data-type={x.key}
                    className={`${btn} ${x.key === current.key ? 'bg-primary text-on-primary' : 'bg-surface text-content hover:bg-primary-soft'}`}>{label(x)}</button>
                ))}
              </div>
              <Card className="flex flex-col gap-3">
                <p className="text-sm text-content-muted">{t('lnd.packages_hint')}</p>
                <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3" data-testid="landing-modules">
                  {current.modules.map(m => (
                    <li key={m.key} className="flex items-center justify-between gap-2 px-3 py-2 rounded-token bg-surface-muted text-sm">
                      <span>{t(`subscription.module_names.${m.key}`, { defaultValue: m.key })}</span>
                      <span className={m.free ? 'text-primary-fg font-medium' : 'text-content-muted'}>
                        {m.free ? t('lnd.free') : t('lnd.per_month', { price: fmtMoney(m.monthly_price, locale) })}
                      </span>
                    </li>
                  ))}
                </ul>
              </Card>
            </section>

            <section className="flex flex-col items-center gap-3 text-center">
              <h2 className="text-xl font-semibold">{t('lnd.start_title')}</h2>
              <p className="text-sm text-content-muted max-w-xl">{t('lnd.start_hint', { domain: d.base_domain })}</p>
              <div className="flex flex-wrap justify-center gap-2">
                {d.signup_open
                  ? <Link to="/signup" className={`${btn} bg-primary text-on-primary hover:opacity-90`}>{t('lnd.register')}</Link>
                  : <p className="text-sm text-content-muted">{t('central.signup_soon')}</p>}
                <Link to="/learner-signup" className={`${btn} text-primary-fg hover:bg-primary-soft`}>{t('learner.signup_link')}</Link>
              </div>
            </section>
          </>
        )}
      </main>
    </div>
    </>
  )
}
