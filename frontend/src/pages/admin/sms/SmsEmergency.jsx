import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import { useLocale } from '../../../ui/I18nProvider'
import { fmtDate, fmtMoney, fmtNumber, fmtTime } from '../../../i18n/format'
import { usePageEdit } from '../../../features/admin-panel/usePageRole'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Input, Select } from '../../../components/FormField'
import TextEditor from '../../../features/sms/TextEditor'
import { AudiencePlaces, AudienceSelect, Fact, firstError, Pager, ready, Report } from '../../../features/sms/CampaignParts'

const KEY = ['sms', 'emergency']
const WORDS = ['জরুরি', 'জরুরী', 'emergency']
const EMPTY = { template_id: null, body: '', audience: { type: 'all_parents' } }

// D374 (6) CPL.3 /admin/sms/emergency: a message that goes at once, also at night, by SMS, bell and push. The cost is seen first, then a
// word is typed; afterwards one tap tells the same people that all is well.
export default function SmsEmergency() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const edit = usePageEdit()
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState(null)
  const q = useQuery({ queryKey: [...KEY, page], queryFn: () => api.get('/sms/emergency', { params: { page } }).then(r => r.data), placeholderData: keepPreviousData,
    refetchInterval: (s) => (s.state.data?.data.campaigns.some(c => c.status === 'sending') ? 10000 : false) })
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const { campaigns, options } = q.data.data
  return (
    <div className="flex flex-col gap-4" data-testid="sms-emergency">
      <PageHeader title={t('smse.title')} />
      <p className="text-sm text-content-muted">{t('smse.hint')}</p>
      {edit && <Card><Write options={options} done={(id) => { setPage(1); setOpen(id) }} /></Card>}
      <Card>
        <h2 className="font-semibold pb-2">{t('smse.before')}</h2>
        {!campaigns.length ? <EmptyState title={t('smse.none')} /> : (
          <ul className="flex flex-col divide-y divide-line">
            {campaigns.map(c => (
              <li key={c.id} className="py-2 flex flex-col gap-3" data-emergency={c.id}>
                <button type="button" onClick={() => setOpen(open === c.id ? null : c.id)} aria-expanded={open === c.id} data-action={`open-${c.id}`} className="w-full text-start flex flex-col gap-1 hover:bg-surface-muted rounded-token px-2 py-1">
                  <span className="font-medium break-words">{c.is_clear ? t('smse.clear') : c.title}</span>
                  <span className="text-sm text-content-muted break-words">{c.audience_label} · {fmtDate(c.scheduled_at, locale)} {fmtTime(c.scheduled_at, locale)} · {t('smsc.sent_of', { sent: fmtNumber(c.sent, locale), total: fmtNumber(c.recipients, locale) })}</span>
                  {c.stopped && <span className="text-sm text-red-600">{t(`smsc.stopped.${c.stopped}`)}</span>}
                </button>
                {open === c.id && <Report c={c} base="/sms/emergency" actions={(d) => <AllClear c={c} info={d.all_clear} edit={edit} />} />}
              </li>
            ))}
          </ul>
        )}
        <Pager meta={q.data.meta} set={setPage} />
      </Card>
    </div>
  )
}

function Write({ options, done }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [f, setF] = useState(EMPTY)
  const [seen, setSeen] = useState(null)       // the estimate of exactly this text and these people
  const [word, setWord] = useState('')
  const [busy, setBusy] = useState(false)
  const [errors, setErrors] = useState(null)
  const n = (v) => fmtNumber(v, locale)
  const change = (more) => { setF({ ...f, ...more }); setSeen(null); setWord('') }
  const pick = (id) => { const tpl = options.templates.find(x => String(x.id) === id); change({ template_id: tpl?.id ?? null, body: tpl?.text ?? f.body }) }
  const call = async (path, body, then) => {
    setBusy(true); setErrors(null)
    try { await then((await api.post(path, body)).data.data) } catch (err) { setErrors(err) } finally { setBusy(false) }
  }
  const look = (e) => { e.preventDefault(); call('/sms/emergency/estimate', { body: f.body, audience: f.audience }, setSeen) }
  const send = () => call('/sms/emergency', { ...f, confirm_word: word.trim() }, async (c) => {
    useUiStore.getState().addToast(t('smse.started'))
    setF(EMPTY); setSeen(null); setWord('')
    await qc.invalidateQueries({ queryKey: KEY })
    done(c.id)
  })
  const nobody = seen && !seen.recipients && !seen.accounts
  return (
    <form onSubmit={look} className="flex flex-col gap-3" data-testid="emergency-form">
      <div className="grid gap-3 sm:grid-cols-2">
        <AudienceSelect value={f.audience} onChange={audience => change({ audience })} options={options.audiences} />
        {options.templates.length > 0 && <Select label={t('smsc.template')} name="template_id" placeholder={t('smsc.no_template')} value={f.template_id ?? ''} onChange={e => pick(e.target.value)} options={options.templates.map(x => ({ value: x.id, label: x.name }))} />}
      </div>
      <AudiencePlaces value={f.audience} onChange={audience => change({ audience })} errors={errors} />
      <TextEditor locales={[options.locale]} words={options.words} value={{ [options.locale]: f.body }} onChange={v => change({ body: v[options.locale] })} errors={errors} />
      {!seen && <div><Button type="submit" loading={busy} disabled={!f.body.trim() || !ready(f.audience)} data-action="to-review">{t('smsc.to_review')}</Button><p className="pt-1 text-xs text-content-muted">{t('smsc.not_yet')}</p></div>}
      {seen && (
        <div className="flex flex-col gap-3 rounded-token border border-line p-3" data-testid="review">
          <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <Fact label={t('smsc.recipients')} value={n(seen.recipients)} />
            <Fact label={t('smse.accounts')} value={n(seen.accounts)} />
            <Fact label={t('smsc.cost')} value={seen.cost === null ? t('smsc.free') : fmtMoney(seen.cost, locale)} />
            {seen.balance !== null && <Fact label={t('smsc.balance')} value={fmtMoney(seen.balance, locale)} />}
          </dl>
          {seen.no_number > 0 && <p className="text-sm text-content-muted">{t('smsc.no_number', { count: seen.no_number, n: n(seen.no_number) })}</p>}
          {seen.enabled && seen.payable < seen.recipients && <p className="text-sm text-red-600" data-testid="short">{t('smse.short', { n: n(seen.payable), total: n(seen.recipients) })}</p>}
          {nobody || !seen.enabled ? <p className="text-sm text-red-600" data-testid="problem">{t(nobody ? 'smsc.problem.nobody' : 'smsc.problem.off')}</p> : (
            <>
              <p className="text-sm">{t('smse.at_once')}</p>
              <div className="sm:w-72"><Input label={t('smse.type_word')} name="confirm_word" autoComplete="off" value={word} onChange={e => setWord(e.target.value)} error={firstError(errors, 'confirm_word')} /></div>
              <div><Button type="button" variant="danger" loading={busy} disabled={!WORDS.includes(word.trim().toLowerCase())} onClick={send} data-action="launch">{t('smse.send')}</Button></div>
            </>
          )}
        </div>
      )}
    </form>
  )
}

/** once, to the same people */
function AllClear({ c, info, edit }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  if (!info) return null
  if (info.sent_at) return <p className="text-sm text-content-muted">{t('smse.cleared', { at: `${fmtDate(info.sent_at, locale)} ${fmtTime(info.sent_at, locale)}` })}</p>
  if (!edit) return null
  const send = async () => { try { await api.post(`/sms/emergency/${c.id}/all-clear`); useUiStore.getState().addToast(t('smse.started')) } catch { /* the interceptor shows the error */ } await qc.invalidateQueries({ queryKey: ['sms'] }) }
  const ask = () => useUiStore.getState().openConfirm({ title: t('smse.clear_ask'), confirmLabel: t('smsc.send'), onConfirm: send,
    description: `"${info.text}" ${t('smse.clear_to', { count: fmtNumber(info.recipients, locale) })}${info.cost !== null ? ` ${t('smsc.ask_cost', { cost: fmtMoney(info.cost, locale) })}` : ''}` })
  return <div className="flex flex-col gap-1"><div><Button write onClick={ask} data-action="all-clear">{t('smse.clear_send')}</Button></div>{c.status === 'sending' && <p className="text-xs text-content-muted">{t('smse.clear_stops')}</p>}</div>
}
