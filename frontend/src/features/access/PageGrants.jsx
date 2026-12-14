import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { MENU } from '../../nav/menu'
import { navLabel } from '../../i18n'
import { useTerms } from '../../hooks/useTerms'
import api from '../../api/axios'
import Card from '../../components/Card'
import Button from '../../components/Button'

// D312 (2) DLG.4: the admin menu as it is (same groups, same names); the admin ticks the pages this person may work on as admin.
// A group tick ticks its pages, "all pages" ticks every grantable page. Pages the server never grants are not shown.
// D323 EXM.1: "ফলাফল" joined "পরীক্ষা ও ফলাফল", so its grant key rides with the exams page (the server keeps both keys)
const JOINED = { exams: ['results'] }
const shown = (keys) => keys.filter(k => !Object.values(JOINED).flat().includes(k))
const withJoined = (keys) => keys.flatMap(k => [k, ...(JOINED[k] ?? [])])

export default function PageGrants({ groups, person, run }) {
  const { t, i18n } = useTranslation()
  const term = useTerms()
  const label = (l) => (l && typeof l === 'object' && l.term ? term(l.term) : navLabel(l, i18n.language))
  const [picked, setPicked] = useState(null)   // null = the saved pages
  const pages = picked ?? withJoined(person.pages.includes('results') ? [...person.pages, 'exams'] : person.pages)
  const menu = Object.fromEntries(MENU.admin.flatMap(g => [[g.key, g], ...(g.children ?? []).map(c => [c.key, c])]))
  const all = Object.values(groups).flat()
  const has = (k) => pages.includes(k)
  const set = (keys, on) => { const ks = withJoined(keys); setPicked(on ? [...new Set([...pages, ...ks])] : pages.filter(k => !ks.includes(k))) }
  const save = () => run(() => api.put(`/admin/users/${person.user_id}/page-grants`, { pages: all.filter(has) })).then(() => setPicked(null))
  return (
    <Card className="flex flex-col gap-3" data-testid="page-grants">
      <h2 className="font-semibold">{t('access.pages.title')}</h2>
      <p className="text-sm text-content-muted">{t('access.pages.hint')}</p>
      <label className="flex items-center gap-2 text-sm font-medium">
        <input type="checkbox" className="h-4 w-4 accent-[var(--color-primary)]" checked={all.every(has)} onChange={e => set(all, e.target.checked)} />
        {t('access.pages.all')}
      </label>
      {Object.entries(groups).map(([g, keys]) => (
        <div key={g} className="flex flex-col gap-1">
          <label className="flex items-center gap-2 text-sm font-medium">
            <input type="checkbox" className="h-4 w-4 accent-[var(--color-primary)]" checked={shown(keys).every(has)} onChange={e => set(keys, e.target.checked)} />
            {label(menu[g]?.label ?? g)}
          </label>
          <div className="grid gap-1 sm:grid-cols-3 px-6">
            {shown(keys).map(k => (
              <label key={k} className="flex items-center gap-2 text-sm">
                <input type="checkbox" className="h-4 w-4 accent-[var(--color-primary)]" checked={has(k)} onChange={e => set([k], e.target.checked)} />
                {label(menu[k]?.label ?? k)}
              </label>
            ))}
          </div>
        </div>
      ))}
      <div><Button onClick={save} disabled={picked === null}>{t('access.pages.save')}</Button></div>
    </Card>
  )
}
