import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney, fmtNumber } from '../../i18n/format'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import { Input, Select } from '../../components/FormField'
import { EmptyState } from '../../components/StateViews'
import List from '../../ui/variants/List'

const KEY = ['super', 'gift-coupons']
const FOR = ['all', 'institution', 'teacher', 'student']
const TOTALS = ['given', 'spent', 'held', 'bills_real', 'bills_gift']
const blank = { code: '', amount: '', max_redemptions: '', last_day: '', audience: 'all', note: '' }

/** amount x people in paisa (whole numbers), or null while either is not filled in properly */
export const mostPaisa = (amount, people) => {
  const m = /^(\d{1,5})(?:\.(\d{1,2}))?$/.exec(String(amount).trim())
  if (!m || !/^\d{1,6}$/.test(String(people).trim())) return null
  return (Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0'))) * Number(people) || null
}

// D390 (3) GIFT.2: gift coupons of the Super Admin - the most a coupon can cost is shown before it is made; stopping one ends new use only
export default function GiftCoupons() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const list = useQuery({ queryKey: KEY, queryFn: () => api.get('/super/wallet/gift-coupons').then(r => r.data.data) })
  const again = () => qc.invalidateQueries({ queryKey: KEY })
  const stop = (c) => useUiStore.getState().openConfirm({
    title: t('wallet.gift.stop_title', { code: c.code }), description: t('wallet.gift.stop_hint'), type: 'danger', confirmLabel: t('wallet.gift.stop'),
    onConfirm: async () => {
      try { await api.post(`/super/wallet/gift-coupons/${c.id}/stop`); again() }
      catch (e) { useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error') }
    },
  })
  const cols = [
    { key: 'code', label: t('wallet.gift.code'), primary: true, render: c => <Ltr>{c.code}</Ltr> },
    { key: 'amount', label: t('wallet.amount'), render: c => <Ltr>{fmtMoney(c.amount, locale)}</Ltr> },
    { key: 'used', label: t('wallet.gift.used'), render: c => <Ltr>{fmtNumber(c.redeemed_count, locale)} / {fmtNumber(c.max_redemptions, locale)}</Ltr> },
    { key: 'given', label: t('wallet.gift.given_most'), render: c => <Ltr>{fmtMoney(c.given, locale)} / {fmtMoney(c.most, locale)}</Ltr> },
    { key: 'last_day', label: t('wallet.gift.last_day'), render: c => fmtDate(c.last_day, locale) },
    { key: 'audience', label: t('wallet.gift.audience'), render: c => t(`wallet.gift.for.${c.audience}`) },
    { key: 'note', label: t('subscription.note'), render: c => c.note || '—' },
    { key: 'state', label: t('wallet.gift.state'), render: c => t(`wallet.gift.states.${c.state}`) },
    { key: 'actions', label: t('common.actions'), action: true, render: c => (c.state === 'stopped' || c.state === 'expired' ? null : <Button variant="danger" onClick={() => stop(c)} data-gift={c.code}>{t('wallet.gift.stop')}</Button>) },
  ]
  return (
    <section className="flex flex-col gap-4" data-testid="gift-coupons">
      <h2 className="text-lg font-semibold">{t('wallet.gift.title')}</h2>
      <p className="text-sm text-content-muted">{t('wallet.gift.about')}</p>
      {list.data?.totals && (
        <Card className="grid gap-3 sm:grid-cols-5" data-testid="gift-totals">
          {TOTALS.map(k => <div key={k} className="flex flex-col"><span className="text-xs text-content-muted">{t(`wallet.gift.totals.${k}`)}</span><strong><Ltr>{fmtMoney(list.data.totals[k], locale)}</Ltr></strong></div>)}
        </Card>
      )}
      <NewGiftCoupon onDone={again} />
      <Card><List columns={cols} rows={list.data?.coupons ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch} empty={<EmptyState title={t('wallet.gift.none')} />} /></Card>
    </section>
  )
}

function NewGiftCoupon({ onDone }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [f, setF] = useState(blank)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [made, setMade] = useState(null)   // the code of the coupon just made, to copy and give out
  const [copied, setCopied] = useState(false)
  const copy = async () => { try { await navigator.clipboard.writeText(made); setCopied(true) } catch { setCopied(false) } }
  const set = (k) => (e) => setF(p => ({ ...p, [k]: e.target.value }))
  const most = mostPaisa(f.amount, f.max_redemptions)
  const make = async () => {
    setBusy(true); setErrors({})
    try {
      const res = await api.post('/super/wallet/gift-coupons', { ...f, code: f.code.trim() || null, max_redemptions: Number(f.max_redemptions), note: f.note || null })
      useUiStore.getState().addToast(t('common.saved'), 'success')
      setMade(res.data?.data?.code ?? null); setCopied(false)
      setF(blank); onDone()
    } catch (err) {
      const errs = err.response?.data?.errors
      if (errs) setErrors(Object.fromEntries(Object.entries(errs).map(([k, m]) => [k, m[0]])))
      else useUiStore.getState().addToast(err.response?.data?.message ?? t('common.error'), 'error')
    } finally { setBusy(false) }
  }
  const ask = (e) => {
    e.preventDefault()
    useUiStore.getState().openConfirm({ title: f.code.trim() ? t('wallet.gift.make_title', { code: f.code.trim().toUpperCase() }) : t('wallet.gift.make_title_auto'), type: 'info', confirmLabel: t('wallet.gift.make'), onConfirm: make,
      description: t('wallet.gift.make_hint', { people: fmtNumber(Number(f.max_redemptions), locale), amount: fmtMoney(f.amount, locale), most: fmtMoney((most / 100).toFixed(2), locale) }) })
  }
  return (
    <Card className="flex flex-col gap-3">
      <h3 className="font-semibold">{t('wallet.gift.new')}</h3>
      {made && (
        <div className="flex flex-wrap items-center gap-2" role="status" data-testid="gift-made">
          <span className="text-sm">{t('wallet.gift.made')}</span>
          <Ltr className="select-all rounded-token bg-surface-muted px-3 py-2 font-mono text-lg">{made}</Ltr>
          <Button variant="secondary" onClick={copy}><Copy aria-hidden="true" className="h-4 w-4" />{t(copied ? 'super.otp_copied' : 'super.otp_copy')}</Button>
        </div>
      )}
      <form onSubmit={ask} className="grid gap-3 sm:grid-cols-3" noValidate data-testid="gift-new">
        <Input label={t('wallet.gift.code')} hint={t('wallet.gift.code_hint')} ltr name="code" value={f.code} onChange={set('code')} maxLength={30} error={errors.code} />
        <Input label={t('wallet.gift.each')} ltr inputMode="decimal" name="amount" value={f.amount} onChange={set('amount')} error={errors.amount} />
        <Input label={t('wallet.gift.people')} ltr inputMode="numeric" name="max_redemptions" value={f.max_redemptions} onChange={set('max_redemptions')} error={errors.max_redemptions} />
        <Input label={t('wallet.gift.last_day')} type="date" ltr name="last_day" value={f.last_day} onChange={set('last_day')} error={errors.last_day} />
        <Select label={t('wallet.gift.audience')} name="audience" value={f.audience} onChange={set('audience')} options={FOR.map(k => ({ value: k, label: t(`wallet.gift.for.${k}`) }))} error={errors.audience} />
        <Input label={t('wallet.note')} name="note" value={f.note} onChange={set('note')} maxLength={255} error={errors.note} />
        <p className="text-sm sm:col-span-2" data-testid="gift-most">{most ? t('wallet.gift.most', { most: fmtMoney((most / 100).toFixed(2), locale) }) : t('wallet.gift.most_empty')}</p>
        <div className="flex items-end"><Button type="submit" loading={busy} disabled={!most || !f.last_day}>{t('wallet.gift.make')}</Button></div>
      </form>
    </Card>
  )
}
