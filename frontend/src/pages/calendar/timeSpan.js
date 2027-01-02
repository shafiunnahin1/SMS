const one = (v, locale) => (v ? new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD-u-nu-latn' : locale === 'ar' ? 'ar-u-nu-latn' : 'en-BD', { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'UTC' }).format(new Date(`2024-01-01T${v}:00Z`)) : '…')

/** '09:00', '14:00' -> 9:00 AM – 2:00 PM; a missing edge is … (I18N.md 3.4: Latin digits) */
export const timeSpan = (start, end, locale) => (end ? `${one(start, locale)} – ${one(end, locale)}` : one(start, locale))
