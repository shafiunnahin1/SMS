import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import bn from '../i18n/bn.json'
import en from '../i18n/en.json'

// The SN-LMS landing page (LND.1) names every module with subscription.module_names: the free modules were shown as raw keys.
const config = readFileSync(resolve(process.cwd(), '../api/config/subscriptions.php'), 'utf8')   // vitest runs in frontend/
const free = [...config.match(/'free_modules'\s*=>\s*\[([^\]]*)\]/)[1].matchAll(/'([a-z_]+)'/g)].map(m => m[1])

describe('module names (LND.1)', () => {
  it('every free module has a Bangla and an English name', () => {
    expect(free.length).toBeGreaterThan(0)
    for (const key of free) {
      expect(bn.app.subscription.module_names[key], `bn ${key}`).toBeTruthy()
      expect(en.app.subscription.module_names[key], `en ${key}`).toBeTruthy()
      expect(bn.app.subscription.module_names[key], `bn ${key}`).not.toBe(key)
    }
  })
})
