import { it, expect, beforeEach } from 'vitest'
import { readFileSync } from 'node:fs'
import { applyTheme } from '../theme/applyTheme'

const tokens = readFileSync('src/theme/tokens.css', 'utf8')

// D252 FNT.1: one self-hosted font pair (SolaimanLipi + Tinos); the theme's font_family no longer loads or changes a font
beforeEach(() => document.head.querySelectorAll('link[data-font]').forEach(l => l.remove()))

it('declares SolaimanLipi and Tinos from /fonts and makes them the body font, Arabic first for ar', () => {
  expect(tokens).toContain("font-family: 'SolaimanLipi'; src: url('/fonts/SolaimanLipi.ttf')")
  expect(tokens).toContain("font-family: 'SolaimanLipi'; src: url('/fonts/SolaimanLipi-Bold.ttf') format('truetype'); font-weight: 600 900;")
  expect(tokens.match(/font-family: 'Tinos'; src: url\('\/fonts\/tinos-latin-/g)).toHaveLength(4)
  expect(tokens).toContain("--font-main: 'SolaimanLipi', 'Tinos'")
  expect(tokens).toContain("[data-locale='ar']              { --font-body: var(--font-ar), var(--font-main); }")
  expect(tokens).not.toContain('--font-body-chosen')
})

it('applying a theme with any font_family loads no Google font', () => {
  applyTheme({ primary_color: '#185FA5', secondary_color: '#0F6E56', accent_color: '#E67E22', on_primary: '#FFFFFF', tokens: { font_family: 'anek-bangla' } })
  expect(document.head.querySelector('link[data-font]')).toBeNull()
  expect(document.documentElement.dataset.font).toBe('anek-bangla')
})
