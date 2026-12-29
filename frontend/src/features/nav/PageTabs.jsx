import { useLocation, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { InHeader } from './headerSlots'
import Tabs from '../../ui/variants/Tabs'

// D360 MENU.1: pages of one menu group shown as tabs on top of each of them. Only the pages this person may open are passed in
// (the menu list after module, release and page-grant filtering); every tab is its own page, so the server checks each one.
export default function PageTabs({ tabs }) {
  const { t } = useTranslation()
  const { pathname } = useLocation()
  const go = useNavigate()
  if (!tabs?.length) return null
  // MENU.7: a tab may carry its own, clearer name (tabLabel)
  const active = [...tabs].sort((a, b) => b.path.length - a.path.length).find(i => pathname === i.path || pathname.startsWith(i.path + '/'))
  return (
    <InHeader name="tabs" className="mb-3"><div data-testid="page-tabs">
      <Tabs items={tabs.map(i => ({ key: i.path, label: i.tabLabel ?? i.label }))} value={active?.path} onChange={go} label={t('nav_tabs.page_tabs')} />
    </div></InHeader>
  )
}
