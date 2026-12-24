import { useEffect } from 'react'
import { useInstitutionStore } from '../store/institutionStore'
import { applyIcons, applyTheme } from './applyTheme'

// docs/THEMING.md "theme/ThemeProvider.jsx": applies CSS variables + data-attributes on <html> whenever /bootstrap changes the theme
export default function ThemeProvider({ children }) {
  const theme = useInstitutionStore(s => s.theme)
  const icons = useInstitutionStore(s => s.settings?.public_site?.icon_urls)
  useEffect(() => { applyTheme(theme) }, [theme])
  useEffect(() => { applyIcons(theme, icons) }, [theme, icons])
  return children
}
