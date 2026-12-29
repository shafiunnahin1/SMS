import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney } from '../../i18n/format'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import { Input } from '../../components/FormField'

// D390 (2)-(3) GIFT.2: the gift balance of a wallet, apart from the real one, with its own moves and the box for a gift coupon
export function GiftCard({ balance = '0.00', rows = [], url, onDone }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  return (
    <Card className="flex flex-col gap-3" data-testid="gift-money">
      <div>
        <p className="text-sm text-content-muted">{t('wallet.gift.balance')}</p>
        <p className="text-2xl font-semibold" data-testid="gift-balance"><Ltr>{fmtMoney(balance, locale)}</Ltr></p>
        <p className="text-sm text-content-muted mt-1">{t('wallet.gift.hint')}</p>
      </div>
      <GiftCode url={url} onDone={onDone} />
      {rows.length > 0 && (
        <ul className="flex flex-col divide-y divide-line text-sm" data-testid="gift-ledger">
          {rows.map(r => (
            <li key={r.id} className="py-1 flex items-center justify-between gap-2">
              <span>{t(`wallet.gift.types.${r.type}`)} <span className="text-xs text-content-muted">{r.created_at && fmtDate(r.created_at, locale)}</span></span>
              <Ltr>{Number(r.amount) > 0 ? '+' : ''}{fmtMoney(r.amount, locale)}</Ltr>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}

export function GiftCode({ url, onDone }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [code, setCode] = useState('')
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const send = async (e) => {
    e.preventDefault()
    setBusy(true); setError(null)
    try {
      const { data } = await api.post(url, { code: code.trim() })
      useUiStore.getState().addToast(t('wallet.gift.added', { amount: fmtMoney(data.data.amount, locale) }))
      setCode(''); onDone?.()
    } catch (err) { setError(err.response?.data?.errors?.code?.[0] ?? err.response?.data?.message ?? t('common.error')) } finally { setBusy(false) }
  }
  return (
    <form data-write="1" className="flex flex-wrap items-end gap-2" onSubmit={send} data-testid="gift-code">
      <Input name="code" label={t('wallet.gift.code')} ltr maxLength={40} autoComplete="off" value={code} onChange={(e) => setCode(e.target.value)} error={error} />
      <Button type="submit" disabled={busy || !code.trim()} data-action="use-gift">{t('wallet.gift.use')}</Button>
    </form>
  )
}
