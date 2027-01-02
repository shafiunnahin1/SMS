import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useInstitutionStore } from '../../store/institutionStore'
import { fmtDate } from '../../i18n/format'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { Textarea } from '../../components/FormField'
import { ErrorState } from '../../components/StateViews'
import LegalText from './LegalText'
import { parseLegal } from './renderLegal'
import { legalValues, platformText } from './legalSource'

const DOCS = ['privacy', 'terms']
const start = (text) => text.replace(/^<!--.*-->\s*/, '').trim()

// D379 LGL.1: the institution's admin writes the privacy policy and the terms here. They start with the platform's text; "Save draft" keeps
// a draft only this page shows, "Publish" puts it on /privacy or /terms. Outside the general settings' own form: it is saved by itself.
export default function LegalTextsCard() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['settings', 'legal'], refetchOnWindowFocus: false, queryFn: async () => {
    const d = (await api.get('/admin/settings/legal')).data.data
    // never written: the platform's starting text; an English text left empty on purpose stays empty
    for (const doc of DOCS) if (!d[doc].bn) { d[doc].bn = start(await platformText(doc, 'bn')); d[doc].en = start(await platformText(doc, 'en')) }
    return d
  } })
  return (
    <Card className="flex flex-col gap-4" data-testid="legal-texts">
      <div className="flex flex-col gap-1">
        <h2 className="font-semibold">{t('legal.edit_title')}</h2>
        <p className="text-sm text-content-muted">{t('legal.edit_hint')}</p>
        <p className="text-sm text-content-muted">{t('legal.edit_format', { name_tag: '{{institution_name}}', contact_tag: '{{contact}}' })}</p>
        <p className="text-sm rounded-token p-3 bg-amber-100 text-amber-800" role="note">{t('legal.own_risk')}</p>
      </div>
      {q.isPending ? <Loader type="skeleton" rows={6} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : DOCS.map(doc => <Editor key={doc} doc={doc} data={q.data[doc]} />)}
    </Card>
  )
}

function Editor({ doc, data }) {
  const { t, i18n } = useTranslation()
  const qc = useQueryClient()
  const addToast = useUiStore(s => s.addToast)
  const institution = useInstitutionStore(s => s.institution)
  const [v, setV] = useState({ bn: data.bn ?? '', en: data.en ?? '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(null)
  const [preview, setPreview] = useState(false)
  const send = async (publish) => {
    setBusy(publish ? 'publish' : 'save'); setErrors({})
    try {
      const body = { bn: v.bn.trim() || null, en: v.en.trim() || null }
      await (publish ? api.post(`/admin/settings/legal/${doc}/publish`, body) : api.put(`/admin/settings/legal/${doc}`, body))
      addToast(t(publish ? 'legal.published' : 'legal.saved'), 'success')
      qc.invalidateQueries({ queryKey: ['settings', 'legal'] }); qc.invalidateQueries({ queryKey: ['legal', doc] })
    } catch (e) { setErrors(e.response?.data?.errors ?? {}) } finally { setBusy(null) }
  }
  const area = (l) => <Textarea rows={14} maxLength={20000} name={`${doc}_${l}`} label={t(`legal.text_${l}`)} hint={l === 'en' ? t('legal.en_hint') : undefined} error={errors[l]?.[0]} value={v[l]} onChange={e => setV(x => ({ ...x, [l]: e.target.value }))} />
  return (
    <section className="flex flex-col gap-3 pt-3 [border-top:1px_solid_var(--line)]" data-testid={`legal-edit-${doc}`} aria-label={t(`legal.${doc}`)}>
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h3 className="font-medium">{t(`legal.${doc}`)}</h3>
        <a href={`/${doc}`} target="_blank" rel="noreferrer" className="text-sm text-primary-fg underline">{t('legal.open')}</a>
      </div>
      <p className="text-sm text-content-muted">{data.published_at ? t('legal.last', { date: fmtDate(data.published_at, i18n.language), by: data.published_by ?? '—', interpolation: { escapeValue: false } }) : t('legal.never')}
        {data.published_at && data.changed ? ` · ${t('legal.pending')}` : ''}</p>
      <div className="grid gap-3 lg:grid-cols-2">{area('bn')}{area('en')}</div>
      {preview && <div className="grid gap-3 lg:grid-cols-2" data-testid={`legal-preview-${doc}`}>
        {['bn', 'en'].map(l => <article key={l} className="flex max-h-96 flex-col gap-3 overflow-y-auto rounded-token p-4 [border:1px_solid_var(--line)]"><LegalText blocks={parseLegal(v[l], legalValues(institution, l)).blocks} /></article>)}
      </div>}
      <div className="flex flex-wrap justify-end gap-2">
        <Button type="button" variant="ghost" aria-expanded={preview} onClick={() => setPreview(p => !p)}>{t('legal.preview')}</Button>
        <Button type="button" variant="secondary" loading={busy === 'save'} disabled={Boolean(busy)} write data-action={`save-${doc}`} onClick={() => send(false)}>{t('legal.save_draft')}</Button>
        <Button type="button" loading={busy === 'publish'} disabled={Boolean(busy)} write data-action={`publish-${doc}`} onClick={() => send(true)}>{t('legal.publish')}</Button>
      </div>
    </section>
  )
}
