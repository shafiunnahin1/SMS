import { useTranslation } from 'react-i18next'
import Modal from '../../ui/variants/Modal'

// D393 (2) LVF.2: where the person stays during the leave. A row button opens it: a phone's list shows only three columns of a leave,
// and a printed list should not carry an address.
export default function LeaveAddress({ leave }) {
  const { t } = useTranslation()
  return leave.leave_address ? <p className="text-sm">{t('leave_address.short')}: <span dir="auto" className="break-words">{leave.leave_address}</span></p> : null
}

export const addressView = (onOpen) => ({ key: 'address', label: 'leave_address.short', onOpen, when: r => Boolean(r.leave_address) })

export function LeaveAddressModal({ leave, onClose }) {
  const { t } = useTranslation()
  return <Modal open onClose={onClose} title={t('leave_address.short')}><p dir="auto" className="break-words">{leave.leave_address}</p></Modal>
}
