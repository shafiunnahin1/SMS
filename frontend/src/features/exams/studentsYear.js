import i18n from '../../i18n'

/** 'Students of 2027' or 'SSC examinees (2026)'; y.id null = the batch of the exam is not known yet */
export function studentsYear(y) {
  if (!y) return ''
  if (y.id === null) return i18n.t('exam_students.unset')
  return y.exam ? i18n.t('exam_students.examinees', { who: i18n.t(`examinee_fees.${y.exam}`), year: y.year }) : i18n.t('exam_students.year', { year: y.year })
}
