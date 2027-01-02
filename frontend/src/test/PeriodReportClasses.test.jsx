import { it, expect, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import api from '../api/axios'
import PeriodReport from '../pages/attendance/PeriodReport'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))

// D401 NAM.1: no class is chosen before the section here, so each section is listed with its class
it('lists every section with its class', async () => {
  api.get.mockResolvedValue({ data: { data: [{ id: 1, name: '', short: '2027', title: 'Play - 2027', label: 'Play - 2027' }, { id: 2, name: '', short: '2027', title: 'One - 2027', label: 'One - 2027' }] } })
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PeriodReport /></MemoryRouter></QueryClientProvider>)
  expect(await screen.findByRole('option', { name: 'Play - 2027' })).toBeInTheDocument()
  expect(screen.getByRole('option', { name: 'One - 2027' })).toBeInTheDocument()
  expect(screen.queryByRole('option', { name: '2027' })).toBeNull()
})
