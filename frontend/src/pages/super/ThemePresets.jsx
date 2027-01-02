import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtNumber } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import PresetEditor from '../../theme/PresetEditor'
import ThemePreview from '../../theme/ThemePreview'

const KEY = ['super', 'theme-presets']

// D260 SAP.2 /super-admin/theme-presets (docs/THEMING.md): the ready-made looks - see, add, edit, switch off; delete only while
// no institution uses it (the server refuses it too)
export default function ThemePresets() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [edit, setEdit] = useState(undefined)        // undefined = closed, null = new, else the preset
  const q = useQuery({ queryKey: KEY, queryFn: () => api.get('/super/theme-presets').then(r => r.data) })
  const reload = () => qc.invalidateQueries({ queryKey: KEY })
  const remove = (p) => useUiStore.getState().openConfirm({
    title: t('tpre.delete_title', { name: p.name }), description: t('tpre.delete_text'), type: 'danger', confirmLabel: t('tpre.delete'),
    onConfirm: async () => {
      try { await api.delete(`/super/theme-presets/${p.id}`); useUiStore.getState().addToast(t('tpre.deleted'), 'success') }
      catch (e) { useUiStore.getState().addToast(e.response?.data?.message ?? t('tpre.failed'), 'error') }
      reload()
    },
  })
  const rows = q.data?.data ?? []
  return (
    <div className="flex flex-col gap-4" data-testid="theme-presets">
      <PageHeader title={t('tpre.title')} subtitle={t('tpre.subtitle')} actions={edit === undefined && q.data && <Button onClick={() => setEdit(null)}>{t('tpre.new')}</Button>} />
      {edit !== undefined && <PresetEditor key={edit?.id ?? 'new'} row={edit} meta={q.data.meta} onDone={() => { setEdit(undefined); reload() }} onCancel={() => setEdit(undefined)} />}
      {q.isPending ? <Loader type="table" /> : q.isError ? <ErrorState onRetry={q.refetch} /> : rows.length === 0 ? <EmptyState title={t('tpre.empty')} /> : (
        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {rows.map(p => (
            <li key={p.id} data-preset={p.key}>
              <Card className="flex h-full flex-col gap-3">
                <ThemePreview look={p} />
                <div className="flex flex-wrap items-center gap-2">
                  <h2 className="font-semibold" dir="auto">{p.name}</h2>
                  {!p.is_active && <span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs text-content-muted">{t('tpre.off')}</span>}
                  {p.is_premium && <span className="rounded-full bg-primary-soft px-2 py-0.5 text-xs text-primary-fg">{t('tpre.premium')}</span>}
                </div>
                {p.description && <p className="text-sm text-content-muted" dir="auto">{p.description}</p>}
                <p className="text-sm text-content-muted">{p.allowed_types?.length ? p.allowed_types.map(v => t(`dashboard.types.${v}`, { defaultValue: v })).join(', ') : t('tpre.all_types')}</p>
                <p className="text-sm">{p.institutions_count ? t('tpre.used', { n: fmtNumber(p.institutions_count, locale) }) : t('tpre.unused')}</p>
                <div className="mt-auto flex gap-2">
                  <Button variant="secondary" onClick={() => setEdit(p)}>{t('common.edit')}</Button>
                  {p.institutions_count === 0 && <Button variant="ghost" write onClick={() => remove(p)}>{t('tpre.delete')}</Button>}
                </div>
              </Card>
            </li>))}
        </ul>)}
    </div>
  )
}
