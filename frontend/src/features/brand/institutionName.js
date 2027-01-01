import { useEffect, useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { useInstitutionStore } from '../../store/institutionStore'

// CONT.1 (owner, 2026-12-27): the institution's name is written in one place, the general settings, and every page takes it from here:
// the English name on an English page once there is one, else the main (Bangla) name.
export const nameIn = (institution, language) => ((language ?? '').startsWith('en') && institution?.name_en) || institution?.name || ''

export function useInstitutionName() {
  const { i18n } = useTranslation()
  return nameIn(useInstitutionStore(s => s.institution), i18n.language)
}

// The browser tab carries the institution's name on every page of its address. The title the server wrote into a public page (its own
// search title, or the name with the page's name) stays; only the app's own built-in title, or the name set here before, is replaced
// ('Education Management' is the built-in title of a page the browser kept from before).
export function useTabTitle() {
  const name = useInstitutionName()
  const last = useRef(null)
  useEffect(() => {
    if (!name || !['SN-LMS', 'Education Management', '', last.current].includes(document.title)) return
    document.title = name
    last.current = name
  }, [name])
}
