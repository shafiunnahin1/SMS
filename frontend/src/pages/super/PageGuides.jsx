import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { MENU } from '../../nav/menu'
import { navLabel } from '../../i18n'
import { fmtDate } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { ErrorState, EmptyState } from '../../components/StateViews'
import { Input, Select, Textarea } from '../../components/FormField'
import { GUIDE_ROLES } from '../../features/guide/PageGuide'
import { useUiStore } from '../../store/uiStore'

const FIELDS = ['title', 'steps', 'mistakes']
const flat = list => list.flatMap(i => (i.children ? flat(i.children) : [i]))

/** every institution menu page once (its key = path without the leading slash), with the roles whose menu holds it */
function menuPages(locale) {
  const pages = new Map()
  for (const role of GUIDE_ROLES) for (const i of flat(MENU[role] ?? []).filter(x => x.path)) {
    const key = i.path.slice(1)
    const label = typeof i.label === 'string' ? navLabel(i.label, locale) : key
    const p = pages.get(key) ?? { key, label, roles: [] }
    if (!p.roles.includes(role)) p.roles.push(role)
    pages.set(key, p)
  }
  return [...pages.values()]
}

// D350 GDE.2: the Super Admin's "Page guides" - every institution menu page (role, written or empty, last change), a search,
// and the bn / en edit form side by side. One platform-wide set; each save raises the version (users who turned the guide off
// see the new text once) and is audited.
export default function PageGuides() {
  const { t, i18n } = useTranslation()
  const locale = i18n.language === 'en' ? 'en' : 'bn'   // the page's own language (the same one t() uses)
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['platform-page-guides'], queryFn: () => api.get('/platform/page-guides').then(r => r.data.data) })
  const [search, setSearch] = useState('')
  const [only, setOnly] = useState('')
  const [editing, setEditing] = useState(null)
  const rows = useMemo(() => {
    const written = new Map((q.data ?? []).map(g => [g.page_key, g]))
    const all = menuPages(locale).map(p => ({ ...p, guide: written.get(p.key) ?? null }))
    for (const [key, g] of written) if (!all.some(p => p.key === key)) all.push({ key, label: key, roles: [], guide: g })   // a written page outside today's menu
    return all.sort((a, b) => a.key.localeCompare(b.key))
  }, [q.data, locale])
  if (q.isPending) return <><PageHeader title={t('page_guides.title')} /><Loader type="table" /></>
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const needle = search.trim().toLowerCase()
  const shown = rows.filter(r => (!needle || r.key.includes(needle) || r.label.toLowerCase().includes(needle) || r.guide?.title_bn?.includes(search.trim()) || r.guide?.title_en?.toLowerCase().includes(needle))
    && (only !== 'empty' || !r.guide))
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('page_guides.title')} />
      <p className="text-sm text-content-muted">{t('page_guides.hint')}</p>
      <Card className="flex flex-col gap-3">
        <div className="grid gap-3 sm:grid-cols-3">
          <Input className="sm:col-span-2" type="search" aria-label={t('page_guides.search')} placeholder={t('page_guides.search')} value={search} onChange={e => setSearch(e.target.value)} />
          <Select aria-label={t('page_guides.filter_empty')} value={only} onChange={e => setOnly(e.target.value)}
            options={[{ value: '', label: t('page_guides.filter_all') }, { value: 'empty', label: t('page_guides.filter_empty') }]} />
        </div>
        {shown.length === 0 ? <EmptyState title={t('page_guides.none')} /> : (
          <ul className="flex flex-col divide-y divide-line" data-testid="page-guide-list">
            {shown.map(r => (
              <li key={r.key} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm" data-page={r.key}>
                <span className="flex flex-col">
                  <span className="font-medium" dir="auto">{r.guide ? (locale === 'en' ? r.guide.title_en : r.guide.title_bn) : r.label}</span>
                  <span className="text-content-muted"><span dir="ltr">/{r.key}</span>{r.roles.length > 0 && <> · {r.roles.map(x => t(`page_guides.roles.${x}`)).join(', ')}</>}</span>
                </span>
                <span className="flex items-center gap-3">
                  <span className={r.guide ? 'text-success' : 'text-content-muted'}>{r.guide ? t('page_guides.written') : t('page_guides.empty')}</span>
                  {r.guide && <span className="text-content-muted">{t('page_guides.version', { v: r.guide.version })} · {fmtDate(r.guide.updated_at, locale)}</span>}
                  <Button variant="secondary" onClick={() => setEditing(r)} data-action="edit-guide">{t('page_guides.edit')}</Button>
                </span>
              </li>
            ))}
          </ul>
        )}
      </Card>
      {editing && <GuideForm key={editing.key} page={editing} onDone={() => { setEditing(null); qc.invalidateQueries({ queryKey: ['platform-page-guides'] }) }} onCancel={() => setEditing(null)} />}
    </div>
  )
}

function GuideForm({ page, onDone, onCancel }) {
  const { t } = useTranslation()
  const g = page.guide ?? {}
  const [f, setF] = useState(Object.fromEntries(FIELDS.flatMap(k => ['bn', 'en'].map(l => [`${k}_${l}`, g[`${k}_${l}`] ?? '']))))
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const save = async e => {
    e.preventDefault(); setBusy(true); setErrors({})
    try {
      const { data } = await api.put(`/platform/page-guides/${page.key}`, f)
      useUiStore.getState().addToast(t('page_guides.saved', { v: data.data.version }))
      onDone()
    } catch (x) {
      const errs = x.response?.data?.errors
      if (errs) setErrors(Object.fromEntries(Object.entries(errs).map(([k, m]) => [k, m[0]])))
      else useUiStore.getState().addToast(t('page_guides.error'), 'error')
    } finally { setBusy(false) }
  }
  const field = (k, l) => {
    const name = `${k}_${l}`
    const p = { label: t(`page_guides.f_${k}`), value: f[name], onChange: e => setF({ ...f, [name]: e.target.value }), error: errors[name], name, dir: 'auto' }
    return k === 'title' ? <Input key={name} {...p} maxLength={150} /> : <Textarea key={name} {...p} rows={k === 'steps' ? 6 : 4} maxLength={5000} />
  }
  return (
    <Card>
      <form onSubmit={save} className="flex flex-col gap-3" noValidate data-testid="page-guide-form">
        <h2 className="font-semibold"><span dir="ltr">/{page.key}</span></h2>
        <div className="grid gap-4 md:grid-cols-2">
          {['bn', 'en'].map(l => <fieldset key={l} className="flex flex-col gap-3"><legend className="mb-1 font-medium">{t(`page_guides.${l}`)}</legend>{FIELDS.map(k => field(k, l))}</fieldset>)}
        </div>
        <div className="flex gap-2">
          <Button type="submit" loading={busy}>{t('page_guides.save')}</Button>
          <Button type="button" variant="ghost" onClick={onCancel}>{t('common.cancel')}</Button>
        </div>
      </form>
    </Card>
  )
}
