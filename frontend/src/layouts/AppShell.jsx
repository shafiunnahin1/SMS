import { useTeacherDepartments } from '../hooks/useTeacherDepartments'
import { useTeacherFeatures } from '../hooks/useTeacherFeatures'
import { Suspense, useMemo } from 'react'
import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { MineAllLinks } from '../features/admin-panel/MineAll'
import { inPanel, grantedPaths, allowedPath, mergedNav, mineAllAt, pageKeyOf, accessOf } from '../features/admin-panel/adminPanel'
import { LAYOUTS, DEFAULT_LAYOUT } from './registry'
import { buildNav, MENU } from '../nav/menu'
import { navLabel } from '../i18n'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useTerms } from '../hooks/useTerms'
import { useLocale } from '../ui/I18nProvider'
import Loader from '../components/Loader'
import { useMediaQuery } from '../hooks/useMediaQuery'
import { PLATFORM_ROLES, ROLE_HOME } from '../router/roleHome'
import { useStaffDepartmentStore } from '../store/staffDepartmentStore'
import { StaffDepartmentBar } from '../features/staff/StaffDepartment'
import { useRestoreStaffDepartment } from '../hooks/useRestoreStaffDepartment'
import BranchSessionBanner from '../features/branches/BranchSessionBanner'

// docs/THEMING.md "layouts/AppShell.jsx": ONE shell for every role; the layout comes from theme.layout_key; pages never know it
export default function AppShell() {
  const user = useAuthStore(s => s.user)
  const location = useLocation()
  const { institution, theme, modules, settings, roles, release, plan, features } = useInstitutionStore()
  const term = useTerms()
  const { locale } = useLocale()
  const staffKeys = useStaffDepartmentStore(s => s.permissions)   // D169: the staff menu follows the selected department
  const { off: featuresOff } = useTeacherFeatures()                  // D205 PERM.2: a teacher's switched-off features leave the menu
  const { member: teacherInDepartments } = useTeacherDepartments()   // D206 TDM.4
  useRestoreStaffDepartment(user.role === 'institution_staff' || Boolean(teacherInDepartments))   // D232 STW.6: a reload keeps the tab's department

  const pages = useMemo(() => user.admin_pages ?? [], [user.admin_pages])   // D312 DLG.5
  const panel = inPanel(user.role, location.pathname)
  const { t } = useTranslation()
  // D322 ACC.3: a page ticked "view" shows a note and hides add / edit / delete
  const portalKey = ['student', 'parent'].includes(user.role) ? (MENU[user.role] ?? []).flatMap(i => i.children ?? [i]).find(i => i.path && location.pathname.startsWith(i.path))?.key : null
  const viewOnly = (panel && accessOf(pages, user.admin_page_access, pageKeyOf(pages, location.pathname)) === 'view')
    || (portalKey && user.portal_pages?.[portalKey] === 'view')   // D322 ACC.7: a portal page set to view only
  const narrow = useMediaQuery('(max-width: 1023px)')
  // THEMING.md edge cases: Super Admin (and the D65 writers - no institution theme) always gets the default; students and parents below 1024px always get the app-like tab bar
  const key = PLATFORM_ROLES.includes(user.role) ? DEFAULT_LAYOUT
    : (['student', 'parent'].includes(user.role) && narrow) ? 'mobile-compact' : theme?.layout_key
  const Layout = LAYOUTS[key] ?? LAYOUTS[DEFAULT_LAYOUT]
  const nav = useMemo(
    () => {
      const opts = { modules, settings, roles, release: release?.id, features: { ...(plan?.features ?? {}), ...(features ?? {}) }, institutionType: institution?.institution_type, staffKeys, featuresOff }
      const tr = (label) => navLabel(label, locale)
      // D322 ACC.7: a student / parent portal page the institution switched off leaves the menu (the server refuses it too)
      const off = Object.entries(user.portal_pages ?? {}).filter(([, m]) => m === 'off').map(([k]) => k)
      const own = buildNav(user.role, opts, term, tr).map(i => (i.children ? { ...i, children: i.children.filter(c => !off.includes(c.key)) } : i)).filter(i => !off.includes(i.key) && (!i.children || i.children.length))
      // D322 ACC.3 (amends D312 DLG.5): one menu everywhere - own-work pages, then the admin pages ticked for this person
      const base = user.role === 'admin' || PLATFORM_ROLES.includes(user.role) ? own : mergedNav(own, buildNav('admin', opts, term, tr), pages, user.role)
      // D206 TDM.4: a teacher who is a department member gets the department pages as one more group (the duty keys decide each item)
      if (user.role !== 'teacher' || !teacherInDepartments) return base
      const work = buildNav('institution_staff', opts, term, tr).filter(i => i.path === '/staff/departments' || i.staffKey)
      return [...base, { key: 'department-work', label: tr('বিভাগের কাজ'), icon: 'Building2', children: work }]
    },
    [user.role, user.portal_pages, modules, settings, roles, release, plan, features, term, locale, staffKeys, featuresOff, teacherInDepartments, pages],
  )

  return (
    <Suspense fallback={<Loader type="page" fullScreen />}>
      <Layout nav={nav} user={user} institution={institution} theme={theme}>
        {user.role === 'admin' && <BranchSessionBanner />}
        {(user.role === 'institution_staff' || (teacherInDepartments && location.pathname.startsWith('/staff/'))) && <StaffDepartmentBar />}
        {(() => { const at = mineAllAt(user.role, pages, location.pathname); return at && <MineAllLinks at={at} /> })()}   {/* D322 ACC.4 */}
        {panel && !allowedPath(pages, location.pathname) ? <Navigate to={grantedPaths(pages)[0] ?? ROLE_HOME[user.role]} replace />
          : viewOnly ? <div data-readonly="1"><p className="mb-3 rounded-token bg-surface-muted p-3 text-sm text-content-muted" data-testid="view-only">{t('access.view_only')}</p><Suspense fallback={<Loader type="page" />}><Outlet /></Suspense></div>
          : <Suspense fallback={<Loader type="page" />}><Outlet /></Suspense>}
      </Layout>
    </Suspense>
  )
}
