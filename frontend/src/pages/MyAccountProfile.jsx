import { useTranslation } from 'react-i18next'
import PageHeader from '../components/PageHeader'
import OwnProfile from '../features/profile/OwnProfile'

// D287 (3) / D292 PRF.1: /admin/profile and /teacher/profile
export default function MyAccountProfile() {
  const { t } = useTranslation()
  return <div><PageHeader title={t('prf.title')} subtitle={t('prf.subtitle')} /><OwnProfile /></div>
}
