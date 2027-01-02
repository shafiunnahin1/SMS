import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useForm } from 'react-hook-form'
import { Link } from 'react-router-dom'
import { ShoppingCart } from 'lucide-react'
import api from '../../api/axios'
import Card from '../../components/Card'
import Button from '../../components/Button'
import StatusBadge from '../../components/StatusBadge'
import Ltr from '../../components/bidi/Ltr'
import { Input } from '../../components/FormField'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney } from '../../i18n/format'

// D281 CDM.4 (docs/modules/custom-domain.md Part H): buying a non-.bd domain here through Cloudflare Registrar, paid from the
// wallet. The server gives the price (`amount`) and every refusal reason; the screen sends back the amount it showed, so a
// changed price is refused (409) and shown again, never charged silently.
const REASONS = ['extension_not_supported', 'extension_not_supported_via_api', 'extension_disallows_registration', 'domain_premium', 'domain_unavailable', 'price_unavailable']

export function BuyDomain({ onBought }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm()
  const [quote, setQuote] = useState(null)
  const [notice, setNotice] = useState(null)   // 'price_changed' | 'wallet_low'
  const [buying, setBuying] = useState(false)

  const check = async (domain) => {
    setNotice(null)
    try {
      const r = await api.post('/admin/domain-purchases/check', { domain })
      setQuote(r.data.data)
      return r.data.data
    } catch (e) {
      setQuote(null)
      const m = e.response?.data?.errors?.domain
      if (m) setError('buy_domain', { message: m[0] })
      return null
    }
  }

  const buy = async () => {
    setBuying(true)
    try {
      await api.post('/admin/domain-purchases', { domain: quote.domain, amount: quote.amount })
      useUiStore.getState().addToast(t('domain.buy_done', { domain: quote.domain }))
      setQuote(null)
      onBought()
    } catch (e) {
      const code = e.response?.data?.error
      if (code === 'domain_price_changed') { await check(quote.domain); setNotice('price_changed') }
      else if (code === 'wallet_balance_too_low') setNotice('wallet_low')
      else if (code === 'domain_not_available') setQuote({ ...quote, available: false, reason: e.response.data.reason, amount: null })
      else if (e.response?.data?.errors?.domain) setError('buy_domain', { message: e.response.data.errors.domain[0] })
      onBought()   // a refunded attempt shows in the list
    } finally { setBuying(false) }
  }

  const confirm = () => useUiStore.getState().openConfirm({
    title: t('domain.buy_confirm_title', { domain: quote.domain }),
    description: t('domain.buy_confirm_hint', { amount: fmtMoney(quote.amount, locale) }),
    confirmLabel: t('domain.buy_now'),
    onConfirm: buy,
  })

  const reason = quote && !quote.available ? (REASONS.includes(quote.reason) ? t(`domain.reason.${quote.reason}`) : t('domain.reason.other')) : null
  return (
    <Card data-write="1" className="flex flex-col gap-3" data-testid="buy-domain">
      <h2 className="font-semibold">{t('domain.buy_title')}</h2>
      <p className="text-sm text-content-muted">{t('domain.buy_hint')}</p>
      <form onSubmit={handleSubmit((f) => check(f.buy_domain.trim()))} className="flex flex-col gap-3 sm:flex-row sm:items-end" noValidate>
        <Input label={t('domain.buy_label')} ltr placeholder="yourschool.com" className="flex-1" error={errors.buy_domain?.message}
          {...register('buy_domain', { required: t('domain.required') })} />
        <Button type="submit" variant="secondary" loading={isSubmitting}>{t('domain.buy_check')}</Button>
      </form>
      {quote?.available && (
        <div className="flex flex-col gap-2 rounded-token bg-surface-muted p-density sm:flex-row sm:items-center" data-testid="buy-quote">
          <p className="min-w-0 flex-1 text-sm">
            <span className="font-semibold break-all"><Ltr>{quote.domain}</Ltr></span>{' '}
            {t('domain.buy_available', { amount: fmtMoney(quote.amount, locale), years: quote.years })}
          </p>
          <Button loading={buying} onClick={confirm}><ShoppingCart aria-hidden="true" className="h-4 w-4" /><span>{t('domain.buy_now')}</span></Button>
        </div>
      )}
      {reason && <p className="text-sm text-content-muted" role="status" data-testid="buy-refused"><Ltr>{quote.domain}</Ltr>: {reason}</p>}
      {notice === 'price_changed' && <p className="text-sm" role="status">{t('domain.price_changed')}</p>}
      {notice === 'wallet_low' && (
        <p className="text-sm" role="status" data-testid="wallet-low">
          {t('domain.wallet_low')} <Link to="/admin/wallet" className="font-medium text-primary-fg underline">{t('domain.wallet_link')}</Link>
        </p>
      )}
      <p className="text-xs text-content-muted">{t('domain.renew_rule')}</p>
    </Card>
  )
}

/** The bought domains: status, expiry and what happens with the renewal */
export function Purchases({ items }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  if (!items.length) return null
  const renewal = (p) => {
    if (p.status !== 'registered') return null
    if (p.removed) return t('domain.renew_removed')
    if (p.renewal_paid_at) return t('domain.renew_paid', { amount: fmtMoney(p.renewal_amount, locale) })
    if (p.renewal_skipped_at) return t('domain.renew_skipped')
    return t('domain.renew_due')
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="purchases">
      <h2 className="font-semibold">{t('domain.bought_title')}</h2>
      <ul className="flex flex-col divide-y divide-line">
        {items.map(p => (
          <li key={p.id} className="flex flex-col gap-1 py-2" data-testid={`purchase-${p.id}`}>
            <div className="flex flex-wrap items-center gap-2">
              <span className="font-medium break-all"><Ltr>{p.domain}</Ltr></span>
              <StatusBadge status={p.status === 'registered' ? 'bought' : p.status} />
              <span className="text-sm text-content-muted"><Ltr>{fmtMoney(p.amount, locale)}</Ltr></span>
            </div>
            {p.status === 'registered' && p.expires_at && <p className="text-sm text-content-muted">{t('domain.expires', { date: fmtDate(p.expires_at, locale) })}</p>}
            {renewal(p) && <p className="text-sm text-content-muted">{renewal(p)}</p>}
            {p.status === 'pending' && <p className="text-sm text-content-muted">{t('domain.buy_pending')}</p>}
            {p.status === 'refunded' && <p className="text-sm text-content-muted">{t('domain.buy_refunded')}</p>}
          </li>
        ))}
      </ul>
    </Card>
  )
}
