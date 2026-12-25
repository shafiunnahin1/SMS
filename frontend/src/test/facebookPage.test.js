import { describe, it, expect } from 'vitest'
import { facebookFrame, facebookPage } from '../features/public-site/facebookPage'

// D370 WEBD.8 (4): only the address of a page itself goes into Facebook's page frame, cleaned of everything else it carried. Synthetic names.
describe('facebookPage', () => {
  it.each([
    ['https://www.facebook.com/fixture.school', 'fixture.school'],
    ['https://facebook.com/fixture.school/', 'fixture.school'],
    ['https://m.facebook.com/fixture.school?mibextid=abc&ref=x#top', 'fixture.school'],
    ['https://web.facebook.com/Fixture-School-123456789', 'Fixture-School-123456789'],
    ['https://bn-in.facebook.com/fixture.school', 'fixture.school'],
    ['https://fb.com/fixture.school', 'fixture.school'],
    ['https://www.facebook.com/profile.php?id=61550000000001&sk=about', 'profile.php?id=61550000000001'],
    ['https://www.facebook.com/p/Fixture-School-61550000000001/', 'p/Fixture-School-61550000000001'],
    ['https://www.facebook.com/people/Fixture-School/61550000000001/', 'people/Fixture-School/61550000000001'],
    ['https://www.facebook.com/pages/Fixture-School/123456789', 'pages/Fixture-School/123456789'],
    ['https://www.facebook.com/pages/category/School/Fixture-School-123456789/', 'pages/category/School/Fixture-School-123456789'],
    ['https://www.facebook.com/নমুনা-স্কুল-123456789/', `${encodeURIComponent('নমুনা-স্কুল')}-123456789`],
  ])('%s is a page', (link, page) => expect(facebookPage(link)).toBe(`https://www.facebook.com/${page}`))

  it.each([
    null, '', 'fixture.school', 'https://example.test/fixture.school', 'https://facebook.com.example.test/fixture.school', 'https://notfacebook.com/fixture.school',
    'https://www.facebook.com@example.test/fixture.school', 'https://www.facebook.com', 'https://www.facebook.com/groups/123456', 'https://www.facebook.com/share/1AbCdEf/',
    'https://www.facebook.com/share/p/1AbCdEf/', 'https://www.facebook.com/fixture.school/posts/pfbid0abc', 'https://www.facebook.com/fixture.school/photos',
    'https://www.facebook.com/photo.php?fbid=1', 'https://www.facebook.com/photo/?fbid=1', 'https://www.facebook.com/watch/?v=1', 'https://www.facebook.com/events/123456',
    'https://www.facebook.com/permalink.php?story_fbid=1&id=2', 'https://www.facebook.com/profile.php', 'https://www.facebook.com/profile.php?id=x',
    'https://www.facebook.com/people/Fixture', 'https://www.facebook.com/people/Fixture-School/61550000000001/posts/123456', 'https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.test', 'https://apps.facebook.com/fixture', 'https://fb.me/fixture.school',
  ])('%s is not', (link) => expect(facebookPage(link)).toBeNull())

  it('the frame is never wider than 500 px nor smaller than Facebook allows', () => {
    const size = (w, h) => { const q = new URL(facebookFrame('https://www.facebook.com/fixture.school', w, h)).searchParams; return [q.get('width'), q.get('height')] }
    expect(size(700, 576)).toEqual(['500', '576'])
    expect(size(318, 448)).toEqual(['318', '448'])
    expect(size(0, 0)).toEqual(['180', '70'])
  })
})
