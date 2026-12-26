// Writes the effective theme (docs/THEMING.md "Effective Theme Object") onto <html>. Used by ThemeProvider and, before the first
// render, by main.jsx with the cached theme of this host - so a reload never flashes the default blue (Step 3.2 Done When).
const headLink = (rel, href) => {
  let link = document.head.querySelector(`link[rel='${rel}']`)
  if (!link) { link = document.createElement('link'); link.rel = rel; document.head.appendChild(link) }
  if (link.getAttribute('href') !== href) link.setAttribute('href', href)
}

// D364 LOGO.2: the phone home screen and the web app take the square icon, else the header logo. D378 (4) WPUSH.2: an institution's site has
// its manifest without a logo too, since an iPhone needs it for push
export function applyIcons(theme, iconUrls, institution = false) {
  const square = iconUrls?.['180'] || theme?.logo_url
  if (square) headLink('apple-touch-icon', square)
  if (square || institution) headLink('manifest', '/api/v1/public/manifest')
}

export function applyTheme(theme) {
  if (!theme) return
  const root = document.documentElement
  const t = theme.tokens ?? {}

  root.style.setProperty('--color-primary', theme.primary_color)
  root.style.setProperty('--color-secondary', theme.secondary_color)
  root.style.setProperty('--color-accent', theme.accent_color)
  root.style.setProperty('--color-on-primary', theme.on_primary)

  root.dataset.radius  = t.radius
  root.dataset.density = t.density
  root.dataset.card    = t.card_style
  root.dataset.sidebar = t.sidebar_style
  root.dataset.table   = t.table_style
  root.dataset.font    = t.font_family   // D252: kept for reference only; the body font is always SolaimanLipi + Tinos (tokens.css)

  let userMode = null
  try { userMode = localStorage.getItem('color-mode') } catch { /* storage blocked: institution default */ }
  const mode = userMode ?? theme.theme_mode
  const dark = mode === 'dark' || (mode === 'auto' && window.matchMedia?.('(prefers-color-scheme: dark)').matches)
  root.classList.toggle('dark', dark)

  // the browser tab shows the institution's favicon, else its logo (PUB.3 follow-up); index.html's link says image/svg+xml, so the
  // type is cleared for an uploaded PNG/JPEG/WebP - a browser skips an icon whose declared type does not match
  const icon = theme.favicon_url || theme.logo_url
  if (icon) {
    let link = document.querySelector("link[rel~='icon']")
    if (!link) { link = document.createElement('link'); link.rel = 'icon'; document.head.appendChild(link) }
    document.querySelectorAll("link[rel~='icon']").forEach(l => l !== link && l.remove())   // the server's HTML also names the .ico
    link.href = icon
    link.removeAttribute('type'); link.removeAttribute('sizes')
  }
  document.querySelector("meta[name='theme-color']")?.setAttribute('content', theme.primary_color)
}
