import { it, expect, beforeEach } from 'vitest'
import { applyTheme } from '../theme/applyTheme'

// PUB.3 follow-up: on an institution's host the browser tab shows its favicon, else its uploaded logo
const base = { primary_color: '#185FA5', secondary_color: '#0F6E56', accent_color: '#E67E22', on_primary: '#FFFFFF', tokens: {} }

beforeEach(() => {
  document.head.querySelectorAll("link[rel~='icon']").forEach(l => l.remove())
  const link = document.createElement('link')
  link.rel = 'icon'; link.type = 'image/svg+xml'; link.href = '/favicon.svg'
  document.head.appendChild(link)
})

const icon = () => document.head.querySelector("link[rel~='icon']")

it('uses the uploaded logo as the tab icon when there is no favicon, and drops the svg type', () => {
  applyTheme({ ...base, logo_url: 'https://example.test/storage/institutions/1/branding/logo-a.jpg', favicon_url: null })
  expect(icon().getAttribute('href')).toBe('https://example.test/storage/institutions/1/branding/logo-a.jpg')
  expect(icon().hasAttribute('type')).toBe(false)
  expect(document.head.querySelectorAll("link[rel~='icon']")).toHaveLength(1)
})

it('prefers the favicon over the logo, and keeps the default icon when neither is set', () => {
  applyTheme({ ...base, logo_url: '/l.png', favicon_url: '/f.png' })
  expect(icon().getAttribute('href')).toBe('/f.png')

  document.head.querySelectorAll("link[rel~='icon']").forEach(l => l.remove())
  const link = document.createElement('link'); link.rel = 'icon'; link.type = 'image/svg+xml'; link.href = '/favicon.svg'
  document.head.appendChild(link)
  applyTheme({ ...base, logo_url: null, favicon_url: null })
  expect(icon().getAttribute('href')).toBe('/favicon.svg')
  expect(icon().getAttribute('type')).toBe('image/svg+xml')
})
