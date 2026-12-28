import { describe, it, expect } from 'vitest'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

// D378 (1) PRIV.1, D383 (8) WIFI.5: the app's privacy page holds exactly the approved texts, in Bangla and English, with one effective date
const read = (f) => readFileSync(resolve(process.cwd(), f), 'utf8')
// section 9 of the D383 draft, its quoted lines in order: the old Bangla sentence, the new one, the added part; the new English sentence, the added part
const [oldBn, newBn, addBn, newEn, addEn] = read('../owner/decision-D383-router-attendance-draft.md').split('## ৯. ')[1].split('## ১০. ')[0]
  .split('\n').filter(l => l.startsWith('> ')).map(l => l.slice(2).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>'))
const oldEn = 'It does not access your location, contacts, camera or microphone.'

describe('IPS Live privacy page (D378, D383)', () => {
  const page = read('public/ips-live/privacy/index.html')
  it('has the four approved parts word for word', () => {
    const parts = [...read('../owner/decision-D378-browser-push-crashlytics-draft.md').matchAll(/```html\n([\s\S]*?)```/g)].map(m => m[1].trimEnd().replace(oldBn, newBn).replace(oldEn, newEn))   // D383 (8) replaces one sentence of D378 in each language
    expect(parts).toHaveLength(4)
    for (const p of parts) expect(page.split(p)).toHaveLength(2)
  })
  it('has the part on teacher and staff attendance word for word, once in each language, and not the old sentences', () => {
    const [bn, en] = page.split('<section id="en"')
    for (const [half, sentence, part] of [[bn, newBn, addBn], [en, newEn, addEn]]) {
      expect(half.split(sentence)).toHaveLength(2)
      expect(half.split(`  <li>${part}</li>\n`)).toHaveLength(2)
      expect(half.indexOf(part)).toBeGreaterThan(half.indexOf(sentence))   // "described below"
    }
    expect(page).not.toContain(oldBn)
    expect(page).not.toContain(oldEn)
  })
  it('no longer has the old lines and shows the new date in both languages', () => {
    expect(page).not.toMatch(/অ্যানালিটিক্স বা ট্র্যাকিং|analytics or tracking tools|providers for SMS, online/)
    expect(page).toContain('কার্যকর: ২৯ ডিসেম্বর ২০২৬')
    expect(page).toContain('Effective: 29 December 2026')
  })
})
