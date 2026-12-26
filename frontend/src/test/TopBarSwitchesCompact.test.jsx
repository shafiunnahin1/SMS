import { describe, it, expect, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import i18n from '../i18n'
import ColorModeSwitch from '../layouts/parts/ColorModeSwitch'

// DRK.1 follow-up: in the top bar (default) the switch is an icon below 640px - the select lies invisible over it and becomes a normal
// select from 640px - so a 360px phone keeps room for the logo; `full` (the mobile "more" sheet) keeps the plain select.
describe('top-bar switches stay compact on a phone', () => {
  beforeEach(() => { i18n.changeLanguage('en'); localStorage.clear() })

  it('default: icon-sized label, invisible select over it below sm, visible from sm', () => {
    render(<ColorModeSwitch />)
    const label = screen.getByTestId('color-mode-switch')
    const select = label.querySelector('select')
    expect(label.className).toMatch(/\bw-9\b/)
    expect(label.className).toMatch(/sm:w-auto/)
    expect(select.className).toMatch(/\babsolute\b/)
    expect(select.className).toMatch(/\bopacity-0\b/)
    expect(select.className).toMatch(/sm:opacity-100/)
    expect(select.className).toMatch(/sm:static/)
  })

  it('full: the plain visible select, as in the more sheet', () => {
    render(<ColorModeSwitch full />)
    const select = screen.getByTestId('color-mode-switch').querySelector('select')
    expect(select.className).not.toMatch(/opacity-0/)
    expect(select.className).not.toMatch(/absolute/)
  })
})
