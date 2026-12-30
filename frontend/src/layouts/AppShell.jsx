import { useTeacherFeatures } from '../hooks/useTeacherFeatures'
import { Suspense, useLayoutEffect, useMemo } from 'react'
import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { inPanel, grantedPaths, allowedPath, mergedNav, ownRedirect, ownHidden, accessAt } from '../features/admin-panel/adminPanel'
import { LAYOUTS, DEFAULT_LAYOUT } from './registry'
import { buildNav, MENU, foldTabs, tabsFor } from '../nav/menu'
import PageTabs from '../features/nav/PageTabs'
import { HeaderSlots } from '../features/nav/headerSlots'
import PagePrintBar from '../features/print/PagePrintBar'
import { navLabel } from '../i18n'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useTerms } from '../hooks/useTerms'
import { useLocale } from '../ui/I18nProvider'
import Loader from '../components/Loader'
import { useMediaQuery } from '../hooks/useMediaQuery'
import { PLATFORM_ROLES, ROLE_HOME } from '../router/roleHome'
import { useStaffDepartmentStore } from '../store/staffDepartmentStore'
import BranchSessionBanner from '../features/branches/BranchSessionBanner'
import { GuideHost } from '../features/guide/PageGuide'   // D350 GDE.2

// docs/THEMING.md "layouts/AppShell.jsx": ONE shell for every role; the layout comes from theme.layout_key; pages never know it
export default function AppShell() {
  const user = useAuthStore(s => s.user)
  const location = useLocation()
  const { institution, theme, modules, settings, roles, release, plan, features } = useInstitutionStore()
  const term = useTerms()
  const { locale } = useLocale()
  const staffKeys = useStaffDepartmentStore(s => s.permissions)   // D169: the staff menu follows the selected department
  const { off: featuresOff } = useTeacherFeatures()                  // D205 PERM.2: a teacher's switched-off features leave the menu

  const pages = useMemo(() => user.admin_pages ?? [], [user.admin_pages])   // D312 DLG.5
  const panel = inPanel(user.role, location.pathname)
  const { t } = useTranslation()
  // D322 ACC.3: a page ticked "view" shows a note and hides add / edit / delete
  const portalKey = ['student', 'parent'].includes(user.role) ? (MENU[user.role] ?? []).flatMap(i => i.children ?? [i]).find(i => i.path && location.pathname.startsWith(i.path))?.key : null
  const viewOnly = (panel && accessAt(pages, user.admin_page_access, location.pathname) === 'view')
    || (portalKey && user.portal_pages?.[portalKey] === 'view')   // D322 ACC.7: a portal page set to view only
  const narrow = useMediaQuery('(max-width: 1023px)')
  // THEMING.md edge cases: Super Admin (and the D65 writers - no institution theme) always gets the default; students and parents below 1024px always get the app-like tab bar
  const key = PLATFORM_ROLES.includes(user.role) ? DEFAULT_LAYOUT
    : (['student', 'parent'].includes(user.role) && narrow) ? 'mobile-compact' : theme?.layout_key
  const Layout = LAYOUTS[key] ?? LAYOUTS[DEFAULT_LAYOUT]
  const self = user.role === 'teacher' && institution?.institution_type === 'teachers'   // D390 TCH.2: no admin ticks pages for a self-registered teacher
  const nav = useMemo(
    () => {
      const opts = { modules, settings, roles, release: release?.id, features: { ...(plan?.features ?? {}), ...(features ?? {}) }, institutionType: institution?.institution_type, staffKeys, featuresOff }
      const tr = (label) => navLabel(label, locale)
      // D322 ACC.7: a student / parent portal page the institution switched off leaves the menu (the server refuses it too)
      const off = Object.entries(user.portal_pages ?? {}).filter(([, m]) => m === 'off').map(([k]) => k)
      const own = buildNav(user.role, opts, term, tr).filter(i => user.role !== 'institution_staff' || ['profile', 'my-attendance'].includes(i.key)).map(i => (i.children ? { ...i, children: i.children.filter(c => !off.includes(c.key)) } : i)).filter(i => !off.includes(i.key) && (!i.children || i.children.length))
      // D322 ACC.3 (amends D312 DLG.5): one menu everywhere - own-work pages, then the admin pages ticked for this person
      const base = user.role === 'admin' || PLATFORM_ROLES.includes(user.role) || self ? own : mergedNav(own, buildNav('admin', opts, term, tr), pages, user.role)
      // D322 ACC.9: departments left the site (their duties became page ticks): no department pages for a teacher, and a staff
      // member's own menu is their profile; their work is the admin pages ticked for them
      return base   // D360 MENU.1: the full list feeds the page tabs; the menu shows it folded (below)
    },
    [user.role, user.portal_pages, modules, settings, roles, release, plan, features, term, locale, staffKeys, featuresOff, pages, self],
  )

  // D385 SOFT.1: the soft look is for the panel only, not the public pages of the same site
  useLayoutEffect(() => {
    document.documentElement.dataset.shell = '1'
    return () => { delete document.documentElement.dataset.shell }
  }, [])

  // D390 TCH.1: a self-registered teacher has the pages of the own menu only (and those below them, not the OMR sheet); any other teacher page (the home too) opens the wallet
  const toWallet = self && location.pathname.startsWith('/teacher/') && (location.pathname.endsWith('/omr') || !nav.some(i => location.pathname === i.path || location.pathname.startsWith(`${i.path}/`)))

  const outlet = useMemo(() => ({ nav }), [nav])   // D365 BELL.2: a bell message opens a page of this person's own menu

  return (
    <Suspense fallback={<Loader type="page" fullScreen />}>
      <Layout nav={foldTabs(nav, (l) => navLabel(l, locale))} user={user} institution={institution} theme={theme}>
        {user.role === 'admin' && <BranchSessionBanner />}
        <HeaderSlots><div data-print-root>   {/* D360 MENU.2: Print / PDF / JPG / Share for the page below */}
        {!PLATFORM_ROLES.includes(user.role) && <PagePrintBar />}
        <PageTabs tabs={tabsFor(nav, location.pathname)} />   {/* D360 MENU.1: the other pages of this page's group */}
        {!PLATFORM_ROLES.includes(user.role) && <GuideHost />}   {/* D350 GDE.2: the open menu page's guide pop-up */}
        {/* D353 ONEP.1: an own-work page is now its admin page - opened there when ticked, gone ("none") otherwise */}
        <div data-print-area>
        {toWallet ? <Navigate to="/teacher/wallet" replace />
          : !self && ownHidden(user.role, pages, location.pathname) ? <Navigate to={ROLE_HOME[user.role]} replace />
          : !self && ownRedirect(user.role, pages, location.pathname) ? <Navigate to={ownRedirect(user.role, pages, location.pathname)} replace />
          : panel && !allowedPath(pages, location.pathname) ? <Navigate to={grantedPaths(pages)[0] ?? ROLE_HOME[user.role]} replace />
          : viewOnly ? <div data-readonly="1"><p className="mb-3 rounded-token bg-surface-muted p-3 text-sm text-content-muted" data-testid="view-only">{t('access.view_only')}</p><Suspense fallback={<Loader type="page" />}><Outlet context={outlet} /></Suspense></div>
          : <Suspense fallback={<Loader type="page" />}><Outlet context={outlet} /></Suspense>}
        </div>
        </div></HeaderSlots>
      </Layout>
    </Suspense>
  )
}
