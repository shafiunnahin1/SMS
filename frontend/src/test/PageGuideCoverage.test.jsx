import { describe, it, expect } from 'vitest'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { menuPageKeys, guideKeyOf } from '../features/guide/PageGuide'

// D350 GDE.2: every institution menu page has a guide text (api/database/seeders/data/page-guides.json, which the seeder copies
// into empty pages). PENDING lists the pages not written yet; GDE.3-GDE.7 write them and remove them from this list, which ends
// empty in GDE.7. A page may not be in both, and the list may hold no page that left the menu.
const PENDING = [
]

const texts = JSON.parse(readFileSync(resolve(__dirname, '../../../api/database/seeders/data/page-guides.json'), 'utf8'))
const KEY = /^[a-z0-9][a-z0-9/_-]{0,59}$/

describe('every menu page has a guide (D350)', () => {
  it('each menu page is written or still pending, never both', () => {
    const pages = menuPageKeys()
    const missing = pages.filter(k => !texts[k] && !PENDING.includes(k))
    expect(missing).toEqual([])
    expect(PENDING.filter(k => texts[k])).toEqual([])
    expect(PENDING.filter(k => !pages.includes(k))).toEqual([])
    expect(new Set(PENDING).size).toBe(PENDING.length)
  })

  it('every written text is complete in bn and en and has a valid page key', () => {
    for (const [key, g] of Object.entries(texts)) {
      if (key.startsWith('_')) continue
      expect(key).toMatch(KEY)
      for (const f of ['title_bn', 'title_en']) expect(g[f], `${key} ${f}`).toBeTruthy()
      for (const f of ['steps_bn', 'steps_en', 'mistakes_bn', 'mistakes_en']) expect(g[f].length, `${key} ${f}`).toBeGreaterThan(0)
      expect(g.steps_bn.length, `${key} steps`).toBe(g.steps_en.length)
      expect(g.mistakes_bn.length, `${key} mistakes`).toBe(g.mistakes_en.length)
    }
  })

  it('a menu page path finds its guide key; other paths do not', () => {
    expect(guideKeyOf('/admin/students')).toBe('admin/students')
    expect(guideKeyOf('/admin/students/')).toBe('admin/students')
    expect(guideKeyOf('/admin/students/12')).toBeNull()
    expect(guideKeyOf('/super-admin/dashboard')).toBeNull()
  })
})
