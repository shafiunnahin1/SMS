import { useAuthStore } from '../../store/authStore'

// D297 EXG.3: the exam screens live under /admin/exams for admin and staff, /teacher/exams for a teacher (own classes / subjects)
export function useExamBase() {
  const role = useAuthStore(s => s.user?.role)
  return { base: role === 'teacher' ? '/teacher/exams' : '/admin/exams', isTeacher: role === 'teacher', isAdmin: role === 'admin' }
}
