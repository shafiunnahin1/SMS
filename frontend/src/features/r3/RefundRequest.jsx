import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtMoney } from '../../i18n/format'
import Modal from '../../ui/variants/Modal'
import Button from '../../components/Button'
import { Input, Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import { uuid } from '../push/browserPush'

const METHODS = ['cash', 'bank', 'bkash', 'nagad']   // what the server accepts for a refund
const MONEY = /^\d{1,8}(\.\d{1,2})?$/

// R3.3 / D84: ask for a refund. The receipt's lines and what is left to give back come from the server; the server checks every
// amount again. One request key per opened form, so a second press or a lost answer never makes two requests.
export default function RefundRequest({ onClose, onSaved }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const toast = useUiStore.getState().addToast
  const [key] = useState(uuid)
  const [no, setNo] = useState('')
  const [lines, setLines] = useState(null)
  const [amounts, setAmounts] = useState({})
  const [method, setMethod] = useState('cash')
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const said = (e) => Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? e.response?.data?.message ?? t('common.error')

  const find = async (e) => {
    e.preventDefault()
    if (!no.trim()) return setErrors({ no: t('r3.receipt_no') })
    setBusy(true); setErrors({}); setLines(null); setAmounts({})
    try { setLines((await api.get('/fee-refunds/refundable', { params: { receipt_no: no.trim() } })).data.data) }
    catch (x) { setErrors({ no: x.response?.status === 404 ? t('r3.refund.not_found') : said(x) }) }
    finally { setBusy(false) }
  }
  const open = (lines ?? []).filter(l => Number(l.refundable_amount) > 0)
  const send = async (e) => {
    e.preventDefault()
    const chosen = open.map(l => ({ l, v: (amounts[l.fee_payment_id] ?? '').trim() })).filter(x => x.v !== '')
    const bad = {}
    for (const { l, v } of chosen) {
      if (!MONEY.test(v) || Number(v) <= 0) bad[l.fee_payment_id] = t('r3.refund.need_amount')
      else if (Number(v) > Number(l.refundable_amount)) bad[l.fee_payment_id] = t('r3.refund.too_much')
    }
    if (!chosen.length) bad[open[0].fee_payment_id] = t('r3.refund.need_amount')
    if (!reason.trim()) bad.reason = t('r3.reason')
    setErrors(bad)
    if (Object.keys(bad).length) return
    setBusy(true)
    try {
      await api.post('/fee-refunds', { request_key: key, student_id: chosen[0].l.student_id, original_receipt_no: chosen[0].l.receipt_no, reason: reason.trim(), method,
        refund_lines: chosen.map(({ l, v }) => ({ fee_payment_id: l.fee_payment_id, amount: v })) })
      toast(t('r3.refund.sent'))
      onSaved()
    } catch (x) { setErrors({ form: said(x) }) } finally { setBusy(false) }
  }
  return (
    <Modal open onClose={onClose} title={t('r3.refund.new')}>
      <form onSubmit={find} className="flex flex-wrap items-end gap-2" noValidate>
        <div className="min-w-0 grow"><Input label={t('r3.receipt_no')} ltr value={no} onChange={e => setNo(e.target.value)} error={errors.no} /></div>
        <Button type="submit" variant="secondary" loading={busy && !lines}>{t('r3.refund.find')}</Button>
      </form>
      {lines && (
        <form onSubmit={send} className="mt-4 flex flex-col gap-3" noValidate>
          <p className="text-sm font-medium" dir="auto">{lines[0]?.student_name}</p>
          <ul className="flex flex-col gap-3">
            {lines.map(l => (
              <li key={l.fee_payment_id} className="flex flex-col gap-1">
                <span className="text-sm" dir="auto">{l.category}{l.month && <> · <Ltr>{l.month}</Ltr></>}</span>
                <span className="text-xs text-content-muted">{t('r3.refund.paid')}: <Ltr>{fmtMoney(l.paid_amount, locale)}</Ltr> · {t('r3.refund.left')}: <Ltr>{fmtMoney(l.refundable_amount, locale)}</Ltr></span>
                {l.online && <span className="text-xs text-content-muted">{t('r3.refund.online')}</span>}
                {Number(l.refundable_amount) > 0 && <Input label={`${t('r3.refund.give_back')}: ${l.category ?? ''} ${l.month ?? ''}`.trim()} ltr inputMode="decimal"
                  value={amounts[l.fee_payment_id] ?? ''} onChange={e => setAmounts(a => ({ ...a, [l.fee_payment_id]: e.target.value }))} error={errors[l.fee_payment_id]} />}
              </li>))}
          </ul>
          {open.length === 0 ? <p className="text-sm">{t('r3.refund.nothing')}</p> : <>
            <Select label={t('r3.method')} options={METHODS.map(o => ({ value: o, label: t(`r3.values.${o}`, { defaultValue: o }) }))} value={method} onChange={e => setMethod(e.target.value)} />
            <Input label={t('r3.reason')} value={reason} maxLength={255} onChange={e => setReason(e.target.value)} error={errors.reason} />
            {errors.form && <p role="alert" className="text-sm text-danger">{errors.form}</p>}
            <div className="flex justify-end gap-2">
              <Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button>
              <Button type="submit" loading={busy}>{t('r3.refund.send')}</Button>
            </div></>}
        </form>)}
    </Modal>
  )
}
