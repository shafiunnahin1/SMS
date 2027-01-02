import { useTranslation } from 'react-i18next'
import PageHeader from '../../components/PageHeader'
import { AchieversPanel } from './settings/SitePeopleAdmin'

// D318 ACH.2: the "Achievers" menu page - the same list as the website settings' achievers tab
export default function Achievers() {
  const { t } = useTranslation()
  return <div className="flex flex-col gap-4"><PageHeader title={t('ach.title')} /><AchieversPanel /></div>
}
