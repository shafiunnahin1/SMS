import { useTranslation } from 'react-i18next'
import { onColor } from './onColor'

const LIGHT = { '--surface': '#FFFFFF', '--surface-muted': '#F8FAFC', '--text': '#111827', '--text-muted': '#6B7280', '--line': '#E5E7EB' }

// A small sample page drawn with a preset's own values (docs/THEMING.md "Live preview"): the same CSS variables and data attributes
// ThemeProvider puts on <html>, on this box only
export default function ThemePreview({ look }) {
  const { t } = useTranslation()
  const { tokens = {} } = look
  const dark = look.theme_mode === 'dark'
  const soft = tokens.card_style === 'soft'   // D385: its own ground comes from soft.css
  const vars = { ...(dark || soft ? {} : LIGHT), '--color-primary': look.primary_color, '--color-secondary': look.secondary_color, '--color-accent': look.accent_color, '--color-on-primary': onColor(look.primary_color),
    ...(soft ? {} : { '--color-primary-fg': dark ? `color-mix(in srgb, ${look.primary_color} 60%, white)` : look.primary_color }) }
  const line = (w) => <span className={`block h-1.5 rounded-full bg-current opacity-40 ${w}`} />
  const side = look.layout_key === 'sidebar-classic' || look.layout_key === 'sidebar-mini'
  const bar = <><span className="h-3 w-3 rounded-full bg-current opacity-70" />{line('w-6')}{line('w-6')}{line('w-6')}</>
  return (
    <div aria-hidden="true" data-testid="theme-preview" data-shell="1" data-menu={look.layout_key} style={vars} data-radius={tokens.radius} data-density={tokens.density} data-card={tokens.card_style} data-sidebar={tokens.sidebar_style} data-table={tokens.table_style}
      className={`${dark ? 'dark ' : ''}flex h-48 overflow-hidden rounded-token bg-surface-muted text-content [border:1px_solid_var(--line)]`}>
      {side && <div className={`flex shrink-0 flex-col gap-2 bg-sidebar p-2 text-on-sidebar ${look.layout_key === 'sidebar-mini' ? 'w-8' : 'w-20'}`}>
        <span className="h-3 w-3 rounded-full bg-primary" />{['w-full', 'w-3/4', 'w-full', 'w-2/3'].map((w, i) => <span key={i}>{line(w)}</span>)}
      </div>}
      <div className="flex min-w-0 flex-1 flex-col">
        <div className={`flex h-7 shrink-0 items-center gap-2 px-2 ${look.layout_key === 'topnav' ? 'bg-primary text-on-primary' : 'bg-surface text-content'}`}>{look.layout_key === 'topnav' ? bar : line('w-10')}</div>
        <div className="flex min-h-0 flex-1 flex-col p-density">
          <div className="flex flex-col gap-2 rounded-token bg-surface p-2 shadow-card [border:var(--card-border)]">
            <div className="flex items-center justify-between gap-2 text-xs"><span className="truncate font-semibold">{t('tpre.sample_title')}</span><span className="rounded-full bg-accent px-2 text-accent">00</span></div>
            <table className="w-full text-xs"><tbody>{[0, 1].map(i => <tr key={i}><td className="py-1">{line('w-16')}</td><td className="py-1">{line('w-8')}</td></tr>)}</tbody></table>
            <div className="flex items-center gap-2 text-xs"><span className="ui-btn rounded-token bg-primary px-2 py-1 text-on-primary">{t('tpre.sample_button')}</span><span className="text-primary-fg">{t('tpre.sample_link')}</span></div>
          </div>
        </div>
        {look.layout_key === 'mobile-compact' && <div className="flex h-7 shrink-0 items-center justify-around bg-surface text-primary-fg [border-top:1px_solid_var(--line)]">{bar}</div>}
      </div>
    </div>
  )
}
