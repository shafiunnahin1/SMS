import { nameIn } from '../brand/institutionName'

// D379 (5): the software's name on the legal pages, and where its maker is reached
export const PLATFORM = 'SN-LMS'
const PLATFORM_CONTACT = 'SN-LMS (snlms.com)'

/** what the placeholders of a legal text stand for: the institution's name and contact are the ones of the general settings */
export const legalValues = (institution, locale) => ({
  institution_name: nameIn(institution, locale) || PLATFORM, platform_name: PLATFORM,
  contact: [institution?.phone, institution?.email].filter(Boolean).join(', ') || nameIn(institution, locale) || PLATFORM_CONTACT, platform_contact: PLATFORM_CONTACT,
})

/** the platform's starting text, public/legal/{doc}.{locale}.md (Bangla when a language has none) */
export async function platformText(doc, locale) {
  for (const lang of [locale, 'bn']) {
    const r = await fetch(`/legal/${doc}.${lang}.md`)
    if (r.ok && !(r.headers.get('content-type') ?? '').includes('text/html')) return r.text()   // a missing file comes back as the app's own page
  }
  throw new Error('legal text missing')
}
