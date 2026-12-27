import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import PageHeader from '../components/PageHeader'
import Card from '../components/Card'
import Button from '../components/Button'
import Loader from '../components/Loader'
import { ErrorState } from '../components/StateViews'
import LookFields from './LookFields'
import ThemePreview from './ThemePreview'
import { PALETTES, SHOWN_TOKENS, tooLight } from './palettes'

const KEY = ['admin', 'theme']
const BRAND = ['primary_color', 'secondary_color', 'accent_color', 'theme_mode']
const toast = (m, type) => useUiStore.getState().addToast(m, type)

/** Only what differs is sent. The menu style takes the page pack along, because the two must fit each other */
function changes(theme, look) {
  const out = []
  const brand = Object.fromEntries(BRAND.filter(k => look[k] !== theme[k]).map(k => [k, look[k]]))
  const tokens = Object.fromEntries(SHOWN_TOKENS.filter(k => look.tokens[k] !== theme.tokens[k]).map(k => [k, look.tokens[k]]))
  if (Object.keys(brand).length) out.push(['/admin/theme', brand])
  if (look.layout_key !== theme.layout_key) out.push(['/admin/theme/layout', { layout_key: look.layout_key, ui_pack: look.ui_pack }])
  else if (look.ui_pack !== theme.ui_pack) out.push(['/admin/theme/pack', { ui_pack: look.ui_pack }])
  if (Object.keys(tokens).length) out.push(['/admin/theme/tokens', { tokens }])
  return out
}

function LookForm({ data, onChanged, onBack }) {
  const { t } = useTranslation()
  const { theme } = data
  const [look, setLook] = useState(theme)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const todo = changes(theme, look)
  const { layout_key, ui_pack, tokens } = data.overrides
  const preset = data.presets.find(p => p.key === theme.preset_key)
  const own = preset && (layout_key || ui_pack || Object.keys(tokens ?? {}).length > 0 || BRAND.some(k => theme[k] !== preset[k]))
  const save = async (e) => {
    e.preventDefault()
    setBusy(true); setErrors({})
    let sent = 0
    try {
      for (const [url, body] of todo) { await api.put(url, body); sent++ }
      toast(t('common.saved'), 'success')
      await onChanged()
    } catch (err) {
      const found = Object.entries(err.response?.data?.errors ?? {})
      setErrors(Object.fromEntries(found.map(([k, m]) => [k.split('.')[0], m[0]])))
      if (!found.length) toast(err.response?.data?.message ?? t('tpre.failed'), 'error')
      if (sent) await onChanged(true)
    } finally { setBusy(false) }
  }
  return (
    <Card>
      <form onSubmit={save} noValidate className="flex flex-col gap-4" data-testid="look-form">
        <div><h2 className="font-semibold">{t('look.own')}</h2><p className="text-sm text-content-muted">{t('look.own_hint')}</p></div>
        <div className="grid gap-4 lg:grid-cols-[2fr_1fr]">
          <div className="flex min-w-0 flex-col gap-4">
            <fieldset className="flex flex-wrap gap-2">
              <legend className="mb-1 text-sm font-medium">{t('look.palettes')}</legend>
              {PALETTES.map(({ key, ...c }) => {
                const on = Object.keys(c).every(k => look[k]?.toUpperCase() === c[k])
                return (
                  <button key={key} type="button" aria-pressed={on} data-palette={key} onClick={() => setLook(p => ({ ...p, ...c }))}
                    className={`inline-flex h-9 items-center gap-2 rounded-token px-3 text-sm ${on ? 'bg-primary-soft [border:1px_solid_var(--color-primary)]' : 'bg-surface [border:1px_solid_var(--line)]'}`}>
                    <span aria-hidden="true" className="flex">{Object.values(c).map(v => <span key={v} className="h-4 w-4" style={{ background: v }} />)}</span>{t(`look.palette.${key}`)}
                  </button>)
              })}
            </fieldset>
            <div className="grid content-start gap-3 sm:grid-cols-2">
              <LookFields look={look} setLook={setLook} layouts={data.layouts} packs={data.available_packs} tokens={data.token_values} errors={errors} />
            </div>
            {tooLight(look.primary_color) && <p role="note" className="rounded-token bg-primary-soft p-3 text-sm">{t('look.light')}</p>}
            {errors.tokens && <p className="text-xs text-red-600">{errors.tokens}</p>}
          </div>
          <div className="flex flex-col gap-1 lg:sticky lg:top-4 lg:self-start" data-noprint><p className="text-sm font-medium">{t('tpre.preview')}</p><ThemePreview look={look} /></div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button type="submit" write loading={busy} disabled={!todo.length}>{t('common.save')}</Button>
          {todo.length > 0 && <Button variant="ghost" onClick={() => { setLook(theme); setErrors({}) }}>{t('common.cancel')}</Button>}
          {own && <Button variant="secondary" write onClick={() => onBack(preset)}>{t('look.back')}</Button>}
        </div>
        <Link to="/admin/settings/website" className="w-fit text-sm text-primary-fg underline">{t('look.logo')}</Link>
      </form>
    </Card>
  )
}

// D374 THM.1, the whole of /admin/settings/appearance (docs/THEMING.md "Settings → Appearance"): the institution's look - a ready preset, and its own
// menu style, colours and look on top of it. "Premium" is a label only; every institution has the whole page.
export default function ThemeEditor() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [version, setVersion] = useState(0)
  const q = useQuery({ queryKey: KEY, queryFn: () => api.get('/admin/theme').then(r => r.data.data) })
  const changed = async (keepForm = false) => {
    await qc.invalidateQueries({ queryKey: KEY })
    if (!keepForm) setVersion(n => n + 1)
    await useInstitutionStore.getState().loadBootstrap()
  }
  const apply = (p, back) => useUiStore.getState().openConfirm({
    title: t(back ? 'look.back_title' : 'look.choose_title', { name: p.name }), description: t(back ? 'look.back_text' : 'look.choose_text'), confirmLabel: t(back ? 'look.back' : 'look.choose'),
    onConfirm: async () => {
      try { await api.post('/admin/theme/preset', { preset_key: p.key }) }
      catch (e) { toast(e.response?.data?.message ?? t('tpre.failed'), 'error'); return }
      toast(t('common.saved'), 'success')
      await changed()
    },
  })
  return (
    <div className="flex flex-col gap-4" data-testid="appearance">
      <PageHeader title={t('look.title')} subtitle={t('look.subtitle')} />
      {q.isPending ? <Loader type="skeleton" rows={6} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : <>
        <LookForm key={version} data={q.data} onChanged={changed} onBack={p => apply(p, true)} />
        <section className="flex flex-col gap-3">
          <div><h2 className="font-semibold">{t('look.presets')}</h2><p className="text-sm text-content-muted">{t('look.presets_hint')}</p></div>
          <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {q.data.presets.map(p => (
              <li key={p.key} data-preset={p.key}>
                <Card className="flex h-full flex-col gap-3">
                  <div data-noprint><ThemePreview look={p} /></div>
                  <div className="flex flex-wrap items-center gap-2">
                    <h3 className="font-semibold" dir="auto">{p.name}</h3>
                    {p.is_premium && <span className="rounded-full bg-primary-soft px-2 py-0.5 text-xs text-primary-fg">{t('tpre.premium')}</span>}
                  </div>
                  {p.description && <p className="text-sm text-content-muted" dir="auto">{p.description}</p>}
                  <div className="mt-auto">{p.key === q.data.theme.preset_key
                    ? <p className="text-sm font-medium text-primary-fg">{t('look.current')}</p>
                    : <Button variant="secondary" write onClick={() => apply(p, false)}>{t('look.choose')}</Button>}</div>
                </Card>
              </li>))}
          </ul>
        </section>
      </>}
    </div>
  )
}
