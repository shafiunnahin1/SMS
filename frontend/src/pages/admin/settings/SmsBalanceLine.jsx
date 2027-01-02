import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useLocale } from '../../../ui/I18nProvider'
import { fmtMoney, fmtTime } from '../../../i18n/format'
import Button from '../../../components/Button'
import Ltr from '../../../components/bidi/Ltr'

// D267 SBAL.2: the BulkSMSBD account balance under an SMS key - the institution's own key (url /admin/settings/sms-sender,
// field `balance`) or the universal key (url /super/sms-settings, field `universal_balance`). Its own query, so the settings
// page never waits for the provider; "আবার দেখুন" asks with refresh=1 (the server throttles it). Read only.
export default function SmsBalanceLine({ url, field, label }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const key = ['sms-balance', url]
  const get = (refresh) => api.get(url, { params: refresh ? { balance: 1, refresh: 1 } : { balance: 1 } }).then(r => r.data.data[field] ?? null)
  const q = useQuery({ queryKey: key, queryFn: () => get(false), staleTime: 60_000 })
  const [busy, setBusy] = useState(false)
  const refresh = async () => {
    setBusy(true)
    try { qc.setQueryData(key, await get(true)) } catch { /* the client shows its own error toast */ } finally { setBusy(false) }
  }
  const b = q.data

  return (
    <div className="flex flex-wrap items-center justify-between gap-2 rounded-token border border-line p-3" data-testid="sms-balance" aria-live="polite">
      <div className="flex flex-col">
        <span className="text-sm text-content-muted">{label}</span>
        {q.isPending ? <span className="text-sm" data-testid="sms-balance-loading">{t('sms.settings.balance_loading')}</span>
          : q.isError ? <span className="text-sm text-danger" data-testid="sms-balance-error">{t('sms.settings.balance_failed')}</span>
          : b?.amount != null ? <>
              <strong className="text-lg" data-testid="sms-balance-amount">{fmtMoney(b.amount, locale)}</strong>
              <span className="text-xs text-content-muted">{t('sms.settings.balance_checked', { time: fmtTime(b.checked_at, locale) })}</span>
            </>
          : b?.error_code ? <span className="text-sm text-danger" data-testid="sms-balance-error">{t('sms.settings.balance_error')} (<Ltr>{b.error_code}</Ltr>)</span>
          : <span className="text-sm text-content-muted">—</span>}
      </div>
      <Button variant="secondary" onClick={refresh} loading={busy} disabled={q.isPending} data-action="balance-refresh">
        {t('sms.settings.balance_refresh')}
      </Button>
    </div>
  )
}
