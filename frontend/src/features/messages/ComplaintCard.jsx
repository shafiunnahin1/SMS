import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { Input, Select } from '../../components/FormField'
import Bubbles from './Bubbles'

const empty = { parent: null, teacher: null, reason: '' }

// D375 MSG.1: after a complaint the institution's admin opens one conversation, read only. Closing it forgets the reason, so the next
// opening asks for one again.
export default function ComplaintCard() {
  const { t } = useTranslation()
  const [f, setF] = useState(empty)
  const [shown, setShown] = useState(null)
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const open = async (e) => {
    e.preventDefault(); setBusy(true); setError(null)
    try { setShown((await api.post('/admin/messages/open', { parent_user_id: f.parent.user_id, teacher_user_id: f.teacher.user_id, reason: f.reason.trim() })).data.data); setF(empty) }
    catch (err) { setError(Object.values(err.response?.data?.errors ?? {})[0]?.[0] ?? err.response?.data?.message ?? null) } finally { setBusy(false) }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="complaint">
      <h2 className="font-semibold">{t('msgs.complaint.title')}</h2>
      <p className="text-sm text-content-muted">{t('msgs.complaint.hint')}</p>
      {shown ? (
        <div className="flex flex-col gap-3" data-testid="complaint-conversation">
          <p className="text-sm font-semibold break-words">{shown.parent.name} — {shown.teacher.name}</p>
          {shown.cut && <p className="text-sm text-content-muted">{t('msgs.complaint.cut')}</p>}
          {shown.messages.length ? <div className="max-h-[55vh] overflow-y-auto"><Bubbles rows={shown.messages.map(m => ({ ...m, mine: m.from === 'teacher' }))} who={m => (m.from === 'teacher' ? shown.teacher.name : shown.parent.name)} /></div>
            : <p className="text-sm text-content-muted">{t('msgs.none')}</p>}
          <div><Button variant="secondary" onClick={() => setShown(null)} data-action="close">{t('msgs.complaint.close')}</Button></div>
        </div>
      ) : (
        <form onSubmit={open} className="grid gap-3 sm:grid-cols-2">
          <Pick kind="parent" value={f.parent} onPick={p => setF(v => ({ ...v, parent: p }))} />
          <Pick kind="teacher" value={f.teacher} onPick={p => setF(v => ({ ...v, teacher: p }))} />
          <Input className="sm:col-span-2" name="reason" maxLength={255} label={t('msgs.complaint.reason')} hint={t('msgs.complaint.reason_hint')} value={f.reason} onChange={e => setF(v => ({ ...v, reason: e.target.value }))} error={error} />
          <div className="sm:col-span-2"><Button type="submit" loading={busy} disabled={!f.parent || !f.teacher || !f.reason.trim()}>{t('msgs.complaint.open')}</Button></div>
        </form>
      )}
    </Card>
  )
}

/** Search by name (a parent also by the child's name, ID or the phone), then choose one */
function Pick({ kind, value, onPick }) {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const term = search.trim()
  const q = useQuery({ queryKey: ['messages', 'complaint-people', term], enabled: term.length >= 2, queryFn: () => api.get('/admin/messages/people', { params: { search: term } }).then(r => r.data.data) })
  const rows = q.data?.[`${kind}s`] ?? []
  const text = (p) => (p.children?.length ? `${p.name} (${p.children.join(', ')})` : p.name)
  return (
    <div className="flex flex-col gap-2">
      <Input name={`${kind}_search`} label={t(`msgs.complaint.${kind}`)} hint={t(`msgs.complaint.${kind}_hint`)} value={search} onChange={e => { setSearch(e.target.value); onPick(null) }} />
      {term.length >= 2 && q.isSuccess && (rows.length
        ? <Select name={kind} aria-label={t(`msgs.complaint.${kind}`)} placeholder={t('msgs.complaint.pick')} value={value ? String(value.user_id) : ''} onChange={e => onPick(rows.find(p => String(p.user_id) === e.target.value) ?? null)}
            options={rows.map(p => ({ value: String(p.user_id), label: text(p) }))} />
        : <p className="text-sm text-content-muted">{t('msgs.complaint.nobody')}</p>)}
    </div>
  )
}
