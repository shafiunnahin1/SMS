import { describe, it, expect } from 'vitest'
import { render, screen } from '@testing-library/react'
import '../i18n'
import SessionTag from '../components/SessionTag'

// D349 YE.4: the session label and the examinee mark
describe('SessionTag', () => {
  it('shows the session and the examinee mark', () => {
    render(<SessionTag session={{ label: '2025-26', exam: 'ssc', examinee: true }} />)
    expect(screen.getByTestId('session-tag')).toHaveTextContent('2025-26')
    expect(screen.getByTestId('session-tag').textContent).toMatch(/SSC (examinee|পরীক্ষার্থী)/)
  })
  it('shows nothing without a session', () => {
    const { container } = render(<SessionTag session={null} />)
    expect(container).toBeEmptyDOMElement()
  })
})
