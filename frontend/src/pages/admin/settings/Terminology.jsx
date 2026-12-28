import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useInstitutionStore } from '../../../store/institutionStore'
import { useUiStore } from '../../../store/uiStore'
import { useLocale } from '../../../ui/I18nProvider'
import { LOCALES } from '../../../i18n/locales'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import { ErrorState } from '../../../components/StateViews'
import { Input } from '../../../components/FormField'

const KEY = ['admin', 'terminology']

function TermsForm({ data, onSaved }) {
  const { t } = useTranslation()
  const { locale, enabled } = useLocale()
  const langs = Object.keys(LOCALES).filter(l => enabled.includes(l))
  const [words, setWords] = useState(() => structuredClone(data.overrides ?? {}))      // also holds the languages not shown, so a save keeps them
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const put = (key, l, v) => setWords(w => ({ ...w, [key]: { ...w[key], [l]: v } }))
  const own = Object.values(words).some(byLang => langs.some(l => byLang?.[l]?.trim()))
  const clear = () => setWords(w => Object.fromEntries(Object.entries(w).map(([k, v]) => [k, { ...v, ...Object.fromEntries(langs.map(l => [l, ''])) }])))
  const save = async (e) => {
    e.preventDefault()
    setBusy(true); setErrors({})
    try {
      const { data: r } = await api.put('/admin/settings/terminology', { terminology: words })
      useUiStore.getState().addToast(r.message ?? t('common.saved'), 'success')
      await onSaved(r.data)
    } catch (err) { setErrors(Object.fromEntries(Object.entries(err.response?.data?.errors ?? {}).map(([k, m]) => [k, m[0]]))) } finally { setBusy(false) }
  }
  return (
    <form onSubmit={save} noValidate className="flex flex-col gap-4" data-testid="terms-form">
      {Object.entries(data.defaults).map(([key, byLang]) => (
        <Card key={key} className="flex flex-col gap-3" data-term={key}>
          <div>
            <h2 className="font-semibold">{byLang[locale] ?? byLang.bn}</h2>
            <p className="text-sm text-content-muted">{t(`trm.about.${key}`, { defaultValue: '' })}</p>
          </div>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {langs.map(l => (
              <Input key={l} label={LOCALES[l].label} name={`${key}.${l}`} dir={LOCALES[l].dir} lang={l} maxLength={50} placeholder={byLang[l]} hint={t('trm.default', { word: byLang[l] })}
                value={words[key]?.[l] ?? ''} onChange={e => put(key, l, e.target.value)} error={errors[`terminology.${key}.${l}`]} />
            ))}
          </div>
        </Card>
      ))}
      <div className="flex flex-wrap gap-2">
        <Button type="submit" write loading={busy}>{t('common.save')}</Button>
        <Button variant="secondary" disabled={!own} onClick={clear}>{t('trm.clear')}</Button>
      </div>
    </form>
  )
}

// D374 TERM.1 /admin/settings/terminology (docs/modules/institution-types.md "Terminology"): the institution's own words; an empty
// field = the default of its type. The new words show on every page at once, because /bootstrap is read again.
export default function Terminology() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const loadBootstrap = useInstitutionStore(s => s.loadBootstrap)
  const [saves, setSaves] = useState(0)
  const q = useQuery({ queryKey: KEY, queryFn: () => api.get('/admin/settings/terminology').then(r => r.data.data) })
  const saved = async (data) => { qc.setQueryData(KEY, data); setSaves(n => n + 1); await loadBootstrap() }
  return (
    <div className="flex flex-col gap-4" data-testid="terminology">
      <PageHeader title={t('trm.title')} subtitle={t('trm.subtitle')} />
      {q.isPending ? <Loader type="skeleton" rows={6} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : <TermsForm key={saves} data={q.data} onSaved={saved} />}
    </div>
  )
}
