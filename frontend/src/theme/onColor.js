// Text colour on a brand colour, as ThemeService::onColor does on the server (dark text on a light colour)
export function onColor(hex) {
  if (!/^#[0-9A-Fa-f]{6}$/.test(hex ?? '')) return '#FFFFFF'
  const [r, g, b] = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255).map(c => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
  return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.5 ? '#111827' : '#FFFFFF'
}
