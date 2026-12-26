import { describe, it, expect } from 'vitest'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

// D378 (1) PRIV.1: the app's privacy page holds exactly the approved text, in Bangla and English, with one effective date
const read = (f) => readFileSync(resolve(process.cwd(), f), 'utf8')
describe('IPS Live privacy page (D378)', () => {
  const page = read('public/ips-live/privacy/index.html')
  it('has the four approved parts word for word', () => {
    const parts = [...read('../owner/decision-D378-browser-push-crashlytics-draft.md').matchAll(/```html\n([\s\S]*?)```/g)].map(m => m[1].trimEnd())
    expect(parts).toHaveLength(4)
    for (const p of parts) expect(page.split(p)).toHaveLength(2)
  })
  it('no longer has the old lines and shows the new date in both languages', () => {
    expect(page).not.toMatch(/অ্যানালিটিক্স বা ট্র্যাকিং|analytics or tracking tools|providers for SMS, online/)
    expect(page).toContain('কার্যকর: ২৭ ডিসেম্বর ২০২৬')
    expect(page).toContain('Effective: 27 December 2026')
  })
})
