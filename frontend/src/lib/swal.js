import Swal from 'sweetalert2'

// D339 SWA.1: the one SweetAlert2 setup of the app. Colours come from the theme (CSS variables, no hex); buttons look like <Button>;
// no animation (reduced motion and predictable tests); the text direction follows the page (Arabic is right to left).
const BTN = 'inline-flex items-center justify-center gap-2 rounded-token px-4 h-10 text-sm font-medium transition disabled:opacity-60 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-fg'
export const swalButtons = {
  primary: `${BTN} bg-primary text-on-primary hover:opacity-90`,
  danger: `${BTN} bg-red-600 text-white hover:opacity-90`,
  secondary: `${BTN} bg-surface text-content [border:1px_solid_var(--line)] hover:bg-surface-muted`,
}

export const swalBase = () => ({
  background: 'var(--surface)',
  color: 'var(--text)',
  buttonsStyling: false,
  showClass: { popup: '', backdrop: '', icon: '' },
  hideClass: { popup: '', backdrop: '', icon: '' },
  heightAuto: false,
  returnFocus: true,
  target: document.body,
  customClass: { popup: 'rounded-token shadow-card', actions: 'gap-2', htmlContainer: 'text-sm text-content-muted' },
})

export const isRtl = () => document.documentElement.getAttribute('dir') === 'rtl'

export default Swal
