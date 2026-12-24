import { describe, it, expect } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import '../i18n'
import PagePrintBar, { printAreaOf } from '../features/print/PagePrintBar'
import { sheetOf } from '../features/print/pageExport'

// D360 MENU.2: Print, PDF, JPG and Share on every page; the cash book keeps its own register buttons
const at = (path) => render(<MemoryRouter initialEntries={[path]}><div data-print-root><PagePrintBar /><div data-print-area><h1>ভাউচার</h1></div></div></MemoryRouter>)

describe('page print bar (D360)', () => {
  it('shows the four buttons on a page and finds that page', () => {
    at('/admin/accounting/vouchers')
    for (const n of ['প্রিন্ট', 'PDF', 'JPG', 'শেয়ার']) expect(screen.getByRole('button', { name: n })).toBeInTheDocument()
    expect(printAreaOf(screen.getByRole('button', { name: 'PDF' })).querySelector('h1').textContent).toBe('ভাউচার')
  })

  it('stays off the cash book, which has its own', () => {
    at('/admin/fees/cashbook')
    expect(screen.queryByTestId('page-print-bar')).toBeNull()
  })

  it('lays the page out with the institution, title and date on top and without buttons', () => {
    const area = document.createElement('div')
    area.innerHTML = '<h1>রসিদ</h1><table><tr><td>RCP-1</td></tr></table><button>সম্পাদনা</button><div data-noprint>x</div>'
    const wrap = sheetOf(area, { institution: 'ইসলামিয়া স্কুল', title: 'রসিদ', date: '24/12/2026' })
    expect(wrap.textContent).toContain('ইসলামিয়া স্কুল')
    expect(wrap.textContent).toContain('24/12/2026')
    expect(wrap.textContent).toContain('RCP-1')
    expect(wrap.querySelector('button')).toBeNull()
    expect(wrap.querySelector('[data-noprint]')).toBeNull()
    wrap.parentElement.remove()
  })
})
