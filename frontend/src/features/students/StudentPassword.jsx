import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Eye, EyeOff, KeyRound } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'

// D381 (4) STPW.1: the password the system made for the student - seen on a press only, or made anew. The page decides who gets this
// card, the server decides again. Kept in this component's state alone (never in the query cache) and never on paper.
export default function StudentPassword({ student }) {
  const { t } = useTranslation()
  const [answer, setAnswer] = useState(null)   // null = hidden; { password } = shown, password null = the student has an own one
  const [busy, setBusy] = useState(false)
  const show = async () => {
    setBusy(true)
    try { setAnswer((await api.post(`/students/${student.id}/password/show`)).data.data) }
    catch { /* the interceptor shows it */ } finally { setBusy(false) }
  }
  const renew = () => useUiStore.getState().openConfirm({
    title: t('students.password.confirm', { name: student.name }), description: t('students.password.confirm_hint'), confirmLabel: t('students.password.renew'),
    onConfirm: async () => {
      setAnswer((await api.post(`/students/${student.id}/password`)).data.data)
      useUiStore.getState().addToast(t('students.password.renewed'))
    },
  })
  return (
    <Card className="flex flex-col gap-3" data-testid="student-password" data-noprint="1">
      <div>
        <h2 className="font-semibold">{t('students.password.title')}</h2>
        <p className="text-sm text-content-muted">{t('students.password.hint', { id: student.student_id })}</p>
      </div>
      {answer && <div role="status">
        {answer.password ? <p className="text-xl font-semibold tracking-widest" data-testid="issued-password"><Ltr>{answer.password}</Ltr></p>
          : <p className="text-sm">{t('students.password.own')}</p>}
      </div>}
      <div className="flex flex-wrap gap-2">
        {answer ? <Button write variant="secondary" onClick={() => setAnswer(null)} data-action="hide-password"><EyeOff aria-hidden="true" className="h-4 w-4" />{t('students.password.hide')}</Button>
          : <Button write variant="secondary" onClick={show} loading={busy} data-action="show-password"><Eye aria-hidden="true" className="h-4 w-4" />{t('students.password.show')}</Button>}
        <Button write variant="secondary" onClick={renew} data-action="new-password"><KeyRound aria-hidden="true" className="h-4 w-4" />{t('students.password.renew')}</Button>
      </div>
    </Card>
  )
}
