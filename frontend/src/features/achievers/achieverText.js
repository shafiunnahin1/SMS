// D318 ACH.2: one line for an achiever - a scholarship ("Class 5 scholarship · Talentpool"), an SSC / HSC result ("SSC · GPA 5.00 (A+)"),
// or the free-text achievement. Talentpool / general are translated; a kind the institution typed in is shown as typed.
export const KINDS = ['talentpool', 'general']

export function achieverText(a, t) {
  if (!a.exam) return a.achievement ?? ''
  if (a.exam.startsWith('scholarship_')) {
    const kind = KINDS.includes(a.scholarship_kind) ? t(`ach.kind.${a.scholarship_kind}`) : a.scholarship_kind
    return `${t(`ach.exam.${a.exam}`)} · ${kind}`
  }
  return `${t(`ach.exam.${a.exam}`)} · ${t('ach.gpa_line', { gpa: a.gpa, grade: a.grade })}`
}
