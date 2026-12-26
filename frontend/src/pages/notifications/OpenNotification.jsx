import { useEffect, useState } from 'react'
import { useNavigate, useOutletContext, useParams } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import { useNotificationsUrl } from '../../features/notifications/useNotificationsUrl'
import { targetOf } from '../../features/notifications/target'

// D365 BELL.2 /notifications/open/{id}: marks the message read and goes to its page; the phone app opens a push here too (signed out:
// ProtectedRoute asks for the login first and comes back). Somebody else's or a deleted message, or one without a page of its
// own, ends on the "all notifications" page. The address is replaced, so Back returns to where the person was.
export default function OpenNotification() {
  const { id } = useParams()
  const nav = useOutletContext()?.nav
  const role = useAuthStore(s => s.role)
  const url = useNotificationsUrl()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [failed, setFailed] = useState(false)
  const [message, setMessage] = useState(null)

  useEffect(() => {
    let gone = false
    if (failed) return undefined
    api.patch(`${url}/${encodeURIComponent(id)}/read`)
      .then(r => { if (!gone) { qc.invalidateQueries({ queryKey: ['notifications'] }); setMessage({ of: id, data: r.data.data?.data }) } })
      .catch(e => { if (gone) return; if (e.response?.status === 404) setMessage({ of: id, data: null }); else setFailed(true) })
    return () => { gone = true }
  }, [id, failed, qc, url])

  useEffect(() => {
    if (message?.of === id) navigate(targetOf(message.data, role, nav) ?? '/notifications', { replace: true })
  }, [message, id, role, nav, navigate])

  return failed ? <ErrorState onRetry={() => setFailed(false)} /> : <Loader type="page" />
}
