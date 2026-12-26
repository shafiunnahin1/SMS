import { describe, it, expect, beforeEach } from 'vitest'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'

// D270 CDM.2: the domain screen explains a feature that is not on itself, so its request asks for no toast; every other 403 still toasts
describe('quiet feature_not_available (D270 CDM.2)', () => {
  const reject = api.interceptors.response.handlers.find(h => h)?.rejected
  beforeEach(() => { i18n.changeLanguage('en'); useUiStore.setState({ toasts: [] }) })

  it('stays quiet only when the request asks', async () => {
    await expect(reject({ response: { status: 403, data: { error: 'feature_not_available' } }, config: { quietForbidden: true } })).rejects.toBeTruthy()
    expect(useUiStore.getState().toasts).toHaveLength(0)
    await expect(reject({ response: { status: 403, data: { error: 'feature_not_available' } }, config: {} })).rejects.toBeTruthy()
    await expect(reject({ response: { status: 403, data: { error: 'forbidden' } }, config: { quietForbidden: true } })).rejects.toBeTruthy()
    expect(useUiStore.getState().toasts).toHaveLength(2)
  })
})
