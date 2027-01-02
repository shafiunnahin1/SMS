import { describe, it, expect } from 'vitest'
import { occurrenceToSource, questionCode, sourceToOccurrence } from '../features/qb/questionMeta'

// D73 (QB.13): qbank's question code and the source history in the existing occurrence fields
describe('question meta', () => {
  it('builds qbank-style codes', () => {
    expect(questionCode('creative_question', 1)).toBe('QAE-CQ-000001')
    expect(questionCode('mcq', 12)).toBe('QAE-MCQ-000012')
    expect(questionCode('cloze_test_with_clues', 7)).toBe('QAE-CTWC-000007')
    expect(questionCode('creative', 3)).toBe('QAE-CQ-000003')
    expect(questionCode('mcq', null)).toBeNull()
  })
  it('keeps a source row through the occurrence fields', () => {
    const s = { type: 'board', full: 'ঢাকা বোর্ড', short: 'ঢা.বো.', exam_type: 'SSC', year: '2023' }
    expect(sourceToOccurrence(s)).toEqual({ note: 'board', institution_name: 'ঢাকা বোর্ড', board: 'ঢা.বো.', exam_type: 'SSC', question_number: null, set_label: null, page_reference: null, year: 2023 })
    expect(occurrenceToSource(sourceToOccurrence(s))).toEqual({ ...s, question_number: '', set_label: '', page_reference: '' })
  })
  it('shows the type the server worked out and keeps the imported note', () => {
    const row = { note: 'some site', source_type: 'board', board: 'Dhaka', institution_name: null, exam_type: 'SSC', year: 2022 }
    const s = occurrenceToSource(row)
    expect(s.type).toBe('board')
    expect(sourceToOccurrence(s)).toMatchObject({ note: 'some site', board: 'Dhaka' })
    expect(sourceToOccurrence({ ...s, year: '2021' }).note).toBe('some site')
    expect(sourceToOccurrence({ ...s, type: 'school' }).note).toBe('school')   // another type is the person's word
  })
  it('leaves an empty note empty until the row says something else', () => {
    const s = occurrenceToSource({ note: null, source_type: 'board', board: 'Dhaka', exam_type: 'SSC', year: 2022 })
    expect(s.type).toBe('board')
    expect(sourceToOccurrence(s).note).toBeNull()
    expect(sourceToOccurrence({ ...s, short: '' }).note).toBe('board')
  })
})
