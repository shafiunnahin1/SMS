import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { FileText } from 'lucide-react'
import Button from '../../components/Button'
import { useAuthStore } from '../../store/authStore'
import { letGo, putHere, useDropStore } from '../upload/dropArea'
import { forgetShared, readyForShare } from './sharedFiles'

// D394 (4) UPL.4: the bar that stays while a shared file is on its way to an upload area
export default function HeldFile() {
  const { t } = useTranslation()
  const held = useDropStore(s => s.held)
  const user = useAuthStore(s => s.user)
  const [none, setNone] = useState(null)   // the file for which this page had no open area
  useEffect(() => { if (user) readyForShare(user); else letGo() }, [user])
  if (!held) return null
  return (
    <div className="fixed inset-x-0 bottom-16 z-[60] mx-auto flex w-[calc(100%-1.5rem)] max-w-xl flex-wrap items-center gap-2 rounded-token bg-surface p-3 text-content shadow-card [border:2px_solid_var(--color-primary)] print:hidden" data-testid="held-file">
      <FileText aria-hidden="true" className="h-5 w-5 shrink-0 text-primary-fg" />
      <div className="min-w-0 flex-1 basis-40 text-sm">
        <p className="truncate font-medium" dir="auto">{held.files.map(f => f.name).join(', ')}</p>
        <p role="status" className="text-content-muted">{t(none === held ? 'share.none_open' : 'share.open_area')}</p>
      </div>
      <Button onClick={() => { if (!putHere()) setNone(held) }} data-action="put-here">{t('share.put_here')}</Button>
      <Button variant="ghost" onClick={() => { letGo(); forgetShared() }} data-action="drop-held">{t('upload.remove')}</Button>
    </div>
  )
}
