import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '../../../api/axios'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import { ErrorState } from '../../../components/StateViews'
import { Select } from '../../../components/FormField'
import { useUiStore } from '../../../store/uiStore'
import { MENU } from '../../../nav/menu'
import { navLabel } from '../../../i18n'
import ComplaintCard from '../../../features/messages/ComplaintCard'
import { useTerms } from '../../../hooks/useTerms'

// D322 (6) ACC.7: one setting per student / parent portal page for the whole institution: off / view / view and respond
export default function PortalSettings({ portal }) {
  const { t, i18n } = useTranslation()
  const term = useTerms()
  const qc = useQueryClient()
  const [changed, setChanged] = useState({})
  const [saving, setSaving] = useState(false)
  const q = useQuery({ queryKey: ['portal-pages', portal], queryFn: () => api.get(`/admin/portal-pages/${portal}`).then(r => r.data.data) })
  const items = Object.fromEntries((MENU[portal] ?? []).flatMap(i => i.children ?? [i]).map(i => [i.key, i]))
  const label = (k) => { const l = items[k]?.label ?? k; return l && typeof l === 'object' && l.term ? term(l.term) : navLabel(l, i18n.language) }
  const save = async () => {
    setSaving(true)
    try { await api.put(`/admin/portal-pages/${portal}`, { modes: changed }); setChanged({}); useUiStore.getState().addToast(t('common.saved')); qc.invalidateQueries({ queryKey: ['portal-pages', portal] }) }
    catch { /* the interceptor shows it */ } finally { setSaving(false) }
  }
  const title = navLabel(portal === 'student' ? 'শিক্ষার্থী পোর্টাল' : 'অভিভাবক পোর্টাল', i18n.language)
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={title} />
      <p className="text-sm text-content-muted">{t('access.portal.hint')}</p>
      {q.isPending ? <Loader type="skeleton" rows={6} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : (
        <Card className="flex flex-col gap-2" data-testid="portal-pages">
          {q.data.pages.map(p => (
            <div key={p.key} className="grid gap-2 sm:grid-cols-2 items-center text-sm" data-testid={`portal-page-${p.key}`}>
              <span>{label(p.key)}{portal === 'parent' && p.key === 'messages' && <span className="block text-xs text-content-muted">{t('msgs.switch_hint')}</span>}</span>
              <Select aria-label={label(p.key)} value={changed[p.key] ?? p.mode} onChange={e => setChanged(c => ({ ...c, [p.key]: e.target.value }))}
                options={['off', 'view', 'respond'].map(m => ({ value: m, label: t(`access.portal.mode.${m}`) }))} />
            </div>
          ))}
          <div><Button onClick={save} loading={saving} disabled={!Object.keys(changed).length}>{t('access.portal.save')}</Button></div>
        </Card>
      )}
      {portal === 'parent' && <ComplaintCard />}   {/* D375 MSG.1 */}
    </div>
  )
}
