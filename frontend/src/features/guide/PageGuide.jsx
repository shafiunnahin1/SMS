import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useLocation } from 'react-router-dom'
import { HelpCircle } from 'lucide-react'
import Card from '../../components/Card'
import Button from '../../components/Button'
import DirIcon from '../../components/DirIcon'

// D317 (G) GDE.1: a short guide on an admin page - steps, the page before and after, common mistakes.
// Each page lists its neighbours by guide key; the link follows the area the user is in (admin or teacher).
const PAGES = {
  exams: { admin: 'exams', teacher: 'exams' },
  marks: { admin: 'exams', teacher: 'marks' },
  results: { admin: 'exams/results' },
  next_year: { admin: 'academic/next-year' },
  roll_setup: { admin: 'academic/roll-setup', teacher: 'roll-setup' },
  year_sections: { admin: 'academic/year-sections', teacher: 'year-sections' },
}
export const GUIDES = {
  exams: { prev: null, next: 'marks', steps: 3, mistakes: 2 },
  marks: { prev: 'exams', next: 'results', steps: 3, mistakes: 2 },
  results: { prev: 'marks', next: 'next_year', steps: 3, mistakes: 2 },
  next_year: { prev: 'results', next: 'roll_setup', steps: 4, mistakes: 3 },
  roll_setup: { prev: 'next_year', next: 'year_sections', steps: 4, mistakes: 3 },
  year_sections: { prev: 'roll_setup', next: null, steps: 3, mistakes: 2 },
}

function PageLink({ page, icon, label }) {
  const { t } = useTranslation()
  const area = useLocation().pathname.split('/')[1]
  const path = PAGES[page]?.[area]
  const text = <>{label}: {t(`guide.${page}.title`)}</>
  if (!path) return <span className="text-sm text-content-muted">{text}</span>
  return <Link to={`/${area}/${path}`} className="inline-flex items-center gap-1 text-sm text-primary-fg underline">
    {icon === 'prev' && <DirIcon icon="prev" className="h-4 w-4" />}{text}{icon === 'next' && <DirIcon icon="next" className="h-4 w-4" />}</Link>
}

export default function PageGuide({ page }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const g = GUIDES[page]
  if (!g) return null
  const list = (kind, n) => Array.from({ length: n }, (_, i) => t(`guide.${page}.${kind}${i + 1}`))
  return (
    <div className="flex flex-col gap-2">
      <div><Button variant="ghost" onClick={() => setOpen(!open)} aria-expanded={open}><HelpCircle aria-hidden="true" className="h-4 w-4" />{t(open ? 'guide.hide' : 'guide.show')}</Button></div>
      {open && <Card className="flex flex-col gap-3" data-testid="page-guide">
        <div>
          <h2 className="font-semibold">{t('guide.steps')}</h2>
          <ol className="list-decimal list-inside text-sm flex flex-col gap-1">{list('step', g.steps).map(s => <li key={s}>{s}</li>)}</ol>
        </div>
        <div>
          <h2 className="font-semibold">{t('guide.mistakes')}</h2>
          <ul className="list-disc list-inside text-sm flex flex-col gap-1">{list('mistake', g.mistakes).map(s => <li key={s}>{s}</li>)}</ul>
        </div>
        <div className="flex flex-wrap justify-between gap-2">
          {g.prev ? <PageLink page={g.prev} icon="prev" label={t('guide.prev')} /> : <span />}
          {g.next && <PageLink page={g.next} icon="next" label={t('guide.next')} />}
        </div>
      </Card>}
    </div>
  )
}
