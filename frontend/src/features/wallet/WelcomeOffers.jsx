import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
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

const KEY = ['super', 'welcome-offers']
const FOR = ['institution', 'student']   // teachers with TCH.1
const blank = { audience: 'student', amount: '', budget: '', first_day: '', last_day: '' }
const paisa = (v, digits) => {
  const m = new RegExp(`^(\\d{1,${digits}})(?:\\.(\\d{1,2}))?$`).exec(String(v).trim())
  return m ? Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0')) : 0
}

/** how many accounts a budget pays for; 0 while either is not filled in properly */
export const accountsFor = (amount, budget) => { const each = paisa(amount, 5); return each ? Math.floor(paisa(budget, 8) / each) : 0 }

// D390 (3) GIFT.3: opening balances - gift money for accounts made in the days of an offer, until its budget is used
export default function WelcomeOffers() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const list = useQuery({ queryKey: KEY, queryFn: () => api.get('/super/wallet/welcome-offers').then(r => r.data.data) })
  const again = () => qc.invalidateQueries({ queryKey: KEY })
  const turn = async (o, on) => {
    try { await api.patch(`/super/wallet/welcome-offers/${o.id}`, { on }); again() }
    catch (e) { useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error') }
  }
  const cols = [
    { key: 'audience', label: t('wallet.gift.audience'), primary: true, render: o => t(`wallet.gift.for.${o.audience}`) },
    { key: 'amount', label: t('wallet.gift.each'), render: o => <Ltr>{fmtMoney(o.amount, locale)}</Ltr> },
    { key: 'days', label: t('wallet.welcome.days'), render: o => `${fmtDate(o.first_day, locale)} – ${fmtDate(o.last_day, locale)}` },
    { key: 'budget', label: t('wallet.welcome.spent_budget'), render: o => <Ltr>{fmtMoney(o.spent, locale)} / {fmtMoney(o.budget, locale)}</Ltr> },
    { key: 'count', label: t('wallet.gift.used'), render: o => <Ltr>{fmtNumber(o.given_count, locale)} / {fmtNumber(o.most, locale)}</Ltr> },
    { key: 'state', label: t('wallet.gift.state'), render: o => t(`wallet.welcome.states.${o.state}`) },
    { key: 'actions', label: t('common.actions'), action: true, render: o => (o.state === 'finished' ? null
      : <Button write variant="secondary" onClick={() => turn(o, o.state === 'off')} data-offer={o.id}>{t(o.state === 'off' ? 'wallet.welcome.on' : 'wallet.welcome.off')}</Button>) },
  ]
  return (
    <section className="flex flex-col gap-4" data-testid="welcome-offers">
      <h2 className="text-lg font-semibold">{t('wallet.welcome.title')}</h2>
      <p className="text-sm text-content-muted">{t('wallet.welcome.about')} {t('wallet.welcome.teacher_later')}</p>
      <NewOffer onDone={again} />
      <Card><List columns={cols} rows={list.data ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch} empty={<EmptyState title={t('wallet.welcome.none')} />} /></Card>
    </section>
  )
}

function NewOffer({ onDone }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [f, setF] = useState(blank)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setF(p => ({ ...p, [k]: e.target.value }))
  const people = accountsFor(f.amount, f.budget)
  const make = async () => {
    setBusy(true); setErrors({})
    try {
      await api.post('/super/wallet/welcome-offers', { ...f, amount: f.amount.trim(), budget: f.budget.trim() })
      useUiStore.getState().addToast(t('common.saved'), 'success')
      setF(blank); onDone()
    } catch (err) {
      const errs = err.response?.data?.errors
      if (errs) setErrors(Object.fromEntries(Object.entries(errs).map(([k, m]) => [k, m[0]])))
      else useUiStore.getState().addToast(err.response?.data?.message ?? t('common.error'), 'error')
    } finally { setBusy(false) }
  }
  const say = { people: fmtNumber(people, locale), amount: fmtMoney(f.amount || 0, locale), budget: fmtMoney(f.budget || 0, locale) }
  const ask = (e) => {
    e.preventDefault()
    useUiStore.getState().openConfirm({ title: t('wallet.welcome.make_title', { who: t(`wallet.gift.for.${f.audience}`) }), description: t('wallet.welcome.make_hint', say), type: 'info', confirmLabel: t('wallet.welcome.make'), onConfirm: make })
  }
  return (
    <Card className="flex flex-col gap-3">
      <h3 className="font-semibold">{t('wallet.welcome.new')}</h3>
      <form onSubmit={ask} className="grid gap-3 sm:grid-cols-3" noValidate data-testid="offer-new">
        <Select label={t('wallet.gift.audience')} name="audience" value={f.audience} onChange={set('audience')} options={FOR.map(k => ({ value: k, label: t(`wallet.gift.for.${k}`) }))} error={errors.audience} />
        <Input label={t('wallet.gift.each')} ltr inputMode="decimal" name="amount" value={f.amount} onChange={set('amount')} error={errors.amount} />
        <Input label={t('wallet.welcome.budget')} ltr inputMode="decimal" name="budget" value={f.budget} onChange={set('budget')} error={errors.budget} />
        <Input label={t('wallet.welcome.first_day')} type="date" ltr name="first_day" value={f.first_day} onChange={set('first_day')} error={errors.first_day} />
        <Input label={t('wallet.gift.last_day')} type="date" ltr name="last_day" value={f.last_day} onChange={set('last_day')} error={errors.last_day} />
        <div className="flex items-end"><Button type="submit" loading={busy} disabled={!people || !f.first_day || !f.last_day}>{t('wallet.welcome.make')}</Button></div>
        <p className="text-sm sm:col-span-3" data-testid="offer-people">{people ? t('wallet.welcome.people', say) : t('wallet.welcome.people_empty')}</p>
      </form>
    </Card>
  )
}
