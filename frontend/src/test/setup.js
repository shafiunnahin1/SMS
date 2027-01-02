import '@testing-library/jest-dom/vitest'
import { afterAll, afterEach } from 'vitest'

// D176 / D177: kept question selections and filters live in localStorage (by design they survive a reload); they must not leak
// from one test into the next, so each test starts with none
afterEach(() => {
  try { Object.keys(window.localStorage).filter(k => k.startsWith('qb.sel.')).forEach(k => window.localStorage.removeItem(k)) } catch { /* no storage */ }
})

// D339 SWA.1: jsdom has no matchMedia; SweetAlert2's icons ask it for the colour scheme
if (!window.matchMedia) {
  window.matchMedia = (query) => ({ matches: false, media: query, onchange: null, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {}, dispatchEvent: () => false })
}

// D339 SWA.1: SweetAlert2 returns focus 100 ms after a popup or toast closes; a test file can end inside that window, and the timer then
// fires after jsdom is gone ("HTMLElement is not defined", an unhandled error in CI). Each file closes any open popup and waits it out.
afterAll(async () => {
  const { default: Swal } = await import('sweetalert2')
  if (Swal.isVisible()) Swal.close()
  await new Promise(resolve => setTimeout(resolve, 150))
})
