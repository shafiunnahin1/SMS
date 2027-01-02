import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { MENU } from '../../nav/menu'
import { navLabel } from '../../i18n'
import { useTerms } from '../../hooks/useTerms'
import api from '../../api/axios'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { Select } from '../../components/FormField'

// D312 (2) DLG.4 + D322 ACC.2: the admin menu as it is (same groups, same names); per page the admin picks none / view / edit.
// A group choice sets its pages, "all pages" sets every grantable page. Pages the server never grants are not shown.
// D323 EXM.1: "ফলাফল" joined "পরীক্ষা ও ফলাফল", so its grant key rides with the exams page (the server keeps both keys)
const JOINED = { exams: ['results'] }
const hidden = Object.values(JOINED).flat()
const shown = (keys) => keys.filter(k => !hidden.includes(k))
const LEVELS = ['', 'view', 'edit']

const saved = (person) => {
  const out = {}
  for (const k of person.pages) out[k] = person.access?.[k] ?? 'edit'
  if (out.results && !out.exams) out.exams = out.results
  for (const [k, js] of Object.entries(JOINED)) for (const j of js) { if (out[k]) out[j] = out[k]; else delete out[j] }
  return out
}

export default function PageGrants({ groups, person, run }) {
  const { t, i18n } = useTranslation()
  const term = useTerms()
  const label = (l) => (l && typeof l === 'object' && l.term ? term(l.term) : navLabel(l, i18n.language))
  const [picked, setPicked] = useState(null)   // null = the saved choices
  const cur = picked ?? saved(person)
  const menu = Object.fromEntries(MENU.admin.flatMap(g => [[g.key, g], ...(g.children ?? []).map(c => [c.key, c])]))
  const all = Object.values(groups).flat()
  const same = (keys) => { const v = shown(keys).map(k => cur[k] ?? ''); return v.every(x => x === v[0]) ? v[0] : 'mixed' }
  const set = (keys, level) => {
    const next = { ...cur }
    for (const k of keys.flatMap(k => [k, ...(JOINED[k] ?? [])])) { if (level) next[k] = level; else delete next[k] }
    setPicked(next)
  }
  const options = (mixed) => [...(mixed ? [{ value: 'mixed', label: t('access.pages.mixed') }] : []), ...LEVELS.map(v => ({ value: v, label: t(`access.pages.level.${v || 'none'}`) }))]
  const pick = (keys, name) => {
    const v = same(keys)
    return <Select aria-label={name} value={v} onChange={e => e.target.value !== 'mixed' && set(keys, e.target.value)} options={options(v === 'mixed')} />
  }
  const save = () => {
    const pages = all.filter(k => cur[k])
    return run(() => api.put(`/admin/users/${person.user_id}/page-grants`, { pages, access: Object.fromEntries(pages.map(k => [k, cur[k]])) })).then(() => setPicked(null))
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="page-grants">
      <h2 className="font-semibold">{t('access.pages.title')}</h2>
      <p className="text-sm text-content-muted">{t('access.pages.hint')}</p>
      <div className="grid gap-2 sm:grid-cols-3 items-center text-sm font-medium">
        <span>{t('access.pages.all')}</span>{pick(all, t('access.pages.all'))}
      </div>
      {Object.entries(groups).map(([g, keys]) => (
        <div key={g} className="flex flex-col gap-1" data-testid={`grant-group-${g}`}>
          <div className="grid gap-2 sm:grid-cols-3 items-center text-sm font-medium">
            <span>{label(menu[g]?.label ?? g)}</span>{pick(keys, label(menu[g]?.label ?? g))}
          </div>
          {shown(keys).length > 1 && shown(keys).map(k => (
            <div key={k} className="grid gap-2 sm:grid-cols-3 items-center text-sm px-6" data-testid={`grant-page-${k}`}>
              <span>{label(menu[k]?.label ?? k)}</span>{pick([k], label(menu[k]?.label ?? k))}
            </div>
          ))}
        </div>
      ))}
      <div><Button onClick={save} disabled={picked === null}>{t('access.pages.save')}</Button></div>
    </Card>
  )
}
