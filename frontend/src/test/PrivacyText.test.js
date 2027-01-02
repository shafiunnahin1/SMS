import { describe, it, expect } from 'vitest'
import { readFileSync } from 'node:fs'
import { parseLegal } from '../features/legal/renderLegal'

// D370 WEBD.8 (6): the home page's Facebook and Google frames tell those two companies about the visitor, and the privacy page says so in both
// languages. Whatever text the lawyer puts there later has to keep it.
describe('the privacy page on Facebook and Google (D370 WEBD.8)', () => {
  it.each([
    ['bn', ['Facebook (Meta)', 'Google', 'IP ঠিকানা', 'কুকি', 'স্ক্রল']],
    ['en', ['Facebook (Meta)', 'Google', 'IP address', 'cookies', 'scroll']],
  ])('%s', (locale, words) => {
    const { blocks } = parseLegal(readFileSync(`public/legal/privacy.${locale}.md`, 'utf8'))
    const said = blocks.filter(b => b.type === 'p' && words.every(w => b.text.includes(w)))
    expect(said).toHaveLength(1)
  })
})

// D387 (3) QBL.3: comments in the question bank are read in every institution, and the privacy page says what is shown there
describe('the privacy page on comments (D387)', () => {
  it.each([['bn', ['প্রশ্নব্যাংকে', 'সব প্রতিষ্ঠানের', 'প্রশ্নব্যাংক টিম', 'মোছা যায়']], ['en', ['question bank', 'all institutions', 'question bank team', 'delete your own comment']]])('%s', (locale, words) => {
    const { blocks } = parseLegal(readFileSync(`public/legal/privacy.${locale}.md`, 'utf8'))
    expect(blocks.filter(b => b.type === 'p' && words.every(w => b.text.includes(w)))).toHaveLength(1)
  })
})
