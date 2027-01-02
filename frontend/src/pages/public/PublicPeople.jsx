import { achieverText } from '../../features/achievers/achieverText'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import Card from '../../components/Card'
import Loader from '../../components/Loader'
import BlankAvatar from '../../components/BlankAvatar'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState } from '../../components/StateViews'
import { PublicLayout } from './PublicSite'

// D286 WEB.2: the public site's people pages - teacher cards (D292 (3) fields), founders and the managing committee, former teachers
// and staff (their own menu), successful students and approved parent comments. Only what the server sends is shown.
const get = (url, params) => api.get(url, params ? { params } : undefined).then(r => r.data.data)

function Photo({ url, gender, name }) {
  const [broken, setBroken] = useState(false)
  if (!url || broken) return <BlankAvatar gender={gender} label={name} />
  return <img src={url} alt={name} loading="lazy" className="h-20 w-20 rounded-full object-cover" onError={() => setBroken(true)} />
}

function Page({ title, query, empty, testid, children }) {
  return (
    <PublicLayout>
      <h1 className="text-2xl font-semibold">{title}</h1>
      {query.isPending ? <Loader type="skeleton" rows={4} /> : query.isError || !query.data?.length ? <EmptyState title={empty} />
        : <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-testid={testid}>{query.data.map(children)}</div>}
    </PublicLayout>
  )
}

const years = (p) => [p.year_from, p.year_to].filter(Boolean).join(' - ')

export function PublicTeachers() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['public', 'teachers'], retry: false, queryFn: () => get('/public/teachers') })
  return (
    <Page title={t('site_people.teachers')} query={q} empty={t('site_people.none')} testid="public-teachers">
      {(c) => (
        <Card key={c.id} className="flex flex-col items-center gap-2 text-center">
          <Photo url={c.photo_url} gender={c.gender} name={c.name} />
          <p className="font-semibold" dir="auto">{c.name}</p>
          {c.designation && <p className="text-sm text-content-muted" dir="auto">{c.designation}</p>}
          {c.subjects?.length > 0 && <p className="text-sm" dir="auto">{c.subjects.join(', ')}</p>}
          {c.qualification && <p className="text-sm" dir="auto">{c.qualification}</p>}
          {c.bio && <p className="text-sm text-content-muted" dir="auto">{c.bio}</p>}
          {c.email && <a className="text-sm underline" href={`mailto:${c.email}`}><Ltr>{c.email}</Ltr></a>}
          {c.phone && <a className="text-sm underline" href={`tel:${c.phone}`}><Ltr>{c.phone}</Ltr></a>}
        </Card>
      )}
    </Page>
  )
}

function PeopleCards({ kind, title }) {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['public', 'people', kind ?? 'all'], retry: false, queryFn: () => get('/public/people', kind ? { kind } : null) })
  return (
    <Page title={title} query={q} empty={t('site_people.none')} testid={`public-people-${kind ?? 'all'}`}>
      {(p) => (
        <Card key={p.id} className="flex flex-col items-center gap-2 text-center">
          <Photo url={p.photo_url} name={p.name} />
          <p className="font-semibold" dir="auto">{p.name}</p>
          {p.kind !== 'former_staff' && <p className="text-xs text-content-muted">{t(`site_people.kind.${p.kind}`)}</p>}
          {p.position && <p className="text-sm" dir="auto">{p.position}</p>}
          {years(p) && <Ltr className="text-sm text-content-muted">{years(p)}</Ltr>}
          {p.bio && <p className="text-sm text-content-muted" dir="auto">{p.bio}</p>}
        </Card>
      )}
    </Page>
  )
}

export function PublicFounders() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['public', 'people', 'founders-committee'], retry: false,
    queryFn: async () => [...await get('/public/people', { kind: 'founder' }), ...await get('/public/people', { kind: 'committee' })] })
  return (
    <Page title={t('site_people.founders')} query={q} empty={t('site_people.none')} testid="public-founders">
      {(p) => (
        <Card key={p.id} className="flex flex-col items-center gap-2 text-center">
          <Photo url={p.photo_url} name={p.name} />
          <p className="font-semibold" dir="auto">{p.name}</p>
          <p className="text-xs text-content-muted">{t(`site_people.kind.${p.kind}`)}</p>
          {p.position && <p className="text-sm" dir="auto">{p.position}</p>}
          {years(p) && <Ltr className="text-sm text-content-muted">{years(p)}</Ltr>}
          {p.bio && <p className="text-sm text-content-muted" dir="auto">{p.bio}</p>}
        </Card>
      )}
    </Page>
  )
}

export function PublicFormerStaff() {
  const { t } = useTranslation()
  return <PeopleCards kind="former_staff" title={t('site_people.former')} />
}

export function PublicAchievers() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['public', 'achievers'], retry: false, queryFn: () => get('/public/achievers') })
  return (
    <Page title={t('site_people.achievers')} query={q} empty={t('site_people.none')} testid="public-achievers">
      {(a) => (
        <Card key={a.id} className="flex flex-col items-center gap-2 text-center">
          <Photo url={a.photo_url} name={a.name} />
          <p className="font-semibold" dir="auto">{a.name}</p>
          <p className="text-sm" dir="auto">{achieverText(a, t)}</p>
          <Ltr className="text-sm text-content-muted">{a.year}</Ltr>
        </Card>
      )}
    </Page>
  )
}

export function PublicTestimonials() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['public', 'testimonials'], retry: false, queryFn: () => get('/public/testimonials') })
  return (
    <Page title={t('site_people.testimonials')} query={q} empty={t('site_people.none')} testid="public-testimonials">
      {(c) => (
        <Card key={c.id} className="flex flex-col gap-2">
          <p dir="auto">“{c.comment}”</p>
          <p className="text-sm text-content-muted" dir="auto">{c.class_label ? t('site_people.guardian_of', { label: c.class_label }) : t('site_people.guardian')}</p>
        </Card>
      )}
    </Page>
  )
}
