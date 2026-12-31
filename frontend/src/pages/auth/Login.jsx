import { useTranslation } from 'react-i18next'
import { Navigate, useLocation } from 'react-router-dom'
import { useAuthStore } from '../../store/authStore'
import { ROLE_HOME } from '../../router/roleHome'
import AuthFrame from './AuthFrame'
import LoginForm from './LoginForm'

export default function Login() {
  const { t } = useTranslation()
  const { isAuthenticated, role } = useAuthStore()
  // D365 BELL.2: a bell message opened signed out (the phone app's push) comes back to that message; every other login goes home as before
  const from = useLocation().state?.from?.pathname
  const message = from?.startsWith('/notifications/open/') || from === '/share' ? from : null   // D394 (4): and so does a file shared from another app
  if (isAuthenticated) return <Navigate to={message ?? ROLE_HOME[role] ?? '/'} replace />
  return <AuthFrame title={t('auth.title')}><LoginForm /></AuthFrame>
}
