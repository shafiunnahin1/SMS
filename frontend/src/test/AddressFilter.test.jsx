import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import StudentList from '../pages/admin/students/StudentList'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const OPTIONS = { district: ['Brahmanbaria', 'Comilla', 'Dhaka'], upazila: ['Bancharampur', 'Nabinagar'] }

// D318 AFL.1: the student list's present-address filter - a searchable dropdown per level, district > upazila > union > village > area
describe('student address filter (D318 AFL.1)', () => {
  beforeEach(() => {
    api.get.mockReset(); i18n.changeLanguage('en')
    api.get.mockImplementation((u, cfg) => Promise.resolve({ data: u === '/students/address-options' ? { data: OPTIONS[cfg.params.level] ?? [] }
      : u === '/students' ? { data: [], meta: { current_page: 1, last_page: 1 } } : { data: [] } }))
  })

  it('typing shortens the list; picking a district filters the students and opens the upazila', async () => {
    at(<StudentList />)
    const upazila = await screen.findByTestId('addr-upazila')
    expect(upazila).toBeDisabled()
    fireEvent.click(screen.getByTestId('addr-district'))
    const list = await screen.findByRole('listbox', { name: 'District' })
    await within(list).findByText('Comilla')
    fireEvent.change(screen.getByLabelText('Search District'), { target: { value: 'bra' } })
    expect(within(list).queryByText('Comilla')).toBeNull()
    fireEvent.click(within(list).getByText('Brahmanbaria'))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/students', expect.objectContaining({ params: expect.objectContaining({ addr: { district: 'Brahmanbaria' } }) })))
    expect(screen.getByTestId('addr-district')).toHaveTextContent('Brahmanbaria')
    expect(upazila).not.toBeDisabled()
    fireEvent.click(upazila)
    await screen.findByRole('listbox', { name: 'Upazila' })
    expect(api.get).toHaveBeenCalledWith('/students/address-options', { params: { level: 'upazila', addr: { district: 'Brahmanbaria' } } })
    fireEvent.click(await screen.findByText('Bancharampur'))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/students', expect.objectContaining({ params: expect.objectContaining({ addr: { district: 'Brahmanbaria', upazila: 'Bancharampur' } }) })))
    // a new district clears the upazila below it
    fireEvent.click(screen.getByTestId('addr-district'))
    fireEvent.click(within(await screen.findByRole('listbox', { name: 'District' })).getByText('Dhaka'))
    expect(screen.getByTestId('addr-upazila')).toHaveTextContent('All')
  })
})
