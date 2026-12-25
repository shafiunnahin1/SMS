import { describe, it, expect } from 'vitest'
import { mapFrame, mapPage, placeText } from '../features/public-site/mapPlace'

// D371 WEBD.9: the place written for the map. The same examples as in api/tests/Feature/PublicSite/WebsiteSettingsTest.php: the page
// and the server must read them alike, or the place seen before saving would not be the one on the home page.
describe('the place on the map (D371 WEBD.9)', () => {
  it.each([
    ['২৩.৭২৭৫, ৯০.৪০৪২', '23.7275, 90.4042'], ['-২৩.৭২৭৫,৯০.৪০৪২', '-23.7275,90.4042'], ['২৩°৪৩\'৩৯.০"N ৯০°২৪\'১৫.১"E', '23°43\'39.0"N 90°24\'15.1"E'], ['٢٣.٧٢٧٥, ٩٠.٤٠٤٢', '23.7275, 90.4042'],
    ['23.7275, 90.4042', '23.7275, 90.4042'],
  ])('coordinates come in English digits: %s', (typed, text) => { expect(placeText(typed)).toBe(text) })

  it.each(['৩২ নম্বর আদর্শ স্কুল, সাভার', 'Fixture School, Fixture Upazila', 'P98M+QX2 ঢাকা'])('a name stays as it is typed: %s', (typed) => { expect(placeText(typed)).toBe(typed) })

  it('nothing typed is an empty place', () => { for (const v of [undefined, null, '', '   ']) expect(placeText(v)).toBe('') })

  it('the text cannot add anything of its own to the address', () => {
    const text = 'A & B, "C" #1?output=x&key=y'
    for (const url of [new URL(mapFrame(text)), new URL(mapPage(text))]) expect([url.searchParams.get('q') ?? url.searchParams.get('query'), url.searchParams.has('key'), url.hash]).toEqual([text, false, ''])
    expect(mapFrame('Fixture road')).toBe('https://maps.google.com/maps?q=Fixture%20road&output=embed')
    expect(mapPage('Fixture road')).toBe('https://www.google.com/maps/search/?api=1&query=Fixture%20road')
  })
})
