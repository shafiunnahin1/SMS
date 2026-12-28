import { describe, it, expect, vi } from 'vitest'
import { render, screen, act, fireEvent } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import '../i18n'
import PagePrintBar, { printAreaOf } from '../features/print/PagePrintBar'
import DataTable from '../components/DataTable'
import { sheetOf } from '../features/print/pageExport'

// D360 MENU.2: Print, PDF, JPG and Share on every page; the cash book keeps its own register buttons
// D361 PRB.1: the voucher page holds a list (a table), so it is a page with something to print
const at = (path, body = <table><tbody><tr><td>V-1</td></tr></tbody></table>) => render(<MemoryRouter initialEntries={[path]}><div data-print-root><PagePrintBar /><div data-print-area><h1>ভাউচার</h1>{body}</div></div></MemoryRouter>)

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

describe('the printed copy shows what was chosen (D360 fix)', () => {
  it('writes the chosen option, the typed text and the ticks, not the first values', () => {
    const area = document.createElement('div')
    area.innerHTML = '<select><option>Class 6</option><option>Class 7</option></select><input type="checkbox"><input type="checkbox">'
      + '<input value=""><textarea></textarea><input type="password" value="x">'
    document.body.appendChild(area)
    area.querySelector('select').value = 'Class 7'
    area.querySelectorAll('input[type=checkbox]')[0].checked = true
    area.querySelectorAll('input')[2].value = 'রহিম'
    area.querySelector('textarea').value = 'নোট'
    const wrap = sheetOf(area, {})
    const text = new XMLSerializer().serializeToString(wrap)
    expect(text).toContain('Class 7')
    expect(text).not.toContain('Class 6')
    expect(text).toContain('☑')
    expect(text).toContain('☐')
    expect(text).toContain('রহিম')
    expect(text).toContain('নোট')
    expect(wrap.querySelector('select, input, textarea')).toBeNull()
    wrap.parentElement.remove(); area.remove()
  })
})

describe('print only where there is something to print (D361 PRB.1)', () => {
  it('shows no buttons on a page without a list or document, such as a dashboard', () => {
    at('/admin/dashboard', <p>আজকের সারাংশ</p>)
    expect(screen.queryByTestId('page-print-bar')).toBeNull()
  })
  it('shows them on a receipt', () => {
    at('/admin/fees/receipts/1', <div data-printable>RCP-1</div>)
    expect(screen.getByTestId('page-print-bar')).toBeInTheDocument()
  })
  it('shows them once a list loads later', async () => {
    at('/admin/staff', <p>লোড হচ্ছে</p>)
    expect(screen.queryByTestId('page-print-bar')).toBeNull()
    await act(async () => { document.querySelector('[data-print-area]').appendChild(document.createElement('table')) })
    expect(screen.getByTestId('page-print-bar')).toBeInTheDocument()
  })
  it('stays off the student list, which has its own print page', () => {
    at('/admin/students')
    expect(screen.queryByTestId('page-print-bar')).toBeNull()
  })
  it('stays off the question paper preview, which has its own buttons', () => {
    at('/admin/question-bank/papers/7/preview')
    expect(screen.queryByTestId('page-print-bar')).toBeNull()
  })
})

describe('a list prints as its table on any screen (D360 fix)', () => {
  it('drops the phone cards, shows the table and keeps a name button text in a cell', () => {
    const area = document.createElement('div')
    area.innerHTML = '<h1>শিক্ষার্থী</h1><div class="hidden md:block" data-print-table><table><tbody><tr><td><button>রহিম</button></td><td>৬</td></tr></tbody></table></div>'
      + '<ul class="md:hidden" data-print-cards><li><button>রহিম কার্ড</button></li></ul><nav data-noprint>১/২</nav>'
    const wrap = sheetOf(area, {})
    const table = wrap.querySelector('[data-print-table]')
    expect(table.classList.contains('hidden')).toBe(false)
    expect(table.style.display).toBe('block')
    expect(wrap.querySelector('[data-print-cards]')).toBeNull()
    expect(wrap.querySelector('[data-noprint]')).toBeNull()
    expect(wrap.querySelector('td').textContent).toBe('রহিম')
    expect(wrap.textContent).not.toContain('কার্ড')
    wrap.parentElement.remove()
  })
})

describe('a very long list (D360 fix)', () => {
  it('refuses one JPG picture of a list too long for a phone before drawing anything', async () => {
    const { pageJpg } = await import('../features/print/pageExport')
    const area = document.createElement('div')
    area.innerHTML = '<table><tbody><tr><td>১</td></tr></tbody></table>'
    const was = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'scrollHeight')
    Object.defineProperty(HTMLElement.prototype, 'scrollHeight', { configurable: true, get: () => 60000 })
    try { await expect(pageJpg(area, {})).rejects.toThrow('too_long') } finally {
      if (was) Object.defineProperty(HTMLElement.prototype, 'scrollHeight', was); else delete HTMLElement.prototype.scrollHeight
    }
  })
})

describe('the table header on every page (D360 fix)', () => {
  it('repeats a header only where a table goes on past the page start', async () => {
    const { tableAt } = await import('../features/print/pageExport')
    const spans = [{ top: 100, bottom: 3000, headTop: 100, headBottom: 130 }, { top: 3100, bottom: 5000, headTop: 3100, headBottom: 3130 }]
    expect(tableAt(spans, 50)).toBeNull()            // above any table
    expect(tableAt(spans, 110)).toBeNull()           // the page starts on the header itself
    expect(tableAt(spans, 1200)).toBe(spans[0])      // inside the first table's rows
    expect(tableAt(spans, 3050)).toBeNull()          // between two tables
    expect(tableAt(spans, 4000)).toBe(spans[1])
  })
})

describe('no row or line of text is cut between two pages (D360 fix 8)', () => {
  const row = (top, bottom) => ({ top, bottom })
  it('cuts at the top of the row that does not fit', async () => {
    const { safeCut } = await import('../features/print/pageExport')
    const rows = [row(0, 33), row(33, 66), row(66, 99), row(99, 132)]
    const lines = rows.map(r => row(r.top + 6, r.bottom - 6))
    expect(safeCut({ rows, lines }, 40, 110)).toBe(99)   // 110 is inside the fourth row
    expect(safeCut({ rows, lines }, 40, 99)).toBe(99)    // already between two rows
  })
  it('keeps a header with its first row', async () => {
    const { safeCut } = await import('../features/print/pageExport')
    expect(safeCut({ rows: [row(0, 60), row(80, 110), row(110, 140), row(80, 140)], lines: [] }, 50, 120)).toBe(80)
  })
  it('cuts a row taller than the page between its lines of text, and never loops when nothing fits', async () => {
    const { safeCut } = await import('../features/print/pageExport')
    expect(safeCut({ rows: [row(0, 500)], lines: [row(10, 30), row(30, 50), row(50, 70)] }, 20, 60)).toBe(50)
    expect(safeCut({ rows: [row(0, 500)], lines: [row(0, 500)] }, 20, 60)).toBe(60)
  })
})

describe('tables on paper (owner 2026-12-25)', () => {
  it('have a black 1px line around the table and every cell; a receipt keeps its own design', () => {
    const area = document.createElement('div')
    area.innerHTML = '<table id="a"><thead><tr class="border-b"><th>নাম</th></tr></thead><tbody><tr><td>রহিম</td></tr></tbody></table><div class="receipt-print"><table id="b"><tbody><tr><td>১০০</td></tr></tbody></table></div>'
    const wrap = sheetOf(area, {})
    for (const el of wrap.querySelectorAll('#a, #a th, #a td')) expect(el.style.border).toBe('1px solid black')
    expect(wrap.querySelector('#a').style.borderCollapse).toBe('collapse')
    for (const el of wrap.querySelectorAll('#b, #b td')) expect(el.style.border).toBe('')
    wrap.parentElement.remove()
  })
})

// owner 2026-12-29: the subscription's empty "choose" column on paper, and no print button in the window of an admission cycle's applications
describe('small faults on paper', () => {
  it('leaves a column of choices off the paper, heading and cells', () => {
    const { container } = render(<DataTable columns={[{ key: 'm', label: 'Module' }, { key: 's', label: 'Choose', action: true, noprint: true, render: () => <select><option>none</option></select> }]} data={[{ id: 1, m: 'Fees' }]} />)
    expect(container.querySelectorAll('th')).toHaveLength(2)
    const wrap = sheetOf(container)
    expect([...wrap.querySelectorAll('th, td')].map(c => c.textContent)).toEqual(['Module', 'Fees'])
    wrap.parentElement.remove()
  })

  it('a window prints what it holds, with its own bar and title; the page below gets no bar from it', () => {
    const print = vi.spyOn(window, 'print').mockImplementation(() => {})
    at('/admin/admission', <div data-print-root data-print-window data-testid="window"><PagePrintBar title="Six 2027" /><div data-print-area><table><tbody><tr><td>Rafi</td></tr></tbody></table></div></div>)
    const bars = screen.getAllByTestId('page-print-bar')
    expect(bars).toHaveLength(1)
    expect(screen.getByTestId('window')).toContainElement(bars[0])
    fireEvent.click(screen.getByRole('button', { name: 'প্রিন্ট' }))
    expect(print).toHaveBeenCalledOnce()
    expect([...document.body.classList]).toEqual(expect.arrayContaining(['printing-page', 'printing-window']))
    window.dispatchEvent(new Event('afterprint'))
    expect(document.body.className).not.toMatch(/printing/)
    print.mockRestore()
  })
})
