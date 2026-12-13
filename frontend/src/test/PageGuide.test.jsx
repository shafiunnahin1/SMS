import { describe, it, expect, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import i18n from '../i18n'
import en from '../i18n/en.json'
import bn from '../i18n/bn.json'
import PageGuide, { GUIDES } from '../features/guide/PageGuide'

const at = (path, page) => render(<MemoryRouter initialEntries={[path]}><Routes>
  <Route path="*" element={<PageGuide page={page} />} />
</Routes></MemoryRouter>)

// D317 (G) GDE.1: steps, the page before and after (links work in the user's area), common mistakes, bn and en
describe('page guide (D317 GDE.1)', () => {
  beforeEach(() => { i18n.changeLanguage('en') })

  it('opens with steps, mistakes and working links to the previous and next page', () => {
    at('/admin/academic/roll-setup', 'roll_setup')
    expect(screen.queryByTestId('page-guide')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'How to use this page' }))
    expect(screen.getByText('Choose the rules for a missed exam and for equal scores.')).toBeInTheDocument()
    expect(screen.getByText('Two students cannot have the same hand roll.')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /Before this: Next year/ })).toHaveAttribute('href', '/admin/academic/next-year')
    expect(screen.getByRole('link', { name: /Next: Year sections/ })).toHaveAttribute('href', '/admin/academic/year-sections')
    fireEvent.click(screen.getByRole('button', { name: 'Hide the guide' }))
    expect(screen.queryByTestId('page-guide')).toBeNull()
  })
  it('links follow the teacher area and show plain text where the page is not there', () => {
    at('/teacher/roll-setup', 'roll_setup')
    fireEvent.click(screen.getByRole('button', { name: 'How to use this page' }))
    expect(screen.getByRole('link', { name: /Next: Year sections/ })).toHaveAttribute('href', '/teacher/year-sections')
    expect(screen.queryByRole('link', { name: /Before this/ })).toBeNull()
    expect(screen.getByText(/Before this: Next year/)).toBeInTheDocument()
  })
  it('every guide has its text in bn and en, and every neighbour is a guide', () => {
    for (const [page, g] of Object.entries(GUIDES)) {
      for (const lang of [en, bn]) {
        const t = lang.app.guide[page]
        expect(t.title).toBeTruthy()
        for (let i = 1; i <= g.steps; i++) expect(t[`step${i}`]).toBeTruthy()
        for (let i = 1; i <= g.mistakes; i++) expect(t[`mistake${i}`]).toBeTruthy()
      }
      for (const n of [g.prev, g.next].filter(Boolean)) expect(GUIDES[n]).toBeTruthy()
    }
  })
  it('shows in Bangla', () => {
    i18n.changeLanguage('bn')
    at('/admin/exams', 'exams')
    fireEvent.click(screen.getByRole('button', { name: 'এই পাতা কীভাবে ব্যবহার করবেন' }))
    expect(screen.getByRole('link', { name: /এরপর: নম্বর দেওয়া/ })).toHaveAttribute('href', '/admin/exams')
  })
})
