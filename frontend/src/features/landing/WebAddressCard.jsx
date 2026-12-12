import { useTranslation } from 'react-i18next'
import { useInstitutionStore } from '../../store/institutionStore'
import Card from '../../components/Card'
import Ltr from '../../components/bidi/Ltr'
import { hostUrl } from './hostUrl'

// D251 (2) LND.2: the admin sees the institution's own web address (its sub-domain on the platform)
export default function WebAddressCard() {
  const { t } = useTranslation()
  const address = useInstitutionStore(s => s.institution?.web_address)
  if (!address) return null
  return (
    <Card className="flex flex-col gap-1" data-testid="web-address">
      <h2 className="font-semibold">{t('lnd.address_title')}</h2>
      <a href={hostUrl(address, '/')} className="text-primary-fg break-all"><Ltr>{address}</Ltr></a>
      <p className="text-sm text-content-muted">{t('lnd.address_hint')}</p>
    </Card>
  )
}
