import { useMemo } from 'react'
import { RouterProvider } from 'react-router-dom'
import { QueryClientProvider } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import ThemeProvider from './theme/ThemeProvider'
import { I18nProvider } from './ui/I18nProvider'
import { UIProvider } from './ui/UIProvider'
import { useInstitutionStore } from './store/institutionStore'
import { useTabTitle } from './features/brand/institutionName'
import { makeRouter } from './router'
import Loader from './components/Loader'
import { makeQueryClient } from './lib/queryClient'
import UploadHost from './features/upload/UploadHost'
import Toaster from './components/Toaster'
import ConfirmModal from './components/ConfirmModal'
import { ErrorState } from './components/StateViews'

const queryClient = makeQueryClient()

function Routes() {
  const { t } = useTranslation()
  const { ready, error, isCentral, loadBootstrap } = useInstitutionStore()
  useTabTitle()
  const router = useMemo(() => (ready && !error ? makeRouter(isCentral) : null), [ready, error, isCentral])
  // Until /bootstrap answers (and there is no cached copy) a neutral page skeleton - never the default blue theme
  if (!ready) return <Loader type="page" fullScreen />
  if (error) return <div className="min-h-screen flex items-center justify-center"><ErrorState message={t('errors.bootstrap')} onRetry={loadBootstrap} /></div>
  return <RouterProvider router={router} />
}

export default function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        <I18nProvider>
          <UIProvider>
            <Routes />
            <Toaster />
            <UploadHost />   {/* D394 UPL.1 */}
            <ConfirmModal />
          </UIProvider>
        </I18nProvider>
      </ThemeProvider>
    </QueryClientProvider>
  )
}
