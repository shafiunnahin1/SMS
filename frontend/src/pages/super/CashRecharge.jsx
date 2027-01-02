import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney } from '../../i18n/format'
import Modal from '../../ui/variants/Modal'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input } from '../../components/FormField'
import { uuid } from '../../features/push/browserPush'

// D390 (1) GIFT.1: a wallet credited at once for cash handed over - find the person or the institution, look who it is, then the amount.
// One key for each recharge: pressing twice, or again after a lost connection, is still one credit.
export function CashDialog({ onClose }) {
  const { t } = useTranslation()
  const [q, setQ] = useState('')
  const [asked, setAsked] = useState('')
  const [who, setWho] = useState(null)
  const found = useQuery({ queryKey: ['super', 'wallet', 'cash-find', asked], enabled: asked.length > 1, queryFn: () => api.get('/super/wallet/cash/find', { params: { q: asked } }).then(r => r.data.data) })
  const search = (e) => { e.preventDefault(); if (q.trim() === asked) found.refetch(); else setAsked(q.trim()) }
  return (
    <Modal open onClose={onClose} title={t('wallet.cash.button')}>
      {who ? <Give who={who} onBack={() => setWho(null)} onDone={onClose} /> : (
        <div className="flex flex-col gap-3" data-testid="cash-find">
          <form onSubmit={search} className="flex flex-wrap items-end gap-2">
            <Input name="cash-q" label={t('wallet.cash.search')} hint={t('wallet.cash.search_hint')} value={q} onChange={(e) => setQ(e.target.value)} maxLength={100} className="min-w-0 flex-1" autoFocus />
            <Button type="submit" disabled={q.trim().length < 2} loading={found.isFetching} data-action="cash-search">{t('wallet.cash.find')}</Button>
          </form>
          {asked.length > 1 && (found.isPending ? <Loader /> : found.isError ? <ErrorState onRetry={found.refetch} /> : !found.data.rows.length ? <EmptyState title={t('wallet.cash.none')} /> : (
            <>
              <ul className="flex flex-col divide-y divide-line" data-testid="cash-matches">
                {found.data.rows.map(r => (
                  <li key={`${r.wallet}-${r.id}-${r.student_id ?? ''}`} className="flex flex-wrap items-center justify-between gap-2 py-2">
                    <Who r={r} />
                    {r.open ? <Button variant="secondary" onClick={() => setWho(r)} data-action="cash-pick">{t('wallet.cash.pick')}</Button> : <span className="text-xs text-content-muted">{t('wallet.cash.no_account')}</span>}
                  </li>
                ))}
              </ul>
              {found.data.more && <p className="text-xs text-content-muted">{t('wallet.cash.more')}</p>}
            </>
          ))}
        </div>
      )}
    </Modal>
  )
}

/** who the money goes to: name, ID, institution, class and what the wallet holds */
function Who({ r }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const inst = r.wallet === 'institution'
  return (
    <div className="min-w-0 flex-1 text-sm">
      <p className="font-medium">{r.name} <span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs">{t(inst ? 'wallet.cash.is_institution' : r.teacher ? 'wallet.cash.is_teacher' : r.learner ? 'wallet.cash.is_learner' : 'wallet.cash.is_student')}</span></p>
      <p className="text-content-muted">
        {inst ? <Ltr>{r.host}</Ltr> : r.learner ? <Ltr>{r.phone}</Ltr> : <>{t('wallet.cash.id')}: <Ltr>{r.student_id}</Ltr> · {r.institution}</>}
        {r.class ? ` · ${r.class}` : ''}
      </p>
      <p className="text-xs text-content-muted">{t('wallet.balance')}: <Ltr>{fmtMoney(r.balance, locale)}</Ltr></p>
    </div>
  )
}

function Give({ who, onBack, onDone }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [key] = useState(uuid)
  const [amount, setAmount] = useState('')
  const [note, setNote] = useState('')
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const save = async (e) => {
    e.preventDefault()
    if (busy) return
    setBusy(true); setError(null)
    try {
      const { data } = await api.post('/super/wallet/cash', { key, wallet: who.wallet, id: who.id, amount: amount.trim(), note: note.trim() || null })
      useUiStore.getState().addToast(t('wallet.cash.done', { name: who.name, balance: fmtMoney(data.data.balance, locale) }))
      onDone()
    } catch (err) {
      setError(err.response?.data?.errors?.amount?.[0] ?? err.response?.data?.message ?? t('wallet.cash.try_again'))
      setBusy(false)
    } finally { qc.invalidateQueries({ queryKey: ['super', 'wallet', 'cash'] }) }
  }
  return (
    <form onSubmit={save} className="flex flex-col gap-3" data-testid="cash-give">
      <div className="rounded-token bg-primary-soft p-3"><Who r={who} /></div>
      <p className="text-sm">{t('wallet.cash.check')}</p>
      <Input name="cash-amount" label={t('wallet.amount')} inputMode="decimal" ltr value={amount} onChange={(e) => setAmount(e.target.value)} error={error} required autoFocus maxLength={9} />
      <Input name="cash-note" label={t('wallet.note')} value={note} onChange={(e) => setNote(e.target.value)} maxLength={255} />
      {who.wallet === 'institution' && <p className="text-xs text-content-muted">{t('wallet.cash.expense_hint')}</p>}
      <div className="flex flex-wrap justify-end gap-2">
        <Button type="button" variant="secondary" onClick={onBack} disabled={busy}>{t('wallet.cash.back')}</Button>
        <Button type="submit" loading={busy} disabled={!amount.trim()} data-action="cash-save">{t('wallet.cash.save')}</Button>
      </div>
    </form>
  )
}

/** the last cash recharges; a wrong one is taken back once, at most what the wallet still holds */
export function CashList() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [undo, setUndo] = useState(null)
  const q = useQuery({ queryKey: ['super', 'wallet', 'cash'], queryFn: () => api.get('/super/wallet/cash').then(r => r.data.data) })
  return (
    <Card className="flex flex-col gap-3" data-testid="cash-card">
      <h2 className="font-semibold">{t('wallet.cash.list')}</h2>
      {q.isPending ? <Loader /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !q.data.length ? <EmptyState title={t('wallet.cash.empty')} /> : (
        <ul className="flex flex-col divide-y divide-line text-sm" data-testid="cash-list">
          {q.data.map(r => (
            <li key={`${r.wallet}-${r.id}`} className="flex flex-wrap items-center justify-between gap-2 py-2">
              <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2"><span className="font-medium"><Ltr>{fmtMoney(r.amount, locale)}</Ltr></span><span>{r.name}</span>
                  {r.student_id && <span className="text-content-muted">{t('wallet.cash.id')}: <Ltr>{r.student_id}</Ltr></span>}
                  {r.reversed !== null && <span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs font-medium">{t('wallet.cash.taken', { amount: fmtMoney(r.reversed, locale) })}</span>}</p>
                <p className="text-content-muted">{[r.created_at && fmtDate(r.created_at, locale), r.learner ? t(r.teacher ? 'wallet.cash.is_teacher' : 'wallet.cash.is_learner') : r.institution, r.by && t('wallet.cash.by', { name: r.by }), r.note].filter(Boolean).join(' · ')}</p>
              </div>
              {r.reversed === null && <Button variant="ghost" write onClick={() => setUndo(r)} data-action="cash-undo">{t('wallet.cash.undo')}</Button>}
            </li>
          ))}
        </ul>
      )}
      {undo && <TakeBack r={undo} onClose={() => setUndo(null)} />}
    </Card>
  )
}

function TakeBack({ r, onClose }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [amount, setAmount] = useState(Number(r.balance) < Number(r.amount) ? r.balance : r.amount)
  const [reason, setReason] = useState('')
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const save = async (e) => {
    e.preventDefault()
    if (busy) return
    setBusy(true); setError(null)
    try {
      await api.post(`/super/wallet/cash/${r.wallet}/${r.id}/reverse`, { amount: String(amount).trim(), reason: reason.trim() })
      useUiStore.getState().addToast(t('wallet.cash.undone'))
      onClose()
    } catch (err) {
      setError(err.response?.data?.errors?.amount?.[0] ?? err.response?.data?.message ?? t('wallet.cash.try_again'))
      setBusy(false)
    } finally { qc.invalidateQueries({ queryKey: ['super', 'wallet', 'cash'] }) }
  }
  return (
    <Modal open onClose={onClose} title={t('wallet.cash.undo_title')}>
      <form onSubmit={save} className="flex flex-col gap-3" data-testid="cash-back">
        <p className="text-sm">{t('wallet.cash.undo_body', { name: r.name, amount: fmtMoney(r.amount, locale), balance: fmtMoney(r.balance, locale) })}</p>
        <Input name="back-amount" label={t('wallet.amount')} hint={t('wallet.cash.undo_hint')} inputMode="decimal" ltr value={amount} onChange={(e) => setAmount(e.target.value)} error={error} required maxLength={9} />
        <Input name="back-reason" label={t('wallet.reason')} value={reason} onChange={(e) => setReason(e.target.value)} required maxLength={255} />
        <div className="flex flex-wrap justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose} disabled={busy}>{t('common.cancel')}</Button>
          <Button type="submit" variant="danger" loading={busy} disabled={!reason.trim() || !String(amount).trim()} data-action="cash-back-save">{t('wallet.cash.undo')}</Button>
        </div>
      </form>
    </Modal>
  )
}
