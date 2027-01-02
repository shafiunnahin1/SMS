import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtNumber } from '../../i18n/format'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { ErrorState } from '../../components/StateViews'
import Modal from '../../ui/variants/Modal'
import { useIsAdmin } from './AutoReminders'
import DueNames from './DueNames'

const KEY = ['fees', 'examinees']

// D397 BRD.1: what the SSC / HSC examinees pay after their academic year. Tuition never; each other regular fee by its own switch;
// the unpaid class 9 / 11 dues only after the admin saw the names and the total. Shown only where there are examinees.
export default function ExamineeFees() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const admin = useIsAdmin()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: KEY, queryFn: () => api.get('/fees/examinees').then(r => r.data.data) })
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [seeing, setSeeing] = useState(false)
  const put = async (path, body) => {
    setBusy(true); setError(null)
    try {
      qc.setQueryData(KEY, (await api.put(path, body)).data.data)
      useUiStore.getState().addToast(t('common.saved'))
      return true
    } catch (e) { setError(e.response?.data?.message ?? t('common.error')); return false } finally { setBusy(false) }
  }
  if (q.isError) return <Card className="mt-4"><ErrorState onRetry={q.refetch} /></Card>
  const d = q.data
  if (!d?.heads || !(d.students || d.first_stage || d.heads.some(h => h.on))) return null
  return (
    <Card className="mt-4">
      <section className="flex flex-col gap-3" data-testid="examinee-fees">
        <h2 className="font-semibold">{t('examinee_fees.title')}</h2>
        <p className="text-sm text-content-muted">{t('examinee_fees.intro', { n: fmtNumber(d.students, locale) })}</p>
        <div className="flex flex-col gap-1">
          <h3 className="text-sm font-medium">{t('examinee_fees.heads')}</h3>
          {d.heads.length === 0 ? <p className="text-sm text-content-muted">{t('examinee_fees.no_heads')}</p> : (
            <ul className="flex flex-col divide-y divide-line">
              {d.heads.map(h => (
                <li key={h.id}>
                  <label className="flex items-start gap-3 py-2 text-sm">
                    <input type="checkbox" className="mt-1 h-4 w-4 accent-[var(--color-primary)]" data-write="1" name={`head-${h.id}`} checked={h.on} disabled={!admin || busy} onChange={e => put(`/fees/examinees/heads/${h.id}`, { on: e.target.checked })} />
                    <span><span dir="auto">{h.name}</span>
                      <span className="block text-xs text-content-muted">{t(`fees.frequencies.${h.frequency}`)} · {h.on ? t('examinee_fees.since', { date: fmtDate(h.since, locale) }) : t('examinee_fees.not_taken')}</span></span>
                  </label>
                </li>
              ))}
            </ul>
          )}
          <p className="text-xs text-content-muted">{t('examinee_fees.heads_hint')}</p>
        </div>
        <div className="flex flex-col gap-2 border-t border-line pt-3">
          <h3 className="text-sm font-medium">{t('examinee_fees.first')}</h3>
          <p className="text-sm text-content-muted">{t(d.first_stage ? 'examinee_fees.first_on' : 'examinee_fees.first_off')}</p>
          {admin && <div><Button variant="secondary" onClick={() => { setError(null); setSeeing(true) }} data-action="first-stage">{t('examinee_fees.see')}</Button></div>}
        </div>
        {error && !seeing && <p className="text-sm text-red-600" role="alert">{error}</p>}
      </section>
      <Modal open={seeing} onClose={() => setSeeing(false)} title={t('examinee_fees.first')}>
        {seeing && <DueNames url="/fees/examinees/first-stage" none={t('examinee_fees.first_none')} busy={busy} error={error} save={async (body) => { if (await put('/fees/examinees/first-stage', body)) setSeeing(false) }} />}
      </Modal>
    </Card>
  )
}
