// docs/I18N.md section 3.4: Latin digits in every language; Asia/Dhaka dates
const TAG = { bn: 'bn-BD-u-nu-latn', en: 'en-BD', ar: 'ar-u-nu-latn' }
const tag = (l) => TAG[l] ?? TAG.bn

export const fmtNumber = (n, l) => new Intl.NumberFormat(tag(l)).format(n)
export const fmtMoney = (n, l) => '৳' + new Intl.NumberFormat(tag(l), { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(n))
export const fmtDate = (d, l) => new Intl.DateTimeFormat(tag(l), { dateStyle: 'medium', timeZone: 'Asia/Dhaka' }).format(new Date(d))
// one day as YYYY-MM-DD, for a list or a date field. The server may send a day as the moment it begins in Dhaka
// ("2026-12-31T18:00:00Z" is 1 January 2027), so a moment is read in Dhaka time; cutting off its first ten characters gives the day before
export const dayOf = (v) => (String(v).includes('T') ? new Date(v).toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' }) : String(v).slice(0, 10))
// today in Dhaka as YYYY-MM-DD (n = days from today), and the present month as YYYY-MM. `toISOString()` alone is the day in UTC: from
// midnight to 6 in the morning that is still yesterday
export const dhakaDay = (n = 0) => dayOf(new Date(Date.now() + n * 86400000).toISOString())
export const dhakaMonth = () => dhakaDay().slice(0, 7)
export const fmtTime = (d, l) => new Intl.DateTimeFormat(tag(l), { hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Dhaka' }).format(new Date(d))
