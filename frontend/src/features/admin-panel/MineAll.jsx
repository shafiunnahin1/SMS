import { Link, useSearchParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useAuthStore } from '../../store/authStore'

// D322 ACC.3: on a page where the person has own work, "আমার (default) | সব"; "সব" only when the admin ticked that page for them.
// The choice is kept in the address (?scope=all), so a link or reload keeps it.
export function useMineAll(pageKey) {
  const user = useAuthStore(s => s.user)
  const [params, setParams] = useSearchParams()
  const pages = user?.admin_pages ?? []
  const canAll = user?.role === 'admin' || pages.includes(pageKey) || (pageKey === 'exams' && pages.includes('results'))
  const scope = user?.role === 'admin' ? 'all' : canAll && params.get('scope') === 'all' ? 'all' : 'mine'
  const setScope = (s) => { const p = new URLSearchParams(params); if (s === 'all') p.set('scope', 'all'); else p.delete('scope'); setParams(p, { replace: true }) }
  return { scope, setScope, canAll, showSwitch: user?.role !== 'admin' && canAll }
}

export default function MineAllSwitch({ pageKey }) {
  const { t } = useTranslation()
  const { scope, setScope, showSwitch } = useMineAll(pageKey)
  if (!showSwitch) return null
  return (
    <div role="group" aria-label={t('access.scope.label')} className="inline-flex rounded-token [border:1px_solid_var(--line)] overflow-hidden" data-testid="mine-all">
      {['mine', 'all'].map(s => (
        <button key={s} type="button" aria-pressed={scope === s} onClick={() => setScope(s)}
          className={`px-3 h-9 text-sm ${scope === s ? 'bg-primary text-on-primary' : 'bg-surface text-content'}`}>{t(`access.scope.${s}`)}</button>
      ))}
    </div>
  )
}

// D322 ACC.4: the shell's switch between an own page ("mine", its own address) and the ticked admin page ("all")
export function MineAllLinks({ at }) {
  const { t } = useTranslation()
  return (
    <nav aria-label={t('access.scope.label')} className="mb-3 inline-flex rounded-token [border:1px_solid_var(--line)] overflow-hidden" data-testid="mine-all">
      {['mine', 'all'].map(s => (
        <Link key={s} to={at[s]} aria-current={at.scope === s ? 'page' : undefined}
          className={`px-3 h-9 inline-flex items-center text-sm ${at.scope === s ? 'bg-primary text-on-primary' : 'bg-surface text-content'}`}>{t(`access.scope.${s}`)}</Link>
      ))}
    </nav>
  )
}
