import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import AdmissionForm from './AdmissionForm'
import StudentForm from './StudentForm'
import { toFormData, multipart } from './formData'

// D315 (1) SF.2: a teacher's or staff member's student page - the admission details to read, and Edit opens the ONE student form
// (limited to the fields D294 (2) lets them change). `canEdit` is decided by the page.
export default function StudentFormCard({ student, canEdit = false, onSaved }) {
  const { t } = useTranslation()
  const [editing, setEditing] = useState(false)
  const onSubmit = async (body, photo, setError) => {
    try {
      await api.post(`/students/${student.id}`, toFormData({ ...body, photo: photo ?? undefined }, 'put', { keepEmpty: true }), multipart)
      useUiStore.getState().addToast(t('common.saved'))
      setEditing(false)
      onSaved?.()
    } catch (e) {
      const errors = e.response?.data?.errors
      if (errors) Object.entries(errors).forEach(([f, m]) => setError(f, { message: m[0] }))
      else useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error')
    }
  }
  if (editing) return <Card data-testid="student-form-card"><StudentForm student={student} limited onSubmit={onSubmit} onCancel={() => setEditing(false)} /></Card>
  return (
    <div className="flex flex-col gap-2" data-testid="student-form-card">
      {canEdit && <div><Button write variant="secondary" onClick={() => setEditing(true)} data-action="edit-student">{t('common.edit')}</Button></div>}
      <AdmissionForm student={student} />
    </div>
  )
}
