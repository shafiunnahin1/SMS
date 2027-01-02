import { describe, it, expect } from 'vitest'
import i18n from '../i18n'

// D318 (5): the dashboard's SMS credit card is called the wallet balance (the amount does not change)
describe('wallet balance label (D318)', () => {
  it('names the dashboard card in both languages', async () => {
    await i18n.changeLanguage('bn')
    expect(i18n.t('dashboard.sms_balance')).toBe('ওয়ালেট ব্যালেন্স')
    await i18n.changeLanguage('en')
    expect(i18n.t('dashboard.sms_balance')).toBe('Wallet balance')
  })
})
