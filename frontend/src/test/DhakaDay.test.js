import { afterEach, describe, expect, it, vi } from 'vitest'
import { readdirSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { dhakaDay, dhakaMonth } from '../i18n/format'

// from midnight to 6 in the morning in Bangladesh the day in UTC is still yesterday
describe('today in Dhaka', () => {
  afterEach(() => vi.useRealTimers())
  const at = (now) => vi.useFakeTimers({ toFake: ['Date'], now: new Date(now) })

  it('is the new day, month and year right after midnight in Dhaka', () => {
    at('2026-12-31T17:59:00Z')
    expect([dhakaDay(), dhakaMonth()]).toEqual(['2026-12-31', '2026-12'])
    at('2026-12-31T18:01:00Z')
    expect([dhakaDay(), dhakaMonth(), dhakaDay(1), dhakaDay(-1), dhakaDay(-365)]).toEqual(['2027-01-01', '2027-01', '2027-01-02', '2026-12-31', '2026-01-01'])
    at('2027-01-01T06:00:00Z')
    expect(dhakaDay()).toBe('2027-01-01')
  })

  it('is asked from format.js: no page cuts the day out of the UTC time', () => {
    const src = resolve(__dirname, '..')
    const wrong = readdirSync(src, { recursive: true }).filter(f => /\.jsx?$/.test(f) && !f.startsWith('test'))
      .filter(f => /new Date\(\)\.toISOString\(\)|86400000\)\.toISOString\(\)\.slice/.test(readFileSync(resolve(src, f), 'utf8')))
    expect(wrong).toEqual([])
  })
})
