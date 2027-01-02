import { expect, it, beforeEach, afterEach, vi } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import BatchForm from '../features/academic/BatchForm'
import i18n from '../i18n'
import { batchLabel, batchName, batchTitle } from '../lib/batchLabel'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const form = (type, batch) => {
  useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {}, institution: { institution_type: type } })
  api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/programs' ? [{ id: 2, name: 'প্রথম', has_groups: false }] : [] } }))
  for (const k of ['post', 'put']) api[k].mockReset().mockResolvedValue({ data: { data: { id: 3 } } })
  return render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><BatchForm batch={batch} onDone={() => {}} onCancel={() => {}} /></MemoryRouter></QueryClientProvider>)
}

// D401 NAM.1: the server makes the name; the screens only choose whether the class is beside it
const nine = { name: 'ক', short: 'বিজ্ঞান — ক — ২০২৭-২৮', title: 'নবম — বিজ্ঞান — ক — ২০২৭-২৮', label: 'নবম — বিজ্ঞান — ক — ২০২৭-২৮' }
let was
beforeEach(async () => { was = i18n.language; await i18n.changeLanguage('bn') })
afterEach(() => i18n.changeLanguage(was))

it('shows the class once and never the typed name of a list without sections', () => {
  expect(batchName(nine)).toBe('বিজ্ঞান — ক — ২০২৭-২৮')
  expect(batchLabel(nine)).toBe('নবম — বিজ্ঞান — ক — ২০২৭-২৮')
  expect(batchLabel(nine, { withProgram: false })).toBe('বিজ্ঞান — ক — ২০২৭-২৮')
  const whole = { name: 'পুরো শ্রেণি', short: '২০২৭', title: 'প্রথম — ২০২৭' }
  expect(batchName(whole)).toBe('২০২৭')
  expect(batchTitle(whole)).toBe('প্রথম — ২০২৭')
  expect(batchName({ name: '', short: null, title: 'প্রথম' })).toBe('প্রথম')
})

it('does not write an earlier year twice but keeps the examinee mark (D397)', () => {
  expect(batchName({ name: 'ক', short: 'ক — ২০২৬', mark: { year: '2026', exam: null } })).toBe('ক — ২০২৬')
  expect(batchName({ name: 'ক', short: 'ক — ২০২৫-২৬', mark: { year: '2026', exam: 'ssc' } })).toBe('ক — ২০২৫-২৬ (২০২৬ · SSC পরীক্ষার্থী)')
})

it('lets a school leave the section empty; a coaching centre must name its batch', async () => {
  for (const [type, sent] of [['school', 1], ['coaching', 0]]) {
    const view = form(type)
    await screen.findByRole('option', { name: 'প্রথম' })
    const program = document.querySelector('[name=program_id]')
    fireEvent.change(program, { target: { value: '2' } })
    fireEvent.submit(program.closest('form'))
    if (sent) {
      await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
      expect(api.post.mock.calls[0][1]).toMatchObject({ program_id: '2', name: null })
    } else {
      await waitFor(() => expect(document.querySelector('[name=name]').getAttribute('aria-invalid')).toBe('true'))
      expect(api.post).not.toHaveBeenCalled()
    }
    view.unmount()
  }
})

it('has no name to type for the list without sections and keeps the stored one', async () => {
  form('school', { id: 9, program_id: 2, name: 'পুরো শ্রেণি', whole_class: true, subject_teachers: [] })
  await screen.findByRole('option', { name: 'প্রথম' })
  expect(document.querySelector('[name=name]')).toBeNull()
  fireEvent.submit(document.querySelector('form'))
  await waitFor(() => expect(api.put).toHaveBeenCalled())
  expect(api.put.mock.calls[0][1].name).toBe('পুরো শ্রেণি')
})
