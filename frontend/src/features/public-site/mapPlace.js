const DIGITS = '০১২৩৪৫৬৭৮৯٠١٢٣٤٥٦٧٨٩'

// D371 WEBD.9: the place the admin writes for the map of the glossy home page, a name or coordinates. Google finds coordinates in English
// digits only, so they are turned here just as the server does when it saves them (PublicSiteService::mapPlace); a name stays as typed.
export function placeText(typed) {
  const text = String(typed ?? '').trim()
  return /\p{L}/u.test(text.replace(/[NSEW]/g, '')) ? text : text.replace(/[০-৯٠-٩]/g, d => DIGITS.indexOf(d) % 10)
}

// where Google shows a place: on its own page, and in a frame of ours
export const mapPage = (place) => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(place)}`
export const mapFrame = (place) => `https://maps.google.com/maps?q=${encodeURIComponent(place)}&output=embed`
