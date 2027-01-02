import { useInstitutionStore } from '../../store/institutionStore'

/** D390 TCH.2: a self-registered teacher (institution type `teachers`) buys from the own wallet, for the teacher alone; the question
 *  bank's texts that name the institution then use their `_own` twin */
export const useOwnBank = () => {
  const own = useInstitutionStore(s => s.institution?.institution_type === 'teachers')
  return { own, k: (key) => (own ? `${key}_own` : key) }
}
