import { readFileSync } from 'node:fs'
import { describe, it, expect } from 'vitest'
import { render, screen } from '@testing-library/react'
import '../i18n'
import Button from '../components/Button'
import ThemePreview from '../theme/ThemePreview'
import { PALETTES } from '../theme/palettes'
import { onColor } from '../theme/onColor'
import { plainly } from '../theme/plainly'

const css = readFileSync('src/theme/soft.css', 'utf8')
const [light, dark] = [css.indexOf("[data-shell][data-card='soft'] {"), css.indexOf(".dark[data-shell][data-card='soft'] {")].map(i => css.slice(i, css.indexOf('\n  }', i)))
const hex = (block, name) => block.match(new RegExp(`${name}: (#[0-9A-F]{6})`))[1]
const share = (block, name) => Number(block.match(new RegExp(`${name}: color-mix\\(in srgb, var\\(--color-primary\\) (\\d+)%`))[1]) / 100
const rgb = (h) => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16))
const mix = (a, b, p) => rgb(a).map((v, i) => v * p + rgb(b)[i] * (1 - p))
const lum = (c) => c.map(v => v / 255).map(v => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((n, v, i) => n + v * [0.2126, 0.7152, 0.0722][i], 0)
const contrast = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((m, n) => n - m); return (x + 0.05) / (y + 0.05) }

// D385 SOFT.1
describe('The soft look (D385 SOFT.1)', () => {
  it('keeps every word at 4.5 : 1 or more, in light and dark, with each ready colour set', () => {
    for (const [name, block, toward] of [['light', light, '#000000'], ['dark', dark, '#FFFFFF']]) {
      const ground = rgb(hex(block, '--surface')), sheet = rgb(hex(block, '--soft-sheet')), head = rgb(hex(block, '--soft-head'))
      for (const bg of [ground, sheet, head]) for (const v of ['--text', '--text-muted', '--status-danger', '--status-success', '--status-warning']) expect(contrast(rgb(hex(block, v)), bg), `${name} ${v}`).toBeGreaterThanOrEqual(4.5)
      for (const { key, primary_color: main } of PALETTES) {
        const word = mix(main, toward, share(block, '--color-primary-fg')), chosen = mix(main, hex(block, '--surface'), share(block, '--color-primary-soft'))
        for (const bg of [ground, sheet, chosen]) expect(contrast(word, bg), `${name} ${key}`).toBeGreaterThanOrEqual(4.5)
        expect(contrast(rgb(hex(block, '--text')), chosen), `${name} ${key} chosen`).toBeGreaterThanOrEqual(4.5)
        expect(contrast(rgb(onColor(main)), rgb(main)), `${key} button`).toBeGreaterThanOrEqual(4.5)
      }
    }
  })

  it('is for the panel on a screen only: every rule asks for the panel mark, and paper and high contrast are left out', () => {
    expect(css).toContain('@media screen and (forced-colors: none)')
    const rules = css.replace(/\/\*[\s\S]*?\*\//g, '').split('\n').filter(l => /^\s*[.[:].*(\{|,)\s*/.test(l) && !/^\s*--/.test(l))
    expect(rules.length).toBeGreaterThan(12)
    rules.forEach(l => expect(l).toContain("[data-shell][data-card='soft']"))
  })

  it('leaves the PDF and the JPG plain, and puts the panel mark back even after an error', () => {
    const root = document.documentElement
    root.dataset.shell = '1'
    expect(plainly(() => root.dataset.shell)).toBeUndefined()
    expect(root.dataset.shell).toBe('1')
    expect(() => plainly(() => { throw new Error('x') })).toThrow('x')
    expect(root.dataset.shell).toBe('1')
    delete root.dataset.shell
    plainly(() => {})
    expect(root.dataset.shell).toBeUndefined()
  })

  it('draws the sample on its own grey ground, the other looks on white', () => {
    const look = (card_style) => ({ layout_key: 'sidebar-classic', primary_color: '#C2410C', secondary_color: '#475569', accent_color: '#EA580C', theme_mode: 'light', tokens: { card_style } })
    const { rerender } = render(<ThemePreview look={look('soft')} />)
    expect(screen.getByTestId('theme-preview')).toHaveAttribute('data-card', 'soft')
    expect(screen.getByTestId('theme-preview').style.getPropertyValue('--surface')).toBe('')
    rerender(<ThemePreview look={look('shadow')} />)
    expect(screen.getByTestId('theme-preview').style.getPropertyValue('--surface')).toBe('#FFFFFF')
  })

  it('marks the kinds of button the look raises', () => {
    render(<><Button>A</Button><Button variant="ghost">B</Button></>)
    expect(screen.getByText('A')).toHaveClass('ui-btn', 'ui-btn-primary')
    expect(screen.getByText('B')).toHaveClass('ui-btn-ghost')
  })
})
