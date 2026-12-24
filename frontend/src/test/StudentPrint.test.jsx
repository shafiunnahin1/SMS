import { describe, it, expect, vi } from 'vitest'
import { printLayout, allStudents } from '../features/students/studentPrint'

// D361 PRB.2 / D362 PRB.3: the A4 student list
const st = (id, over = {}) => ({ id, name: `S${id}`, father_name: `F${id}`, guardian_phone: '0171000000' + id, roll_no: id, program: { name: '৬' }, batch: { name: 'ক', academic_year: '২০২৬' },
  present_address: { house: `বাড়ি ${id}`, area: `পাড়া ${id}`, village: 'ছলিমাবাদ', union: 'ছলিমাবাদ ইউনিয়ন', upazila: 'বাঞ্ছারামপুর', district: 'ব্রাহ্মণবাড়িয়া' }, ...over })
const addr = (id, over) => ({ ...st(id).present_address, ...over })

describe('student list print layout (D362 PRB.3)', () => {
  it('puts the year and the whole shared address above one table captioned with its class and section (D363), no address column', () => {
    const l = printLayout([st(1), st(2)])
    expect(l.years).toEqual(['২০২৬'])
    expect([l.program, l.section]).toEqual(['৬', 'ক'])
    expect(l.shared).toEqual({ district: 'ব্রাহ্মণবাড়িয়া', upazila: 'বাঞ্ছারামপুর', union: 'ছলিমাবাদ ইউনিয়ন', village: 'ছলিমাবাদ' })
    expect(l.showAddress).toBe(false)
    expect(l.tables).toHaveLength(1)
    expect(l.tables[0].caption).toBe('৬ - ক')
    expect(l.tables[0].rows[0]).toMatchObject({ name: 'S1', father: 'F1', phone: '01710000001', roll: 1, area: 'পাড়া 1' })
  })
  it('gives each village of one union its own captioned table, still with no address column', () => {
    const l = printLayout([st(1), st(2, { present_address: addr(2, { village: 'দড়িকান্দি' }) }), st(3)])
    expect(l.shared.union).toBe('ছলিমাবাদ ইউনিয়ন')
    expect(l.showAddress).toBe(false)
    expect(l.tables.map(g => [g.caption, g.rows.map(r => r.id)])).toEqual([['৬ - ক, ছলিমাবাদ', [1, 3]], ['৬ - ক, দড়িকান্দি', [2]]])
  })
  it('splits several classes or sections into captioned tables', () => {
    const l = printLayout([st(1), st(2, { batch: { name: 'খ', academic_year: '২০২৬' } }), st(3, { program: { name: '৭' } })])
    expect(l.program).toBeNull()
    expect(l.tables.map(g => g.caption)).toEqual(['৬ - ক', '৬ - খ', '৭ - ক'])
    const s = printLayout([st(1), st(2, { batch: { name: 'খ', academic_year: '২০২৬' } })])
    expect([s.program, s.section]).toEqual(['৬', null])
    expect(s.tables.map(g => g.caption)).toEqual(['৬ - ক', '৬ - খ'])
  })
  it('adds an address column only for levels that differ and are not captioned', () => {
    const l = printLayout([st(1), st(2, { present_address: addr(2, { union: 'অন্য ইউনিয়ন', village: 'দড়িকান্দি' }) })])
    expect(l.showAddress).toBe(true)
    expect(l.tables).toHaveLength(1)
    expect(l.tables[0].rows[1].address).toBe('দড়িকান্দি, অন্য ইউনিয়ন')
  })
  it('fetches every page with the same filters', async () => {
    const get = vi.fn(async (_u, { params }) => ({ data: { data: [st(params.page)], meta: { last_page: 3 } } }))
    const all = await allStudents(get, { program_id: '5' })
    expect(all.map(s => s.id)).toEqual([1, 2, 3])
    expect(get.mock.calls.map(c => c[1].params)).toEqual([1, 2, 3].map(page => ({ program_id: '5', page, per_page: 100 })))
  })
})

describe('the group in the student list (classes 9-12)', () => {
  it('writes the group in each caption, and splits several groups into captioned tables (D363)', async () => {
    const { printLayout } = await import('../features/students/studentPrint')
    const st = (id, group) => ({ id, name: 'ক', program: { name: 'Class 9' }, batch: { name: 'A', group } })
    const one = printLayout([st(1, 'বিজ্ঞান'), st(2, 'বিজ্ঞান')])
    expect(one.tables.map(x => x.caption)).toEqual(['Class 9 - বিজ্ঞান - A'])
    const two = printLayout([st(1, 'বিজ্ঞান'), st(2, 'ব্যবসায়')])
    expect(two.tables.map(x => x.caption)).toEqual(['Class 9 - বিজ্ঞান - A', 'Class 9 - ব্যবসায় - A'])
  })
})
