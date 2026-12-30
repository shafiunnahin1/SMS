import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import PageHeader from '../../components/PageHeader'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import SlotCard from '../../features/substitution/SlotCard'
import MyLeavePlans from '../../features/substitution/MyLeavePlans'

// D200 SUBL.5 /teacher/substitutions: the covers I am asked to give (accept / decline) and already confirmed; and my own
// leaves that are not decided yet, with the substitutes I ask for (D366).
export default function MyCovers() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const offers = useQuery({ queryKey: ['cover-offers'], queryFn: () => api.get('/teacher/substitution-offers').then(r => r.data.data) })
  const reload = () => { for (const k of ['cover-offers', 'cover-leave', 'cover-candidates']) qc.invalidateQueries({ queryKey: [k] }) }
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('substitution.mine_title')} />
      <h2 className="font-semibold">{t('substitution.asked_of_me')}</h2>
      {offers.isPending ? <Loader type="cards" count={1} /> : offers.isError ? <ErrorState onRetry={offers.refetch} /> : !offers.data.length ? <EmptyState title={t('substitution.no_offers')} />
        : offers.data.map(s => <SlotCard key={s.id} slot={s} as="target" onDone={reload} />)}
      <MyLeavePlans title={t('substitution.my_leave_periods')} />
    </div>
  )
}
