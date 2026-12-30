import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import FileUpload from '../../components/FileUpload'
import { useUploadProgress } from '../../features/upload/useUploadProgress'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import Modal from '../../ui/variants/Modal'
import PrintTable from '../../features/print/PrintTable'
import BanglaQrImage from './BanglaQrImage'
import { GiftCard } from '../../features/wallet/GiftMoney'

const blank = { amount: '', method: 'bkash', trx_reference: '', payer_account: '', note: '' }
const QR = 'bangla_qr'

// D218 WAL.1 + D263 WQR.2 /admin/wallet: the central wallet - its balance, the bKash top-up (moved here from the SMS page; bKash
// brings the browser back here with ?recharge=success|failed|cancelled), where to send money with the Super Admin's Bangla QR, a
// manual top-up (Bangla QR: account number + amount + transaction ID, or the receipt alone), the requests and the ledger.
export default function WalletRecharge() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['wallet', 'recharge'], queryFn: () => api.get('/wallet/recharge-requests').then(r => r.data.data) })
  const gift = useQuery({ queryKey: ['wallet', 'gift'], queryFn: () => api.get('/wallet/gift').then(r => r.data.data) })
  const [f, setF] = useState(blank)
  const [file, setFile] = useState(null)
  const [busy, setBusy] = useState(false)
  const [errors, setErrors] = useState({})
  const { sent, done, track } = useUploadProgress()
  const [recharging, setRecharging] = useState(false)
  const [params, setParams] = useSearchParams()
  const back = params.get('recharge')
  const announced = useRef(null)                                  // StrictMode runs effects twice; announce once
  useEffect(() => {
    if (!back || announced.current === back) return
    announced.current = back
    useUiStore.getState().addToast(t(`sms.recharge.${back}`, { defaultValue: t('sms.recharge.failed') }), back === 'success' ? 'success' : 'error')
    setParams({}, { replace: true })
  }, [back, setParams, t])
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const d = q.data
  const qr = f.method === QR
  // D264: each method's number and QR; an older answer without `channels` still shows the D263 Bangla QR
  const channels = d.channels ?? (d.bangla_qr ? [{ method: QR, account: null, label: null, has_qr: true }] : [])
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const send = async (e) => {
    e.preventDefault()
    setBusy(true); setErrors({})
    const fd = new FormData()
    Object.entries(f).forEach(([k, v]) => { if (v !== '' && (k !== 'payer_account' || qr)) fd.append(k, v) })
    if (file) fd.append('receipt', file)
    try {
      await track(file, config => api.post('/wallet/recharge-requests', fd, ...(config ? [config] : [])))
      useUiStore.getState().addToast(t('wallet.requested'))
      setF(blank); setFile(null); e.target.reset()
    } catch (err) {
      setErrors(Object.fromEntries(Object.entries(err.response?.data?.errors ?? {}).map(([k, m]) => [k, m[0]])))
    } finally { setBusy(false); qc.invalidateQueries({ queryKey: ['wallet'] }) }
  }
  return (
    <div className="flex flex-col gap-4" data-testid="wallet-recharge">
      {/* D265: the bKash button follows the platform's on/off switch (an older answer without the flag keeps it) */}
      <PageHeader title={t('wallet.title')} actions={d.bkash_enabled === false ? null : <Button onClick={() => setRecharging(true)} data-action="recharge">{t('wallet.bkash_title')}</Button>} />
      <BkashRecharge open={recharging} onClose={() => setRecharging(false)} />
      <Card><p className="text-sm text-content-muted">{t('wallet.balance')}</p><p className="text-2xl font-semibold" data-testid="wallet-balance"><Ltr>{fmtMoney(d.balance, locale)}</Ltr></p>
        <p className="text-sm text-content-muted mt-1">{t('wallet.pays_for_all')}</p></Card>
      <div data-noprint><GiftCard balance={gift.data?.gift_balance} rows={gift.data?.transactions} url="/wallet/gift-coupon" onDone={() => qc.invalidateQueries({ queryKey: ['wallet'] })} /></div>
      <div className="grid gap-4 lg:grid-cols-2" data-noprint>
        <Card className="flex flex-col gap-3">
          <h2 className="font-semibold">{t('wallet.where_to_send')}</h2>
          {d.instructions ? <p className="text-sm whitespace-pre-line" dir="auto" data-testid="instructions">{d.instructions}</p> : <p className="text-sm text-content-muted">{t('wallet.no_instructions')}</p>}
          {channels.length > 0 && (
            <>
              <ul className="grid gap-3 sm:grid-cols-2" data-testid="channels">
                {channels.map(c => <Channel key={c.method} c={c} active={c.method === f.method} />)}
              </ul>
              <span className="text-xs text-content-muted">{t('wallet.channels_hint')}</span>
            </>
          )}
          <form data-write="1" className="flex flex-col gap-3" onSubmit={send} data-testid="recharge-form">
            <h3 className="font-semibold">{t('wallet.manual_title')}</h3>
            <Select name="method" label={t('wallet.method')} value={f.method} onChange={set('method')} error={errors.method} options={d.methods.map(m => ({ value: m, label: t(`wallet.methods.${m}`) }))} />
            {qr && <p className="text-sm rounded-token bg-primary-soft p-2" data-testid="qr-either">{t('wallet.qr_either')}</p>}
            {qr && <Input name="payer_account" label={t('wallet.payer_account')} inputMode="tel" ltr value={f.payer_account} onChange={set('payer_account')} error={errors.payer_account} maxLength={30} />}
            <Input name="amount" label={t('wallet.amount')} hint={t('wallet.min', { min: d.min })} inputMode="decimal" ltr value={f.amount} onChange={set('amount')} error={errors.amount} required={!qr} />
            <Input name="trx_reference" label={t('wallet.trx_reference')} hint={t('wallet.trx_hint')} ltr value={f.trx_reference} onChange={set('trx_reference')} error={errors.trx_reference} required={!qr} maxLength={100} />
            <div className="flex flex-col gap-1 text-sm">
              <FileUpload label={t(qr ? 'wallet.receipt_or' : 'wallet.receipt')} name="receipt" accept="image/jpeg,image/png,application/pdf" maxSize={5} required={!qr} value={file} onChange={setFile} sent={sent} done={done} error={errors.receipt} />
              <span className="text-xs text-content-muted">{t('wallet.receipt_hint')}</span>
            </div>
            <Input name="note" label={t('wallet.note')} value={f.note} onChange={set('note')} maxLength={255} />
            <div><Button type="submit" disabled={busy} data-action="send">{t('wallet.send')}</Button></div>
          </form>
        </Card>
        <Card>
          <h2 className="font-semibold mb-2">{t('wallet.requests')}</h2>
          {!d.requests.length ? <EmptyState title={t('wallet.no_requests')} /> : (
            <ul className="flex flex-col divide-y divide-line text-sm" data-testid="requests">
              {d.requests.map(r => (
                <li key={r.id} className="py-2 flex flex-col gap-1" data-status={r.status}>
                  <span className="flex flex-wrap items-center gap-2"><span className="font-medium">{r.amount === null ? t('wallet.amount_pending') : <Ltr>{fmtMoney(r.amount, locale)}</Ltr>}</span>
                    <span className="rounded-full px-2 py-0.5 text-xs bg-surface-muted font-medium">{t(`wallet.statuses.${r.status}`)}</span></span>
                  <span className="text-content-muted">{r.created_at && fmtDate(r.created_at, locale)} · {t(`wallet.methods.${r.method}`)}{r.trx_reference ? <> · <Ltr>{r.trx_reference}</Ltr></> : null}{r.payer_account ? <> · <Ltr>{r.payer_account}</Ltr></> : null}</span>
                  {r.status === 'rejected' && r.decision_note && <span>{t('wallet.reason')}: {r.decision_note}</span>}
                </li>
              ))}
            </ul>
          )}
        </Card>
      </div>
      <PrintTable caption={t('wallet.requests')} head={[t('wallet.date'), t('wallet.method'), t('wallet.trx_reference'), t('wallet.amount'), t('academic.status')]}
        rows={d.requests.map(r => [r.created_at && fmtDate(r.created_at, locale), t(`wallet.methods.${r.method}`), r.trx_reference, r.amount === null ? t('wallet.amount_pending') : fmtMoney(r.amount, locale), t(`wallet.statuses.${r.status}`)])} />
      <Ledger />
    </div>
  )
}

// D264 WQR.3: one payment method - its name, the Super Admin's label, the number (copy button) and the QR; the method chosen in the form is outlined
function Channel({ c, active }) {
  const { t } = useTranslation()
  const copy = async () => {
    try { await navigator.clipboard.writeText(c.account); useUiStore.getState().addToast(t('wallet.copied')) } catch { /* the number stays on screen to copy by hand */ }
  }
  return (
    <li className={`flex flex-col gap-1 rounded-token border p-3 ${active ? 'border-primary ring-2 ring-primary' : 'border-line'}`} data-testid={`channel-${c.method}`} data-active={active ? 'true' : undefined}>
      <span className="font-semibold">{t(`wallet.methods.${c.method}`)}</span>
      {c.label && <span className="text-xs text-content-muted">{c.label}</span>}
      {c.account && (
        <span className="flex flex-wrap items-center gap-2"><span className="font-medium" dir="auto"><Ltr>{c.account}</Ltr></span>
          <Button variant="ghost" onClick={copy} data-action="copy">{t('wallet.copy')}</Button></span>
      )}
      {c.has_qr && <BanglaQrImage url={c.method === QR ? '/wallet/bangla-qr' : `/wallet/channels/${c.method}/qr`} />}
    </li>
  )
}

// D263 (2): every recharge and every charge of the central wallet, newest first, 50 at a time
function Ledger() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const q = useInfiniteQuery({ queryKey: ['wallet', 'ledger'], initialPageParam: null,
    queryFn: ({ pageParam }) => api.get('/subscription/sms-credits', { params: pageParam ? { cursor: pageParam } : {} }).then(r => r.data),
    getNextPageParam: (last) => last?.meta?.next_cursor ?? undefined })
  const rows = q.data?.pages.flatMap(p => p?.data?.transactions ?? []) ?? []
  return (
    <>
    <PrintTable caption={t('wallet.ledger')} head={[t('wallet.date'), t('wallet.what'), t('wallet.amount'), t('wallet.balance')]}
      rows={rows.map(r => [r.created_at && fmtDate(r.created_at, locale), t(`wallet.ledger_types.${r.type}`, { defaultValue: r.type }), `${Number(r.amount) > 0 ? '+' : ''}${fmtMoney(r.amount, locale)}`, fmtMoney(r.balance_after, locale)])} />
    <Card className="flex flex-col gap-2" data-noprint>
      <h2 className="font-semibold">{t('wallet.ledger')}</h2>
      {q.isPending ? <Loader type="skeleton" rows={4} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !rows.length ? <EmptyState title={t('wallet.no_ledger')} /> : (
        <ul className="flex flex-col divide-y divide-line text-sm" data-testid="wallet-ledger">
          {rows.map(r => (
            <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
              <span>{t(`wallet.ledger_types.${r.type}`, { defaultValue: r.type })} <span className="text-xs text-content-muted">{r.created_at && fmtDate(r.created_at, locale)}</span></span>
              <span><Ltr>{Number(r.amount) > 0 ? '+' : ''}{fmtMoney(r.amount, locale)}</Ltr> <span className="text-xs text-content-muted">→ <Ltr>{fmtMoney(r.balance_after, locale)}</Ltr></span></span>
            </li>
          ))}
        </ul>
      )}
      {q.hasNextPage && <div><Button variant="secondary" onClick={() => q.fetchNextPage()} loading={q.isFetchingNextPage}>{t('common.more')}</Button></div>}
    </Card>
    </>
  )
}

// D58 bKash top-up (moved from the SMS page by D263): bKash's own page brings the browser back to /admin/wallet
function BkashRecharge({ open, onClose }) {
  const { t } = useTranslation()
  const [amount, setAmount] = useState('')
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const go = async () => {
    setBusy(true); setError(null)
    try {
      const { data } = await api.post('/subscription/sms-credits', { amount })
      window.location.assign(data.data.bkash_url)
    } catch (e) {
      const r = e.response?.data
      setError(r?.errors?.amount?.[0] ?? r?.message ?? t('sms.recharge.failed'))
      setBusy(false)
    }
  }
  return (
    <Modal open={open} onClose={onClose} title={t('wallet.bkash_title')}>
      <div className="flex flex-col gap-3" data-testid="recharge">
        <p className="text-sm text-content-muted">{t('sms.recharge.hint')}</p>
        <Input label={t('sms.recharge.amount')} ltr inputMode="decimal" value={amount} onChange={e => setAmount(e.target.value)} error={error} name="amount" />
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button>
          <Button write onClick={go} loading={busy} disabled={!amount} data-action="pay">{t('sms.recharge.pay')}</Button>
        </div>
      </div>
    </Modal>
  )
}
