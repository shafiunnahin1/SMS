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
// D402 BRD.5: SSC and HSC apart; the server says which of them to show (`exams`).
export default function ExamineeFees() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const admin = useIsAdmin()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: KEY, queryFn: () => api.get('/fees/examinees').then(r => r.data.data) })
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [seeing, setSeeing] = useState(null)       // 'ssc' or 'hsc': whose unpaid first-stage dues are open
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
  if (!d?.exams?.length) return null
  return (
    <Card className="mt-4">
      <section className="flex flex-col gap-3" data-testid="examinee-fees">
        <h2 className="font-semibold">{t('examinee_fees.title')}</h2>
        <p className="text-sm text-content-muted">{t('examinee_fees.intro', { n: fmtNumber(d.students, locale) })}{d.exams.length > 1 && ` (${d.exams.map(x => t('examinee_fees.intro_x', { who: t(`examinee_fees.${x.exam}`), n: fmtNumber(x.students, locale) })).join(', ')})`}</p>
        <div className="flex flex-col gap-1">
          <h3 className="text-sm font-medium">{t('examinee_fees.heads')}</h3>
          {d.heads.length === 0 ? <p className="text-sm text-content-muted">{t('examinee_fees.no_heads')}</p> : (
            <ul className="flex flex-col divide-y divide-line">
              {d.heads.map(h => (
                <li key={h.id} className="flex flex-col gap-1 py-2 text-sm sm:flex-row sm:items-start sm:justify-between">
                  <span><span dir="auto">{h.name}</span><span className="block text-xs text-content-muted">{t(`fees.frequencies.${h.frequency}`)}</span></span>
                  <span className="grid gap-x-6 gap-y-1 sm:grid-flow-col sm:auto-cols-[13rem]">
                    {d.exams.map(({ exam }) => (
                      <label key={exam} className="flex items-start gap-2">
                        <input type="checkbox" className="mt-1 h-4 w-4 accent-[var(--color-primary)]" data-write="1" name={`head-${h.id}-${exam}`} aria-label={`${h.name}: ${t(`examinee_fees.${exam}`)}`} checked={Boolean(h.since[exam])} disabled={!admin || busy} onChange={e => put(`/fees/examinees/heads/${h.id}`, { on: e.target.checked, exam })} />
                        <span>{t(`examinee_fees.${exam}`)}<span className="block text-xs text-content-muted">{h.since[exam] ? t('examinee_fees.since', { date: fmtDate(h.since[exam], locale) }) : t('examinee_fees.not_taken')}</span></span>
                      </label>
                    ))}
                  </span>
                </li>
              ))}
            </ul>
          )}
          <p className="text-xs text-content-muted">{t('examinee_fees.heads_hint')}</p>
        </div>
        {d.exams.map(x => (
          <div key={x.exam} className="flex flex-col gap-2 border-t border-line pt-3">
            <h3 className="text-sm font-medium">{t(`examinee_fees.first_${x.exam}`)}</h3>
            <p className="text-sm text-content-muted">{t(x.first_stage ? 'examinee_fees.first_on' : 'examinee_fees.first_off')}</p>
            {admin && <div><Button variant="secondary" onClick={() => { setError(null); setSeeing(x.exam) }} data-action={`first-stage-${x.exam}`}>{t('examinee_fees.see')}</Button></div>}
          </div>
        ))}
        {error && !seeing && <p className="text-sm text-red-600" role="alert">{error}</p>}
      </section>
      <Modal open={Boolean(seeing)} onClose={() => setSeeing(null)} title={seeing ? t(`examinee_fees.first_${seeing}`) : ''}>
        {seeing && <DueNames url={`/fees/examinees/first-stage?exam=${seeing}`} none={t('examinee_fees.first_none_x')} busy={busy} error={error} save={async (body) => { if (await put('/fees/examinees/first-stage', { ...body, exam: seeing })) setSeeing(null) }} />}
      </Modal>
    </Card>
  )
}
