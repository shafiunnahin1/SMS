import i18n from '../../i18n'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'

export const newKey = () => (globalThis.crypto?.randomUUID ? globalThis.crypto.randomUUID() : `${Date.now()}-${Math.random()}`)

// D200 SUBL.4/5: every slot action carries a fresh Idempotency-Key and the version + source digest the list was read with;
// a stale list is answered 409 and the caller reloads.
// The interceptor is silent on a refusal of this kind, so the server's own words are shown here before the caller goes on.
export const tellRefusal = (e) => {
  if ([404, 409, 422].includes(e.response?.status)) useUiStore.getState().addToast(Object.values(e.response.data?.errors ?? {})[0]?.[0] ?? e.response.data?.message ?? i18n.t('common.error'), 'error')
}
export const slotAction = (method, slot, suffix, body = {}) => api.request({
  method, url: `/hr/leaves/${slot.leave_id}/substitution-slots/${slot.id}/${suffix}`, headers: { 'Idempotency-Key': newKey() },
  data: { ...body, expected_versions: { slot: String(slot.version), source: slot.source } },
}).catch((e) => { tellRefusal(e); throw e })

/** a period that has begun can no longer be arranged */
export const started = (s) => new Date(`${s.occurrence_date}T${s.source_start_time}:00+06:00`) <= new Date()
/** the keys every cover screen reads; after a change all of them are read again */
export const COVER_KEYS = ['hr/leaves', 'cover-leave', 'cover-candidates', 'cover-needing']
