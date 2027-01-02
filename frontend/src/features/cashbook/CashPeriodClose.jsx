import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { usePageEdit, usePageRole } from '../admin-panel/usePageRole'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { Input, Select } from '../../components/FormField'
import { ErrorState } from '../../components/StateViews'
import Loader from '../../components/Loader'
import { amount, day } from './register'

const today = () => new Date().toLocaleDateString('en-CA')

// D357 CASHC.1: close the cash book period. The preview shows the period's totals and what must be settled; the admin closes,
// the accountant can check the figures. Closed periods are listed with their settlement; the latest one can be undone with a reason.
export default function CashPeriodClose() {
  const { t, i18n } = useTranslation()
  const locale = i18n.language
  const qc = useQueryClient()
  const toast = useUiStore.getState().addToast
  // D358: the accountant closes too; D353 (3): on the admin page a person ticked "edit" closes, "view" only checks the figures
  const role = usePageRole()
  const edit = usePageEdit()
  const isAdmin = edit || role === 'accountant'
  const [date, setDate] = useState(today())
  const [form, setForm] = useState({ source: '', account_code: '', account_name: '', note: '' })
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const q = useQuery({ queryKey: ['cashbook-periods', date], retry: false,
    queryFn: () => api.get('/cashbook/periods', { params: date ? { date } : {} }).then(r => r.data.data) })
  const set = (k) => (e) => setForm(f => ({ ...f, [k]: e.target.value }))
  const send = async (path, body) => {
    setBusy(true); setErrors({})
    try {
      await api.post(path, body); toast(t('common.saved'))
      qc.invalidateQueries({ queryKey: ['cashbook-periods'] }); qc.invalidateQueries({ queryKey: ['cashbook-ledger'] })
      setForm({ source: '', account_code: '', account_name: '', note: '' }); setReason('')
    } catch (e) {
      const errs = e.response?.data?.errors
      if (errs) setErrors(Object.fromEntries(Object.entries(errs).map(([k, m]) => [k, m[0]])))
      else toast(e.response?.data?.message ?? t('r3.cash.reg.export_failed'), 'error')
    } finally { setBusy(false) }
  }
  const d = q.data
  const p = d?.preview
  const source = p?.direction === 'deposit' ? 'bank' : form.source
  const accounts = d?.accounts?.[source] ?? []
  const close = () => {
    useUiStore.getState().openConfirm({ title: t('r3.cash.reg.period.confirm', { date: day(date, locale) }), confirmLabel: t('r3.cash.reg.period.close'),
      onConfirm: () => send('/cashbook/periods', { date, source: p.direction === 'none' ? null : source, account_code: form.account_code || null,
        account_name: form.account_name || null, note: form.note || null }) })
  }
  const latest = d?.periods?.find(x => !x.reopened)
  return (
    <div className="mt-4">
      <h2 className="mb-2 font-medium">{t('r3.cash.reg.period.title')}</h2>
      <Card>
        <p className="mb-3 text-sm text-content-muted">{t('r3.cash.reg.period.intro')}</p>
        {q.isPending ? <Loader /> : q.isError && !errors.date ? <ErrorState onRetry={q.refetch} /> : (
          <>
            <p className="mb-3 text-sm">{d?.open_from ? t('r3.cash.reg.period.open_from', { date: day(d.open_from, locale) }) : t('r3.cash.reg.period.open_all')}</p>
            <div className="grid gap-3 sm:grid-cols-3">
              <Input type="date" label={t('r3.cash.reg.period.date')} ltr value={date} max={today()} error={errors.date}
                onChange={(e) => { setDate(e.target.value); setErrors({}) }} />
            </div>
            {p && (
              <>
                <dl className="my-3 grid gap-3 sm:grid-cols-3">
                  {['income_total', 'expense_total', 'cash'].map(k => (
                    <div key={k}><dt className="text-sm text-content-muted">{t(`r3.cash.reg.period.${k}`)}</dt><dd className="text-lg font-medium">{amount(p[k], locale)}</dd></div>
                  ))}
                </dl>
                <p className="mb-3 font-medium">{p.direction === 'none' ? t('r3.cash.reg.period.none') : t(`r3.cash.reg.period.${p.direction}`, { amount: amount(p.settlement, locale) })}</p>
                {!isAdmin ? <p className="text-sm text-content-muted">{t('r3.cash.reg.period.admin_only')}</p> : (
                  <div className="grid gap-3 sm:grid-cols-3">
                    {p.direction === 'withdraw' && (
                      <Select label={t('r3.cash.reg.period.source')} value={form.source} error={errors.source} onChange={set('source')} placeholder="—"
                        options={[{ value: 'bank', label: t('r3.cash.reg.period.source_bank') }, { value: 'other', label: t('r3.cash.reg.period.source_other') }]} />
                    )}
                    {p.direction !== 'none' && source && (d.accounting
                      ? <Select label={t(source === 'bank' ? 'r3.cash.reg.period.account_bank' : 'r3.cash.reg.period.account')} value={form.account_code} error={errors.account_code}
                        onChange={set('account_code')} placeholder="—" options={accounts.map(a => ({ value: a.code, label: `${a.code} ${a.name}` }))} />
                      : <Input label={t('r3.cash.reg.period.account_name')} value={form.account_name} error={errors.account_name} onChange={set('account_name')} />)}
                    <Input label={t('r3.cash.reg.period.note')} value={form.note} error={errors.note} onChange={set('note')} />
                    <div className="flex items-end"><Button loading={busy} onClick={close}>{t('r3.cash.reg.period.close')}</Button></div>
                  </div>
                )}
              </>
            )}
          </>
        )}
      </Card>
      {Array.isArray(d?.periods) && (
        <Card>
          <h3 className="mb-2 font-medium">{t('r3.cash.reg.period.history')}</h3>
          {d.periods.length === 0 ? <p className="text-sm text-content-muted">{t('r3.cash.reg.period.empty')}</p> : (
            <ul className="grid gap-2">
              {d.periods.map(x => (
                <li key={x.id} className="rounded border border-border p-2 text-sm">
                  <div className="font-medium">{t('r3.cash.reg.period.range', { from: x.period_start ? day(x.period_start, locale) : t('r3.cash.reg.period.from_start'), to: day(x.closed_on, locale) })}
                    {x.reopened && <span className="text-content-muted"> · {t('r3.cash.reg.period.reopened')}</span>}</div>
                  <div>{x.direction === 'none' ? t('r3.cash.reg.period.settled_none') : t(`r3.cash.reg.period.settled_${x.direction}`, { name: x.account_name ?? '—', amount: amount(x.settlement, locale) })}
                    {x.direction !== 'none' && <span className="text-content-muted"> · {t(x.voucher_id ? 'r3.cash.reg.period.voucher' : 'r3.cash.reg.period.no_voucher')}</span>}</div>
                  {x.note && <div className="text-content-muted">{x.note}</div>}
                  {isAdmin && latest?.id === x.id && (
                    <div className="mt-2 grid gap-2 sm:grid-cols-3">
                      <Input label={t('r3.cash.reg.period.reason')} value={reason} error={errors.reason} onChange={(e) => setReason(e.target.value)} />
                      <div className="flex items-end"><Button variant="secondary" loading={busy} onClick={() => send(`/cashbook/periods/${x.id}/reopen`, { reason })}>{t('r3.cash.reg.period.undo')}</Button></div>
                    </div>
                  )}
                </li>
              ))}
            </ul>
          )}
        </Card>
      )}
    </div>
  )
}
