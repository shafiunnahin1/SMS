import { useAuthStore } from '../../store/authStore'
import { usePageRole } from '../admin-panel/usePageRole'

// D297 EXG.3: the exam screens live under /admin/exams for admin and staff, /teacher/exams for a teacher (own classes / subjects).
// D353 ONEP.1: a teacher ticked for the exams page works at /admin/exams, so the links there stay there too
export function useExamBase() {
  const role = useAuthStore(s => s.user?.role)
  const isTeacher = usePageRole() === 'teacher'
  return { base: isTeacher ? '/teacher/exams' : '/admin/exams', isTeacher, isAdmin: role === 'admin' }
}
