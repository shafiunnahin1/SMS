import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import './i18n'
import App from './App.jsx'
import { applyTheme } from './theme/applyTheme'
import { readCachedBootstrap, useInstitutionStore } from './store/institutionStore'
import { useAuthStore } from './store/authStore'
import { startAppPush } from './features/push/appPush'
import { startAppAlarm } from './features/alarm/appAlarm'
import { startAppPresence } from './features/presence/appPresence'

// docs/THEMING.md: the last theme of this host is painted BEFORE the first render (no default-blue flash), then /bootstrap refreshes it
applyTheme(readCachedBootstrap()?.theme)
useInstitutionStore.getState().loadBootstrap()
startAppPresence()                             // D383 (10): a student or guardian signing in ends the attendance key of the phone
startAppPush()                                 // D365 PUSH.2: inside the IPS Live app the phone is registered after each login
startAppAlarm()                                // D386 (4): the app gets the morning alarms of the person who signed in
useAuthStore.getState().restore()               // D51: is the session cookie still logged in? (a reload keeps the login)

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
