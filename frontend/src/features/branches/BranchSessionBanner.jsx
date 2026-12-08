import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import Button from '../../components/Button'

// D250 MB.3: while a head office admin works in a branch, every page says so and offers the way out (back to the head office)
export default function BranchSessionBanner() {
  const { t } = useTranslation()
  const s = useQuery({ queryKey: ['branch-session'], queryFn: () => api.get('/branch-session').then(r => r.data.data), staleTime: 60_000 })
  if (!s.data?.active) return null
  const leave = async () => {
    try { await api.post('/branch-session/leave') } catch { /* the token may be gone already */ }
    useAuthStore.getState().clearAuth()
    window.location.assign(`${window.location.protocol}//${s.data.head_office.host}/admin/settings/branches`)
  }
  return (
    <div role="status" className="flex flex-wrap items-center gap-2 rounded border border-primary bg-primary-soft p-3 text-sm mb-3" data-testid="branch-banner">
      <span className="flex-1" dir="auto">{t('mb.banner', { branch: s.data.branch.branch_name || s.data.branch.name, head: s.data.head_office.name })}</span>
      <Button variant="ghost" onClick={leave} data-action="leave">{t('mb.leave')}</Button>
    </div>
  )
}
