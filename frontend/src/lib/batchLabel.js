import i18n from '../i18n'

const digits = (s) => (i18n.language?.startsWith('bn') ? String(s).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]) : String(s))

// D401 NAM.1: the server (App\Support\SectionName) makes every section name and sends it three ways:
// `short` = without the class (pickers and lists that show the class beside it), `title` = on its own, `label` = with the class in
// every institution. `name` is only what the institution typed: for the form and for matching, not for showing.

// D397 BRD.1: a section of an earlier academic year says so: 'A (2026 · SSC examinees)'. The server sends `mark`. A name that already
// ends with its session (D401) keeps only the examinee mark.
export function batchMark(b) {
  const m = b?.mark
  if (!m || (b.short && !m.exam)) return ''
  return ` (${[digits(m.year), m.exam ? i18n.t(`examinee_fees.${m.exam}`) : null].filter(Boolean).join(' · ')})`
}

/** the section with its mark, where the class is already shown */
export const batchName = (b) => `${b?.short || b?.title || b?.name || ''}${batchMark(b)}`

/** the section on its own, without a class beside it */
export const batchTitle = (b) => `${b?.title || b?.name || ''}${batchMark(b)}`

// D296 (4): 'Class — Group — Section — Session', leaving out what is missing. Older shapes fall back to the parts.
export function batchLabel(b, { withProgram = true } = {}) {
  if (!b) return ''
  if (withProgram && b.label) return b.label + batchMark(b)
  if (!withProgram && b.short) return batchName(b)
  const parts = [withProgram ? b.program?.name : null, b.group?.name, b.name]
  return parts.filter(p => p != null && String(p).trim() !== '').join(' — ') + batchMark(b)
}
