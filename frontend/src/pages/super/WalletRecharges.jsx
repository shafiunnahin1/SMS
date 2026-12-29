import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { usePrint } from '../../hooks/usePrint'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select, Textarea } from '../../components/FormField'
import BanglaQrImage from '../wallet/BanglaQrImage'
import { CashDialog, CashList } from './CashRecharge'

// D218 WAL.1 /super-admin/wallet-recharges: where institutions send money (the instructions they see), and the queue of manual
// top-ups of every institution - open the receipt, approve (credits the wallet once) or reject with a reason. D263 WQR.2: the
// Bangla QR image every wallet page shows; a request filed with the receipt alone is approved with the amount read off the receipt.
export default function WalletRecharges() {
  const { t } = useTranslation()
  const [cash, setCash] = useState(false)   // D390 GIFT.1: cash handed over, credited at once
  return (
    <div className="flex flex-col gap-4" data-testid="super-wallet">
      <PageHeader title={t('wallet.super_title')} actions={<Button write onClick={() => setCash(true)} data-action="cash">{t('wallet.cash.button')}</Button>} />
      {cash && <CashDialog onClose={() => setCash(false)} />}
      <Instructions />
      <BanglaQr />
      <Channels />
      <Queue />
      <CashList />
    </div>
  )
}

function Instructions() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['super', 'wallet', 'instructions'], queryFn: () => api.get('/super/wallet/instructions').then(r => r.data.data) })
  const [text, setText] = useState(null)
  const [busy, setBusy] = useState(false)
  if (q.isPending) return <Loader />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const cur = text ?? q.data.instructions
  const save = async () => {
    setBusy(true)
    try { await api.put('/super/wallet/instructions', { instructions: cur }); useUiStore.getState().addToast(t('wallet.saved')) } catch { /* the interceptor shows the error */ } finally { setBusy(false) }
  }
  return (
    <Card className="flex flex-col gap-2" data-testid="instructions-form">
      <Textarea name="instructions" label={t('wallet.instructions_label')} hint={t('wallet.instructions_hint')} rows={4} value={cur} onChange={(e) => setText(e.target.value)} maxLength={3000} />
      <div><Button onClick={save} disabled={busy} data-action="save-instructions">{t('wallet.save')}</Button></div>
    </Card>
  )
}

function BanglaQr() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['super', 'wallet', 'instructions'], queryFn: () => api.get('/super/wallet/instructions').then(r => r.data.data) })
  const [busy, setBusy] = useState(false)
  const [version, setVersion] = useState(0)
  if (q.isPending) return <Loader />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const done = (msg) => { useUiStore.getState().addToast(msg); setVersion(v => v + 1); qc.invalidateQueries({ queryKey: ['super', 'wallet', 'instructions'] }) }
  const upload = async (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    const fd = new FormData()
    fd.append('qr', file)
    setBusy(true)
    try { await api.post('/super/wallet/bangla-qr', fd); done(t('wallet.qr_saved')) } catch { /* the interceptor shows the error */ } finally { setBusy(false) }
  }
  const remove = async () => {
    setBusy(true)
    try { await api.delete('/super/wallet/bangla-qr'); done(t('wallet.qr_removed')) } catch { /* the interceptor shows the error */ } finally { setBusy(false) }
  }
  return (
    <Card className="flex flex-col gap-2" data-testid="qr-card">
      <h2 className="font-semibold">{t('wallet.qr_card_title')}</h2>
      {q.data.bangla_qr ? <BanglaQrImage key={version} url="/super/wallet/bangla-qr" version={version} /> : <p className="text-sm text-content-muted">{t('wallet.qr_none')}</p>}
      <span className="text-xs text-content-muted">{t('wallet.qr_card_hint')}</span>
      <div className="flex flex-wrap gap-2">
        <label className={`inline-flex cursor-pointer items-center rounded-token bg-primary px-3 py-2 text-sm font-medium text-on-primary ${busy ? 'opacity-60 pointer-events-none' : ''}`}>
          {t('wallet.qr_upload')}
          <input type="file" name="qr" accept="image/png,image/jpeg,image/webp" className="sr-only" onChange={upload} disabled={busy} />
        </label>
        {q.data.bangla_qr && <Button variant="ghost" onClick={remove} disabled={busy} data-action="remove-qr">{t('wallet.qr_remove')}</Button>}
      </div>
    </Card>
  )
}

// D264 WQR.3: each manual method's account number, label and QR (the Bangla QR image is the card above)
function Channels() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['super', 'wallet', 'channels'], queryFn: () => api.get('/super/wallet/channels').then(r => r.data.data) })
  if (q.isPending) return <Loader />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  return (
    <Card className="flex flex-col gap-3" data-testid="channels-card">
      <h2 className="font-semibold">{t('wallet.channels_title')}</h2>
      <span className="text-xs text-content-muted">{t('wallet.channels_super_hint')}</span>
      <ul className="flex flex-col divide-y divide-line">
        {q.data.map(c => <ChannelRow key={c.method} c={c} />)}
      </ul>
    </Card>
  )
}

function ChannelRow({ c }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [account, setAccount] = useState(c.account ?? '')
  const [label, setLabel] = useState(c.label ?? '')
  const [busy, setBusy] = useState(false)
  const [version, setVersion] = useState(0)
  const bangla = c.method === 'bangla_qr'
  const refresh = (msg) => { useUiStore.getState().addToast(msg); setVersion(v => v + 1); qc.invalidateQueries({ queryKey: ['super', 'wallet'] }) }
  const run = async (fn, msg) => { setBusy(true); try { await fn(); refresh(msg) } catch { /* the interceptor shows the error */ } finally { setBusy(false) } }
  const save = () => run(() => api.put(`/super/wallet/channels/${c.method}`, { account: account.trim() || null, label: label.trim() || null }), t('wallet.saved'))
  const upload = (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    const fd = new FormData()
    fd.append('qr', file)
    run(() => api.post(`/super/wallet/channels/${c.method}/qr`, fd), t('wallet.qr_saved'))
  }
  return (
    <li className="flex flex-col gap-2 py-3" data-testid={`channel-row-${c.method}`}>
      <span className="font-semibold">{t(`wallet.methods.${c.method}`)}</span>
      <div className="grid gap-2 sm:grid-cols-2">
        <Input name={`account-${c.method}`} label={t('wallet.channel_account')} ltr value={account} onChange={(e) => setAccount(e.target.value)} maxLength={100} />
        <Input name={`label-${c.method}`} label={t('wallet.channel_label')} placeholder={t('wallet.channel_label_hint')} value={label} onChange={(e) => setLabel(e.target.value)} maxLength={60} />
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <Button onClick={save} disabled={busy} data-action="save-channel">{t('wallet.save')}</Button>
        {bangla ? <span className="text-xs text-content-muted">{t('wallet.channel_qr_above')}</span> : (
          <>
            <label className={`inline-flex cursor-pointer items-center rounded-token border border-line px-3 py-2 text-sm font-medium ${busy ? 'opacity-60 pointer-events-none' : ''}`}>
              {t('wallet.qr_upload')}
              <input type="file" name={`qr-${c.method}`} accept="image/png,image/jpeg,image/webp" className="sr-only" onChange={upload} disabled={busy} />
            </label>
            {c.has_qr && <Button variant="ghost" onClick={() => run(() => api.delete(`/super/wallet/channels/${c.method}/qr`), t('wallet.qr_removed'))} disabled={busy} data-action="remove-channel-qr">{t('wallet.qr_remove')}</Button>}
          </>
        )}
      </div>
      {!bangla && c.has_qr && <BanglaQrImage key={version} url={`/super/wallet/channels/${c.method}/qr`} version={version} />}
    </li>
  )
}

function Queue() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const { preview, loading } = usePrint()
  const [status, setStatus] = useState('pending')
  const [reasons, setReasons] = useState({})
  const [amounts, setAmounts] = useState({})
  const q = useQuery({ queryKey: ['super', 'wallet', 'requests', status], queryFn: () => api.get('/super/wallet/recharge-requests', { params: status ? { status } : {} }).then(r => r.data.data) })
  const refresh = () => qc.invalidateQueries({ queryKey: ['super', 'wallet', 'requests'] })
  // D263: a request filed with the receipt alone has no amount - the Super Admin types the amount read off the receipt
  const approve = (r) => {
    const typed = (amounts[r.id] ?? '').trim()
    if (r.amount === null && !typed) { useUiStore.getState().addToast(t('wallet.approve_amount_needed'), 'error'); return }
    useUiStore.getState().openConfirm({ title: t('wallet.approve'), description: t('wallet.approve_confirm', { amount: r.amount ?? typed, name: r.student ? `${r.student.name} (${r.institution?.name})` : r.institution?.name }),
      onConfirm: async () => { try { await (r.amount === null ? api.post(`/super/wallet/recharge-requests/${r.id}/approve`, { amount: typed }) : api.post(`/super/wallet/recharge-requests/${r.id}/approve`)) } catch { /* the interceptor shows the error */ } finally { refresh() } } })
  }
  const reject = async (r) => {
    try { await api.post(`/super/wallet/recharge-requests/${r.id}/reject`, { reason: reasons[r.id] ?? '' }) } catch { /* the interceptor shows the error */ } finally { refresh() }
  }
  return (
    <Card className="flex flex-col gap-3">
      <Select name="status" label={t('wallet.status')} value={status} onChange={(e) => setStatus(e.target.value)} className="sm:w-56"
        options={[{ value: 'pending', label: t('wallet.statuses.pending') }, { value: 'approved', label: t('wallet.statuses.approved') }, { value: 'rejected', label: t('wallet.statuses.rejected') }, { value: '', label: t('wallet.all') }]} />
      {q.isLoading ? <Loader /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !q.data.length ? <EmptyState title={t('wallet.no_requests')} /> : (
        <ul className="flex flex-col divide-y divide-line text-sm" data-testid="queue">
          {q.data.map(r => (
            <li key={r.id} className="py-2 flex flex-col gap-1">
              <span className="flex flex-wrap items-center gap-2"><span className="font-medium">{r.amount === null ? t('wallet.amount_pending') : <Ltr>{fmtMoney(r.amount, locale)}</Ltr>}</span><span>{r.institution?.name}</span>
                {r.student && <span data-testid="student-wallet">· {t(r.student.teacher ? 'wallet.teacher_of' : 'wallet.student_of', { name: r.student.name })} (<Ltr>{r.student.username}</Ltr>)</span>}
                <span className="rounded-full px-2 py-0.5 text-xs bg-surface-muted font-medium">{t(`wallet.statuses.${r.status}`)}</span></span>
              <span className="text-content-muted">{r.created_at && fmtDate(r.created_at, locale)} · {t(`wallet.methods.${r.method}`)}{r.trx_reference ? <> · <Ltr>{r.trx_reference}</Ltr></> : null}{r.payer_account ? <> · {t('wallet.payer')}: <Ltr>{r.payer_account}</Ltr></> : null}{r.note ? ` · ${r.note}` : ''}</span>
              <span className="flex flex-wrap items-end gap-2">
                {r.has_receipt && <Button variant="ghost" disabled={loading} onClick={() => preview(`/super/wallet/recharge-requests/${r.id}/receipt`)} data-action="receipt">{t('wallet.open_receipt')}</Button>}
                {r.status === 'pending' && (
                  <>
                    {r.amount === null && <Input name={`amount-${r.id}`} aria-label={t('wallet.approve_amount')} placeholder={t('wallet.approve_amount')} inputMode="decimal" ltr value={amounts[r.id] ?? ''} onChange={(e) => setAmounts({ ...amounts, [r.id]: e.target.value })} />}
                    <Button onClick={() => approve(r)} data-action="approve">{t('wallet.approve')}</Button>
                    <Input name={`reason-${r.id}`} aria-label={t('wallet.reason')} placeholder={t('wallet.reason')} value={reasons[r.id] ?? ''} onChange={(e) => setReasons({ ...reasons, [r.id]: e.target.value })} maxLength={255} />
                    <Button variant="ghost" disabled={!(reasons[r.id] ?? '').trim()} onClick={() => reject(r)} data-action="reject">{t('wallet.reject')}</Button>
                  </>
                )}
              </span>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}
