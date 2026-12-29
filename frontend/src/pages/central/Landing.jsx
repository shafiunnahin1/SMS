import { lazy, Suspense, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Users, CalendarCheck, Wallet, FileCheck2, MoreVertical, GraduationCap, MessageSquare, LifeBuoy } from 'lucide-react'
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

// owner's landing brief (2026-12-10): the existing modules in four groups, three cards each until "see all"; a module not
// listed falls into the last group. Nothing is added to the list: only modules the API sends are shown.
const FIRST_PER_GROUP = 3
const GROUPS = [
  ['academic', GraduationCap, ['students', 'enrollments', 'exams', 'result_sheets', 'routine', 'syllabus', 'homework', 'academic_calendar', 'promotion_tc',
    'admit_card', 'id_cards', 'certificates', 'question_bank', 'quiz', 'online_quiz', 'online_class', 'admission_cycle', 'leads', 'hifz', 'library', 'scholarships', 'alumni']],
  ['attend', MessageSquare, ['attendance', 'sms', 'notices', 'period_attendance', 'teacher_attendance', 'attendance_devices', 'student_leave', 'parent_meeting',
    'events', 'public_site', 'behavior', 'health', 'risk_alerts']],
  ['money', Wallet, ['fees', 'online_payment', 'expenses', 'fee_installment', 'cashbook', 'accounting', 'donations', 'hr_payroll', 'teacher_payouts', 'inventory']],
  ['admin', LifeBuoy, ['reports', 'data_migration', 'support', 'analytics', 'ai_assistant', 'substitution', 'transport', 'hostel', 'visitors', 'multi_branch', 'cpd']],
]
const groupOf = (key) => GROUPS.find(([, , keys]) => keys.includes(key))?.[0] ?? 'admin'
const orderIn = (key) => { const g = GROUPS.find(([, , keys]) => keys.includes(key)); return g ? g[2].indexOf(key) : 999 }
const BENEFITS = [['f1', Users], ['f2', CalendarCheck], ['f3', Wallet], ['f4', FileCheck2]]
const wrap = 'w-full max-w-[1200px] mx-auto px-4 sm:px-6'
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

// D289 PUBDOC.1: static file built by docs/pricing/brochure/build_brochure.py
const BROCHURE = '/downloads/snlms-brochure-bn.pdf'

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
  // one price format: a free module (subscriptions.free_modules, D272) is free, a module with a price row shows its monthly price;
  // "৳0" without a price row is not a confirmed price, so nothing is said about it (owner's brief, 2026-12-10)
  const price = (m) => m.free ? t('lnd.free') : Number(m.monthly_price) > 0 ? t('lnd.per_month', { price: fmtMoney(m.monthly_price, locale) }) : null
  const groups = current ? GROUPS.map(([k, Icon]) => {
    const all = current.modules.filter(m => groupOf(m.key) === k).sort((a, b) => orderIn(a.key) - orderIn(b.key))
    return { k, Icon, items: allModules ? all : all.slice(0, FIRST_PER_GROUP) }
  }).filter(g => g.items.length) : []
  const hidden = current ? current.modules.length - groups.reduce((n, g) => n + g.items.length, 0) : 0

  const show3d = three && !!d
  return (
    <>
    {show3d && <Suspense fallback={null}><Campus3D data={d} onPlain={toPlain} /></Suspense>}
    {/* the plain page stays in the DOM under the 3D campus, for screen readers and search engines (D259) */}
    <div className={show3d ? 'sr-only' : 'min-h-screen bg-surface-muted text-content overflow-x-hidden'} data-testid="landing">
      <header className="sticky top-0 z-20 bg-surface border-b border-line shadow-card">
        <div className={`${wrap} flex items-center justify-between gap-2 py-3`}>
          <Link to="/" className="min-w-0 rounded-token focus-visible:outline focus-visible:outline-2"><PlatformMark size="h-10 w-10" wordClass="text-xl font-bold text-content" /></Link>
          <nav className="flex items-center gap-2" aria-label={t('lnd.v2.footer_nav')}>
            <LanguageSwitcher />
            {/* D289 PUBDOC.1: the brochure PDF for head teachers and committees (central host only); no room on a phone header */}
            <a href={BROCHURE} download className={`${secondaryBtn} hidden lg:inline-flex`} data-action="brochure-header">{t('lnd.v2.brochure_nav')}</a>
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
        <section className={`${wrap} grid gap-10 lg:grid-cols-[11fr_9fr] lg:items-center`} aria-labelledby="lnd-h1">
          <div className="flex flex-col gap-5">
            <p className="text-sm font-medium text-primary-fg">{t('lnd.v2.eyebrow')}</p>
            <h1 id="lnd-h1" className="text-3xl sm:text-4xl lg:text-5xl font-bold leading-tight">{t('lnd.v2.h1')}</h1>
            <p className="text-lg leading-relaxed text-content-muted">{t('lnd.v2.lead')}</p>
            <div className="flex flex-col sm:flex-row gap-3">
              {device3d
                ? <button type="button" className={`${primaryBtn} min-h-12 px-6`} onClick={to3d} data-action="hero-view">{t('lnd.v2.cta_view')}</button>
                : <a href="#lnd-modules" className={`${primaryBtn} min-h-12 px-6`} data-action="hero-view">{t('lnd.v2.cta_view')}</a>}
              <a href="#lnd-modules" className={`${secondaryBtn} min-h-12 px-6`}>{t('lnd.v2.cta_features')}</a>
            </div>
            <p className="text-sm text-content-muted">{t('lnd.v2.for_whom')}</p>
          </div>
          {/* the hero always shows the abstract product window; the Super Admin's video, if any, sits small further down */}
          <div className="min-w-0"><ProductPreview label={t('lnd.v2.preview')} /></div>
        </section>

        {/* 3. the four things the platform does */}
        <section id="lnd-features" className={`${wrap} scroll-mt-24`} aria-labelledby="lnd-benefits">
          <h2 id="lnd-benefits" className="sr-only">{t('lnd.v2.benefits')}</h2>
          <ul className="grid gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-4">
            {BENEFITS.map(([k, Icon]) => (
              <li key={k} className={`${card} flex flex-col gap-3 p-5`}>
                <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-token bg-primary-soft text-primary-fg"><Icon aria-hidden="true" className="h-5 w-5" /></span>
                <h3 className="font-semibold leading-snug">{t(`lnd.features.${k}`)}</h3>
                <p className="text-sm leading-relaxed text-content-muted">{t(`lnd.v2.${k}_desc`)}</p>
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
              <div className="grid grid-cols-2 lg:grid-cols-4 gap-3" role="tablist" aria-label={t('lnd.v2.types_title')}>
                {d.types.map(x => {
                  const on = x.key === current.key
                  return (
                    <button key={x.key} type="button" role="tab" aria-selected={on} aria-controls="lnd-modules" onClick={() => { setType(x.key); setAllModules(false) }} data-type={x.key}
                      className={`${btn} min-h-12 text-base ${on ? 'bg-primary text-on-primary shadow-card' : 'bg-surface text-content border border-line hover:bg-primary-soft'}`}>{label(x)}</button>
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
                <p className="flex flex-col gap-1">
                  <a href={BROCHURE} download className="font-semibold text-primary-fg underline underline-offset-4 rounded-token focus-visible:outline focus-visible:outline-2" data-action="brochure">{t('lnd.v2.brochure_link')}</a>
                  <span className="text-sm text-content-muted">{t('lnd.v2.brochure_hint')}</span>
                </p>
              </div>
              <div className="grid gap-4 md:grid-cols-2" data-testid="landing-modules">
                {groups.map(({ k, Icon, items }) => (
                  <div key={k} className={`${card} flex flex-col gap-3 p-5`} data-group={k}>
                    <h3 className="flex items-center gap-2 text-lg font-semibold">
                      <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-token bg-primary-soft text-primary-fg"><Icon aria-hidden="true" className="h-5 w-5" /></span>
                      {t(`lnd.v2.groups.${k}`)}
                    </h3>
                    <ul className="flex flex-col divide-y divide-line">
                      {items.map(m => {
                        const p = price(m)
                        return (
                          <li key={m.key} className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2.5">
                            <span className="leading-snug">{t(`subscription.module_names.${m.key}`, { defaultValue: m.key })}</span>
                            {p && <span className={`text-sm ${m.free ? 'text-primary-fg font-medium' : 'text-content-muted'}`}>{p}</span>}
                          </li>
                        )
                      })}
                    </ul>
                  </div>
                ))}
              </div>
              {(hidden > 0 || allModules) && (
                <div>
                  <button type="button" className={secondaryBtn} aria-expanded={allModules} aria-controls="lnd-modules" onClick={() => setAllModules(v => !v)}>
                    {allModules ? t('lnd.v2.show_less') : t('lnd.v2.show_all', { count: current.modules.length })}
                  </button>
                </div>
              )}
            </section>

            {/* 6. registration: the truth as it is - the steps and the button only while registration is open */}
            <section className={wrap} aria-labelledby="lnd-signup">
              <div className={`${card} flex flex-col gap-5 p-6 sm:p-8`}>
                <h2 id="lnd-signup" className="text-2xl sm:text-3xl font-bold">{t('lnd.v2.signup_status')}</h2>
                {d.signup_open ? (
                  <ol className="grid gap-4 md:grid-cols-3">
                    {['step1', 'step2', 'step3'].map((k, i) => (
                      <li key={k} className="flex items-start gap-3">
                        <span className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary text-on-primary font-bold">{i + 1}</span>
                        <span className="leading-relaxed">{t(`lnd.v2.${k}`)}</span>
                      </li>
                    ))}
                  </ol>
                ) : <p className="text-lg leading-relaxed" data-testid="landing-signup-soon">{t('lnd.v2.signup_soon')}</p>}
                <div className="flex flex-col sm:flex-row flex-wrap gap-3">
                  {d.signup_open && <Link to="/signup" className={primaryBtn} data-action="signup">{t('lnd.register')}</Link>}
                  <Link to="/login" className={d.signup_open ? secondaryBtn : primaryBtn}>{t('central.login')}</Link>
                  <Link to="/learner-signup" className={secondaryBtn}>{t('learner.signup_link')}</Link>
                  <Link to="/teacher-signup" className={secondaryBtn} data-action="teacher-signup">{t('learner.teacher_link')}</Link>
                </div>
              </div>
            </section>

            {/* the Super Admin's video, small and only when one is set (owner's brief: never the hero) */}
            {d.video && (
              <section className={`${wrap} flex flex-col gap-4`} aria-labelledby="lnd-video">
                <h2 id="lnd-video" className="text-xl font-bold">{t('lnd.v2.video_title')}</h2>
                <div className={`${card} w-full max-w-xl aspect-video overflow-hidden`} data-testid="landing-video">
                  <iframe className="w-full h-full" src={d.video.embed_url} title={t('lnd.video')} loading="lazy"
                    allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowFullScreen referrerPolicy="strict-origin-when-cross-origin" />
                </div>
              </section>
            )}
          </>
        )}
      </main>

      <footer className="bg-surface border-t border-line">
        <div className={`${wrap} flex flex-col sm:flex-row sm:items-center justify-between gap-4 py-8`}>
          <PlatformMark wordClass="text-lg font-bold text-content" />
          <nav aria-label={t('lnd.v2.footer_nav')}>
            <ul className="flex flex-wrap gap-x-5 gap-y-2 text-sm">
              <li><Link to="/login" className="underline-offset-4 hover:underline">{t('central.login')}</Link></li>
              {device3d && <li><button type="button" className="underline-offset-4 hover:underline" onClick={to3d}>{t('lnd3d.view_3d')}</button></li>}
              <li><Link to="/learner-signup" className="underline-offset-4 hover:underline">{t('learner.signup_link')}</Link></li>
              <li><Link to="/teacher-signup" className="underline-offset-4 hover:underline">{t('learner.teacher_link')}</Link></li>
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
