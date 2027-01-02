import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import Modal from '../../ui/variants/Modal'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { usePageEdit } from '../admin-panel/usePageRole'
import { COVER_KEYS } from './cover'
import SlotCard from './SlotCard'

/** D366 (6), (7) LCR.4: the periods of an approved leave on the leave page itself; an approver gives, changes or removes a substitute */
export default function LeavePeriods({ leave, onClose }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const edit = usePageEdit()
  const q = useQuery({ queryKey: ['cover-leave', leave.id], retry: false, queryFn: () => api.get(`/hr/leaves/${leave.id}/substitution-slots`).then(r => r.data.data) })
  const reload = () => { for (const k of COVER_KEYS) qc.invalidateQueries({ queryKey: [k] }) }
  return (
    <Modal open size="wide" onClose={onClose} title={`${leave.name} · ${t('substitution.leave_periods')}`}>
      <div className="flex flex-col gap-2">
        {q.isPending ? <Loader /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !q.data.slots.length ? <EmptyState title={t('substitution.no_classes')} />
          : q.data.slots.map(s => <SlotCard key={s.id} slot={s} as="admin" can={{ offer: edit, clear: edit, refresh: edit, decides: edit }} onDone={reload} />)}
      </div>
    </Modal>
  )
}
