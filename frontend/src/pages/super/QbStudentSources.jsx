import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtTime } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import StatCard from '../../components/StatCard'
import { ErrorState } from '../../components/StateViews'

const KEY = ['super', 'qb-student-sources']
const NONE = { whole: {}, names: {} }
const keyOf = (type, name) => JSON.stringify([type, name])

// D382 / D384 QBSRC.2 /super-admin/qb/student-sources: from which sources students see and buy questions. Every type and name found in the
// published questions, with its number and a switch; the draft holds only what was changed, so a list that is read again keeps the edits.
export default function QbStudentSources() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [draft, setDraft] = useState(NONE)
  const [saving, setSaving] = useState(false)
  const page = useQuery({ queryKey: KEY, queryFn: () => api.get('/super/qb/student-sources').then(r => r.data.data) })
  if (page.isPending) return <Loader type="page" />
  if (page.isError) return <ErrorState onRetry={page.refetch} />

  const { types, published, open_to_students: seen, without_source: bare, updated_at: at, updated_by: by } = page.data
  const wholeOf = (ty) => draft.whole[ty.type] ?? ty.whole
  const openOf = (ty, n) => draft.names[keyOf(ty.type, n.name)] ?? n.open          // a type no longer open as a whole keeps the names it has now
  const changed = types.some(ty => wholeOf(ty) !== ty.whole || (!wholeOf(ty) && ty.names.some(n => openOf(ty, n) !== n.open)))
  const fresh = types.some(ty => ty.names.some(n => n.is_new))
  const save = async () => {
    setSaving(true)
    try {
      const { data } = await api.put('/super/qb/student-sources', { whole: types.filter(wholeOf).map(ty => ty.type),
        open: types.filter(ty => !wholeOf(ty)).flatMap(ty => ty.names.filter(n => openOf(ty, n)).map(n => ({ type: ty.type, name: n.name }))) })
      qc.setQueryData(KEY, data.data)
      setDraft(NONE)
      useUiStore.getState().addToast(t('common.saved'))
    } catch (e) {
      useUiStore.getState().addToast(e.response?.data?.message ?? t('qbsrc.failed'), 'error')
    } finally { setSaving(false) }
  }

  return (
    <div className="flex flex-col gap-4" data-testid="qb-student-sources">
      <PageHeader title={t('qbsrc.title')} />
      <p className="text-sm text-content-muted">{t('qbsrc.hint')}</p>
      <div className="grid gap-3 sm:grid-cols-3">
        <StatCard label={t('qbsrc.published')} value={published} />
        <StatCard label={t('qbsrc.seen')} value={seen} />
        <StatCard label={t('qbsrc.bare')} value={bare} hint={bare > 0 ? t('qbsrc.bare_hint') : undefined} />
      </div>
      {types.map(ty => {
        const whole = wholeOf(ty)
        return (
          <Card key={ty.type} className="flex flex-col gap-2" data-source-type={ty.type}>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="font-semibold">{t(`qbn.source_types.${ty.type}`)} <span className="text-sm font-normal text-content-muted">({t('qbsrc.count', { n: ty.questions })})</span></h2>
              <label className="flex min-h-11 items-center gap-2 text-sm">
                <input type="checkbox" checked={whole} onChange={e => setDraft(d => ({ ...d, whole: { ...d.whole, [ty.type]: e.target.checked } }))} data-action="whole" />{t('qbsrc.whole')}
              </label>
            </div>
            {ty.names.length === 0 ? <p className="text-sm text-content-muted">{t('qbsrc.empty')}</p> : (
              <ul className="flex flex-col divide-y">
                {ty.names.map(n => (
                  <li key={n.name}>
                    <label className="flex min-h-11 items-center gap-2 text-sm">
                      <input type="checkbox" checked={whole || openOf(ty, n)} disabled={whole} data-name={n.name}
                        onChange={e => setDraft(d => ({ ...d, names: { ...d.names, [keyOf(ty.type, n.name)]: e.target.checked } }))} />
                      <span dir="auto" className="min-w-0 break-words">{n.label || t('qbsrc.no_name')}</span>
                      {n.is_new && <span className="rounded-full bg-primary-soft px-2 py-0.5 text-xs font-medium text-primary-fg">{t('qbsrc.new')}</span>}
                      <span className="ms-auto shrink-0 text-content-muted">{t('qbsrc.count', { n: n.questions })}</span>
                    </label>
                  </li>))}
              </ul>)}
          </Card>)
      })}
      <Card className={`flex flex-wrap items-center gap-3 ${changed ? 'sticky bottom-0' : ''}`}>
        <Button onClick={save} loading={saving} disabled={!changed && !fresh} data-action="save">{t('common.save')}</Button>
        {changed && <Button variant="ghost" onClick={() => setDraft(NONE)} disabled={saving} data-action="undo">{t('qbsrc.undo')}</Button>}
        <p className="text-sm text-content-muted" role="status">
          {changed ? t('qbsrc.unsaved') : fresh ? t('qbsrc.fresh') : at ? t(by ? 'qbsrc.saved_by' : 'qbsrc.saved_at', { date: `${fmtDate(at, locale)}, ${fmtTime(at, locale)}`, name: by }) : ''}
        </p>
      </Card>
    </div>
  )
}
