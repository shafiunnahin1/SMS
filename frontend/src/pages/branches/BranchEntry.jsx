import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate, Link } from 'react-router-dom'
import api from '../../api/axios'
import { ensureCsrf, useAuthStore } from '../../store/authStore'
import Card from '../../components/Card'
import Loader from '../../components/Loader'

// D250 MB.3 /branch-entry (branch host, no login): the one-time head office code from the address fragment becomes the branch
// session (an HttpOnly session, D51); then the branch's admin dashboard. The fragment is cleared at once.
export default function BranchEntry() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [failed, setFailed] = useState(false)
  const once = useRef(false)
  useEffect(() => {
    if (once.current) return
    once.current = true
    const code = window.location.hash.replace(/^#/, '')
    window.history.replaceState(null, '', window.location.pathname)
    if (!code) { setFailed(true); return }
    (async () => {
      try {
        await ensureCsrf()
        await api.post('/branch-session/start', { code }, { skipAuthRedirect: true })
        await useAuthStore.getState().restore()
        navigate('/admin/dashboard', { replace: true })
      } catch { setFailed(true) }
    })()
  }, [navigate])
  return (
    <div className="min-h-screen flex items-center justify-center p-4 bg-surface" data-testid="branch-entry">
      <Card className="max-w-md w-full flex flex-col gap-3">
        {failed ? <>
          <p data-testid="branch-entry-failed">{t('mb.entry_failed')}</p>
          <Link className="text-primary-fg underline" to="/login">{t('mb.to_login')}</Link>
        </> : <><Loader type="skeleton" rows={2} /><p className="text-sm text-content-muted">{t('mb.entering')}</p></>}
      </Card>
    </div>
  )
}
