import { create } from 'zustand'
import api, { bindAuthStore } from '../api/axios'
import { useStaffDepartmentStore } from './staffDepartmentStore'
import { clearAllSelections } from '../features/qb/keptSelection'

// docs/templates/react-core-files.md "authStore" + decision D51: the web logs in with an HttpOnly session cookie; NO token is held in
// JavaScript (the server keeps it in the session). After a reload, restore() asks GET /auth/me whether the session is still alive.
// `checked` = that question has been answered, so routes can wait instead of bouncing to /login.
export const useAuthStore = create((set, get) => ({
  token: null,                 // only a non-web client would ever set one; the web leaves it null
  user: null,
  role: null,
  isAuthenticated: false,
  checked: false,

  setAuth: (token, user) => set({ token, user, role: user.role, isAuthenticated: true, checked: true }),
  updateUser: (userData) => set((state) => ({ user: { ...state.user, ...userData } })),
  clearAuth: () => { useStaffDepartmentStore.getState().clear(); clearAllSelections(); set({ token: null, user: null, role: null, isAuthenticated: false, checked: true }) },   // D169: the department goes with the session

  // Only a real "not logged in" (401/419) ends the session. A busy server (429), a server error or a lost connection is asked
  // again a few times, so quick reloads never log a user out by mistake.
  restore: async (wait = (ms) => new Promise((r) => setTimeout(r, ms))) => {
    for (let attempt = 0; ; attempt++) {
      try {
        const { data } = await api.get('/auth/me', { skipAuthRedirect: true })
        get().setAuth(null, (data.data ?? data).user)
        return
      } catch (e) {
        const status = e?.response?.status
        const temporary = !e?.response || status === 429 || status >= 500
        if (!temporary || attempt >= 3) { set({ checked: true }); return }
        const after = Number(e.response?.headers?.['retry-after'])
        await wait(Math.min(Number.isFinite(after) && after > 0 ? after * 1000 : 1000 * (attempt + 1), 10_000))
      }
    }
  },

  hasRole: (role) => (Array.isArray(role) ? role.includes(get().role) : get().role === role),
}))

/** Sanctum's CSRF cookie (XSRF-TOKEN) must exist before the first POST of a session; axios then sends it back on same-origin requests */
export const ensureCsrf = () => api.get('/sanctum/csrf-cookie', { skipAuthRedirect: true }).catch(() => {})

bindAuthStore(useAuthStore)
