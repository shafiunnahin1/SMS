import { describe, it, expect, vi } from 'vitest'
import { render, screen, act } from '@testing-library/react'
import i18n from '../i18n'
import { LoadingScreen } from '../features/landing/Campus3D'

// owner, 2026-12-09: the 3D campus starts like a game - a counting percentage, a bar and tips; it fades once the first frame is drawn
describe('3D campus loading screen', () => {
  it('counts up to the loaded share and shows a tip', () => {
    vi.useFakeTimers(); i18n.changeLanguage('en')
    render(<LoadingScreen target={60} done={false} />)
    for (let i = 0; i < 60; i++) act(() => { vi.advanceTimersByTime(50) })
    expect(screen.getByTestId('campus-loading')).toHaveTextContent('60%')
    expect(screen.getByTestId('campus-loading')).toHaveTextContent('Tip:')
    expect(screen.getByRole('status')).toHaveAttribute('aria-label', '60% loaded')
    vi.useRealTimers()
  })

  it('shows 100% and fades away when ready', () => {
    render(<LoadingScreen target={95} done />)
    const s = screen.getByTestId('campus-loading')
    expect(s).toHaveTextContent('100%')
    expect(s.className).toContain('opacity-0')
  })
})
