import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'

// D324 FEE.3: the class's monthly fee for everyone / boys / girls (GET /batches/{id} monthly_amounts); fills "মাসিক বেতন"
export function useClassMonthly(batchId, enabled = true) {
  return useQuery({ queryKey: ['class-monthly', String(batchId)], enabled: Boolean(batchId) && enabled,
    queryFn: () => api.get(`/batches/${batchId}`).then(r => r.data.monthly_amounts ?? null) })
}

export const classAmountFor = (amounts, gender) => amounts?.[['male', 'female'].includes(gender) ? gender : 'all'] ?? null

// typed '' or the class amount = follow the class (nothing sent); anything else is the student's own fee
export function ownFeeValue(typed, classAmount) {
  if (typed === null || typed === undefined || String(typed).trim() === '') return undefined
  return classAmount !== null && Number(typed) === Number(classAmount) ? undefined : String(typed).trim()
}
