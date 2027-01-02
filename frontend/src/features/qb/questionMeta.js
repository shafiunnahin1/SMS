// D73 (QB.13): qbank's question code and source history, shown and stored without new columns.

/** QAE-<type initials>-<id, 6 digits>: one-word slugs in full (MCQ), longer ones by their initials (creative_question -> CQ) */
const SHORT = { creative: 'CQ', true_false: 'TF' }   // qbank's own short forms for slugs that are not their initials

export function questionCode(slug, id) {
  if (!id) return null
  if (SHORT[slug]) return `QAE-${SHORT[slug]}-${String(id).padStart(6, '0')}`
  const parts = String(slug ?? 'q').split(/[_-]+/).filter(Boolean)
  const abbr = (parts.length === 1 ? parts[0] : parts.map(p => p[0]).join('')).toUpperCase()
  return `QAE-${abbr}-${String(id).padStart(6, '0')}`
}

export const SOURCE_TYPES = ['board', 'school', 'college', 'madrasa', 'admission', 'model_test', 'book', 'other']

// a source row <-> the existing occurrence fields: note = source type, institution_name = full name, board = short name.
// An imported row has free text (or nothing) in its note; the server then works the type out (`source_types` of the question, App\Support\QbSource). The editor
// shows that type, and saves the note as it was unless the person picks another type. A row without a note whose board, institution
// or exam type was edited gets the shown type written down, or the server could work out another one.
const worked = (s) => JSON.stringify([s.full, s.short, s.exam_type].map(v => (v ?? '').trim()))
const noteOf = (s) => {
  if (!s.imported || s.type !== s.imported.type) return s.type || null
  return s.imported.note || (worked(s) === s.imported.fields ? null : s.type || null)
}
export const sourceToOccurrence = (s) => ({ note: noteOf(s), institution_name: s.full || null, board: s.short || null, exam_type: s.exam_type || null,
  question_number: s.question_number || null, set_label: s.set_label || null, page_reference: s.page_reference || null, year: s.year ? Number(s.year) : null })
export const occurrenceToSource = (o) => {
  const s = { type: SOURCE_TYPES.includes(o.note) ? o.note : (o.source_type ?? ''), full: o.institution_name ?? '', short: o.board ?? '', exam_type: o.exam_type ?? '',
    question_number: o.question_number ?? '', set_label: o.set_label ?? '', page_reference: o.page_reference ?? '', year: o.year ? String(o.year) : '' }
  return SOURCE_TYPES.includes(o.note) ? s : { ...s, imported: { note: o.note ?? '', type: s.type, fields: worked(s) } }
}
