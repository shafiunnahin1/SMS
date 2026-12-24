import { describe, it, expect, vi } from 'vitest'
import { printLayout, allStudents } from '../features/students/studentPrint'

// D361 PRB.2: the A4 student list
const st = (id, over = {}) => ({ id, name: `S${id}`, guardian_phone: '0171000000' + id, roll_no: id, program: { name: '৬' }, batch: { name: 'ক', academic_year: '২০২৬' },
  present_address: { house: `বাড়ি ${id}`, village: 'ছলিমাবাদ', union: 'ছলিমাবাদ ইউনিয়ন', upazila: 'বাঞ্ছারামপুর', district: 'ব্রাহ্মণবাড়িয়া' }, ...over })

describe('student list print layout (D361 PRB.2)', () => {
  it('puts the year, the one class and a shared village and union above the list', () => {
    const l = printLayout([st(1), st(2)])
    expect(l.years).toEqual(['২০২৬'])
    expect(l.program).toBe('৬')
    expect(l.showClass).toBe(false)
    expect(l.shared).toEqual({ district: 'ব্রাহ্মণবাড়িয়া', upazila: 'বাঞ্ছারামপুর', union: 'ছলিমাবাদ ইউনিয়ন', village: 'ছলিমাবাদ' })
    expect(l.rows[0].address).toBe('বাড়ি 1')
    expect(l.rows[0].phone).toBe('01710000001')
  })
  it('keeps the village in each row when only the union is shared, and the class column when classes differ', () => {
    const l = printLayout([st(1), st(2, { program: { name: '৭' }, present_address: { ...st(2).present_address, village: 'দড়িকান্দি' } })])
    expect(l.program).toBeNull()
    expect(l.showClass).toBe(true)
    expect(l.shared.union).toBe('ছলিমাবাদ ইউনিয়ন')
    expect(l.shared.village).toBeUndefined()
    expect(l.rows[1].address).toBe('বাড়ি 2, দড়িকান্দি')
    expect(l.rows[1].klass).toBe('৭ - ক')
  })
  it('fetches every page with the same filters', async () => {
    const get = vi.fn(async (_u, { params }) => ({ data: { data: [st(params.page)], meta: { last_page: 3 } } }))
    const all = await allStudents(get, { program_id: '5' })
    expect(all.map(s => s.id)).toEqual([1, 2, 3])
    expect(get.mock.calls.map(c => c[1].params)).toEqual([1, 2, 3].map(page => ({ program_id: '5', page, per_page: 100 })))
  })
})
