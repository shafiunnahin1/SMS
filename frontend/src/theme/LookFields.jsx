import { useTranslation } from 'react-i18next'
import { Input, Select } from '../components/FormField'
import { SHOWN_TOKENS } from './palettes'

const HEX = /^#[0-9A-Fa-f]{6}$/

// The fields of a look - menu, pack, colours, mode, tokens - shared by the preset form (SAP.2) and the institution's own page (THM.1).
// `setLook` is a state setter; `pendingPack`: a pack this build does not ship stays selectable where it is already set.
export default function LookFields({ look, setLook, layouts, packs, tokens, errors = {}, pendingPack }) {
  const { t, i18n } = useTranslation()
  const put = (k, v) => setLook(p => ({ ...p, [k]: v }))
  const fits = packs.filter(p => p.layouts.includes(look.layout_key)).map(p => ({ value: p.key, label: p.label[i18n.language === 'en' ? 'en' : 'bn'] }))
  if (pendingPack && !packs.some(p => p.key === pendingPack)) fits.push({ value: pendingPack, label: t('tpre.pack_pending', { key: pendingPack }) })
  const setLayout = (v) => setLook(p => ({ ...p, layout_key: v, ui_pack: packs.some(k => k.key === p.ui_pack && !k.layouts.includes(v)) ? 'classic' : p.ui_pack }))
  const options = (list, group) => list.map(v => ({ value: v, label: t(`tpre.${group}.${v}`) }))
  const colour = (k, label) => (
    <div className="flex items-start gap-2">
      <input type="color" aria-label={t(`tpre.${label}`)} value={HEX.test(look[k]) ? look[k] : '#000000'} onChange={e => put(k, e.target.value.toUpperCase())} className="mt-6 h-10 w-12 shrink-0 cursor-pointer rounded-token bg-surface p-1 [border:1px_solid_var(--line)]" />
      <Input label={t(`tpre.${label}`)} name={k} ltr maxLength={7} value={look[k]} onChange={e => put(k, e.target.value.trim())} error={errors[k]} className="min-w-0 flex-1" />
    </div>
  )
  return (
    <>
      <Select label={t('tpre.layout')} name="layout" value={look.layout_key} onChange={e => setLayout(e.target.value)} options={options(layouts, 'layouts')} error={errors.layout_key} />
      <Select label={t('tpre.pack')} name="pack" value={look.ui_pack} onChange={e => put('ui_pack', e.target.value)} options={fits} error={errors.ui_pack} />
      {colour('primary_color', 'primary')}{colour('secondary_color', 'secondary')}{colour('accent_color', 'accent')}
      <Select label={t('tpre.mode')} name="mode" value={look.theme_mode} onChange={e => put('theme_mode', e.target.value)} options={options(['light', 'dark', 'auto'], 'modes')} error={errors.theme_mode} />
      {SHOWN_TOKENS.map(k => <Select key={k} label={t(`tpre.tokens.${k}`)} name={k} value={look.tokens[k]} onChange={e => put('tokens', { ...look.tokens, [k]: e.target.value })} options={options(tokens[k], 'values')} />)}
    </>
  )
}
