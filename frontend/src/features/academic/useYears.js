import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'

// D300 (1): the institution's academic years (newest first) for the class / section screens
export function useYears() {
  return useQuery({ queryKey: ['academic-years-list'], queryFn: () => api.get('/academic/years').then(r => r.data.data) })
}
