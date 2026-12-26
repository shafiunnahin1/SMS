// docs/THEMING.md "Settings → Appearance" 3: eight ready sets of the three brand colours
const set = (key, primary_color, secondary_color, accent_color) => ({ key, primary_color, secondary_color, accent_color })
export const PALETTES = [
  set('blue', '#185FA5', '#0F6E56', '#E67E22'), set('green', '#15803D', '#14532D', '#CA8A04'), set('teal', '#0F766E', '#134E4A', '#F59E0B'), set('navy', '#1E3A8A', '#0F172A', '#DC2626'),
  set('purple', '#6D28D9', '#1E1B4B', '#FBBF24'), set('maroon', '#9F1239', '#4C0519', '#0D9488'), set('orange', '#C2410C', '#7C2D12', '#0D9488'), set('slate', '#334155', '#0F172A', '#0284C7'),
]

/** Too light to read as a link or an icon on a white page (contrast below 3 : 1) */
export function tooLight(hex) {
  if (!/^#[0-9A-Fa-f]{6}$/.test(hex ?? '')) return false
  const [r, g, b] = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255).map(c => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
  return 1.05 / (0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05) < 3
}

// The font and dashboard tokens change nothing on screen today (D252: one font for the whole project), so they are not offered;
// a look that carries them keeps them.
export const SHOWN_TOKENS = ['radius', 'density', 'card_style', 'sidebar_style', 'table_style', 'login_template']
