import i18n from '../i18n'

const digits = (s) => (i18n.language?.startsWith('bn') ? String(s).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]) : String(s))

// D397 BRD.1: a section of an earlier academic year says so in every picker: 'A (2026 · SSC examinees)'. The server sends `mark`.
export function batchMark(b) {
  const m = b?.mark
  if (!m) return ''
  return ` (${[digits(m.year), m.exam ? i18n.t(`examinee_fees.${m.exam}`) : null].filter(Boolean).join(' · ')})`
}

/** the section's own name with its mark, for the pickers that already show the class */
export const batchName = (b) => `${b?.name ?? ''}${batchMark(b)}`

// D296 (4): one way to name a section everywhere - 'Class — Group — Section', leaving out what is missing.
// The server sends `label` on batch lists; older shapes fall back to the parts.
export function batchLabel(b, { withProgram = true } = {}) {
  if (!b) return ''
  if (withProgram && b.label) return b.label + batchMark(b)
  const parts = [withProgram ? b.program?.name : null, b.group?.name, b.name]
  return parts.filter(p => p != null && String(p).trim() !== '').join(' — ') + batchMark(b)
}
