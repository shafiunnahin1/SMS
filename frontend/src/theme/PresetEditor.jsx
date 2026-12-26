import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import Card from '../components/Card'
import Button from '../components/Button'
import { Input, Select } from '../components/FormField'
import ThemePreview from './ThemePreview'

// The font and dashboard tokens change nothing on screen today (D252: one font for the whole project), so they are not offered;
// a preset that carries them keeps them.
const SHOWN_TOKENS = ['radius', 'density', 'card_style', 'sidebar_style', 'table_style', 'login_template']
const HEX = /^#[0-9A-Fa-f]{6}$/

const blank = (meta) => ({ key: '', name: '', description: '', layout_key: 'sidebar-classic', ui_pack: 'classic', primary_color: '#185FA5', secondary_color: '#0F6E56',
  accent_color: '#E67E22', theme_mode: 'light', tokens: meta.default_tokens, allowed_types: [], is_premium: false, is_active: true, sort_order: 0 })

// D260 SAP.2: one preset's form with a live preview; `row` null = a new one
export default function PresetEditor({ row, meta, onDone, onCancel }) {
  const { t, i18n } = useTranslation()
  const [f, setF] = useState(() => (row ? { ...row, description: row.description ?? '', allowed_types: row.allowed_types ?? [] } : blank(meta)))
  const [errors, setErrors] = useState({})
  const box = useRef(null)
  useEffect(() => { box.current?.scrollIntoView?.({ block: 'start' }) }, [])      // opened from a card far down the page
  const [busy, setBusy] = useState(false)
  const put = (k, v) => setF(p => ({ ...p, [k]: v }))
  const packs = meta.packs.filter(p => p.layouts.includes(f.layout_key)).map(p => ({ value: p.key, label: p.label[i18n.language === 'en' ? 'en' : 'bn'] }))
  if (row && !meta.packs.some(p => p.key === row.ui_pack)) packs.push({ value: row.ui_pack, label: t('tpre.pack_pending', { key: row.ui_pack }) })
  const setLayout = (v) => setF(p => ({ ...p, layout_key: v, ui_pack: meta.packs.some(k => k.key === p.ui_pack && !k.layouts.includes(v)) ? 'classic' : p.ui_pack }))
  const options = (list, group) => list.map(v => ({ value: v, label: t(`tpre.${group}.${v}`) }))
  const submit = async (e) => {
    e.preventDefault()
    setBusy(true); setErrors({})
    const { id, key, institutions_count: _used, ...body } = f
    body.sort_order = Number(body.sort_order || 0)
    try {
      if (id) await api.put(`/super/theme-presets/${id}`, body)
      else await api.post('/super/theme-presets', { ...body, key: key.trim() })
      useUiStore.getState().addToast(t('common.saved'), 'success')
      onDone()
    } catch (err) {
      const found = Object.entries(err.response?.data?.errors ?? {})
      setErrors(Object.fromEntries(found.map(([k, m]) => [k.split('.')[0], m[0]])))
      if (!found.length) useUiStore.getState().addToast(err.response?.data?.message ?? t('tpre.failed'), 'error')
    } finally { setBusy(false) }
  }
  const colour = (k, label) => (
    <div className="flex items-start gap-2">
      <input type="color" aria-label={t(`tpre.${label}`)} value={HEX.test(f[k]) ? f[k] : '#000000'} onChange={e => put(k, e.target.value.toUpperCase())} className="mt-6 h-10 w-12 shrink-0 cursor-pointer rounded-token bg-surface p-1 [border:1px_solid_var(--line)]" />
      <Input label={t(`tpre.${label}`)} name={k} ltr maxLength={7} value={f[k]} onChange={e => put(k, e.target.value.trim())} error={errors[k]} className="min-w-0 flex-1" />
    </div>
  )
  const tick = (k) => <label className="flex items-center gap-2 text-sm"><input type="checkbox" name={k} checked={f[k]} onChange={e => put(k, e.target.checked)} />{t(`tpre.${k}`)}</label>
  return (
    <Card>
      <form ref={box} onSubmit={submit} noValidate className="flex scroll-mt-6 flex-col gap-4" data-testid="preset-form">
        <h2 className="font-semibold">{row ? t('tpre.edit_title', { name: row.name }) : t('tpre.new')}</h2>
        {row?.institutions_count > 0 && <p className="rounded-token bg-primary-soft p-3 text-sm" role="note">{t('tpre.live_note', { n: row.institutions_count })}</p>}
        <div className="grid gap-4 lg:grid-cols-[2fr_1fr]">
          <div className="grid content-start gap-3 sm:grid-cols-2">
            <Input label={t('tpre.name')} name="name" maxLength={100} value={f.name} onChange={e => put('name', e.target.value)} error={errors.name} />
            <Input label={t('tpre.key')} name="key" ltr maxLength={50} disabled={Boolean(row)} value={f.key} onChange={e => put('key', e.target.value)} hint={row ? undefined : t('tpre.key_hint')} error={errors.key} />
            <Input label={t('tpre.description')} name="description" maxLength={255} value={f.description} onChange={e => put('description', e.target.value)} error={errors.description} className="sm:col-span-2" />
            <Select label={t('tpre.layout')} name="layout" value={f.layout_key} onChange={e => setLayout(e.target.value)} options={options(meta.layouts, 'layouts')} error={errors.layout_key} />
            <Select label={t('tpre.pack')} name="pack" value={f.ui_pack} onChange={e => put('ui_pack', e.target.value)} options={packs} error={errors.ui_pack} />
            {colour('primary_color', 'primary')}{colour('secondary_color', 'secondary')}{colour('accent_color', 'accent')}
            <Select label={t('tpre.mode')} name="mode" value={f.theme_mode} onChange={e => put('theme_mode', e.target.value)} options={options(['light', 'dark', 'auto'], 'modes')} error={errors.theme_mode} />
            {SHOWN_TOKENS.map(k => <Select key={k} label={t(`tpre.tokens.${k}`)} name={k} value={f.tokens[k]} onChange={e => put('tokens', { ...f.tokens, [k]: e.target.value })} options={options(meta.tokens[k], 'values')} />)}
            <Input label={t('tpre.order')} name="sort_order" ltr inputMode="numeric" value={f.sort_order} onChange={e => put('sort_order', e.target.value)} error={errors.sort_order} />
          </div>
          <div className="flex flex-col gap-1 lg:sticky lg:top-4 lg:self-start"><p className="text-sm font-medium">{t('tpre.preview')}</p><ThemePreview look={f} /></div>
        </div>
        <fieldset className="flex flex-wrap gap-x-4 gap-y-2">
          <legend className="text-sm font-medium">{t('tpre.types')}</legend>
          <p className="w-full text-xs text-content-muted">{t('tpre.types_hint')}</p>
          {meta.types.map(v => <label key={v} className="flex items-center gap-2 text-sm"><input type="checkbox" value={v} checked={f.allowed_types.includes(v)}
            onChange={() => put('allowed_types', f.allowed_types.includes(v) ? f.allowed_types.filter(x => x !== v) : [...f.allowed_types, v])} />{t(`dashboard.types.${v}`, { defaultValue: v })}</label>)}
          {errors.allowed_types && <p className="w-full text-xs text-red-600">{errors.allowed_types}</p>}
        </fieldset>
        <div className="flex flex-col gap-2">{tick('is_active')}{tick('is_premium')}</div>
        {errors.tokens && <p className="text-xs text-red-600">{errors.tokens}</p>}
        <div className="flex gap-2"><Button type="submit" loading={busy}>{t('common.save')}</Button><Button variant="ghost" onClick={onCancel}>{t('common.cancel')}</Button></div>
      </form>
    </Card>
  )
}
