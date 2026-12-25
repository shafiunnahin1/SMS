import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { Input } from '../../components/FormField'
import List from '../../ui/variants/List'
import StatusBadge from '../../components/StatusBadge'

// D296 (1): the institution's groups (বিজ্ঞান / ব্যবসায় শিক্ষা / মানবিক and its own); switched off, never deleted
export default function GroupsCard() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const list = useQuery({ queryKey: ['academic-groups', 'all'], queryFn: () => api.get('/academic-groups').then(r => r.data.data) })
  const [name, setName] = useState('')
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const refresh = () => qc.invalidateQueries({ queryKey: ['academic-groups'] })
  const add = async (e) => {
    e.preventDefault()
    if (!name.trim()) { setError(t('academic.name')); return }
    setBusy(true); setError(null)
    try {
      await api.post('/academic-groups', { name: name.trim() })
      setName(''); useUiStore.getState().addToast(t('common.saved')); refresh()
    } catch (err) {
      setError(Object.values(err.response?.data?.errors ?? {}).flat()[0] ?? t('groups.error'))
    } finally { setBusy(false) }
  }
  const toggle = async (g) => {
    try { await api.put(`/academic-groups/${g.id}`, { is_active: !g.is_active }); refresh() }
    catch { useUiStore.getState().addToast(t('groups.error'), 'error') }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="groups-card">
      <div>
        <h2 className="font-semibold">{t('groups.title')}</h2>
        <p className="text-xs text-content-muted">{t('groups.hint')}</p>
      </div>
      <List columns={[
        { key: 'name', label: t('academic.name'), primary: true, render: g => <span dir="auto">{g.name}</span> },
        { key: 'is_active', label: t('academic.status'), render: g => <StatusBadge status={g.is_active ? 'active' : 'inactive'} /> },
        { key: 'actions', label: t('common.actions'), action: true, render: g => <Button write variant="ghost" onClick={() => toggle(g)}>{g.is_active ? t('groups.turn_off') : t('groups.turn_on')}</Button> },
      ]} rows={list.data ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch} />
      <form data-write="1" onSubmit={add} className="flex flex-wrap items-end gap-2" noValidate>
        <Input label={t('groups.new')} className="flex-1 min-w-40" value={name} onChange={e => setName(e.target.value)} error={error} />
        <Button type="submit" loading={busy}>{t('groups.add')}</Button>
      </form>
    </Card>
  )
}
