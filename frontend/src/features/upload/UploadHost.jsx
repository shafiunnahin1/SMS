import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { Upload } from 'lucide-react'
import Button from '../../components/Button'
import Modal from '../../ui/variants/Modal'
import HeldFile from '../share/HeldFile'
import { choose, closeAsk, useDropStore } from './dropArea'

// D394 (1) UPL.1: "drop it here" over the whole page, and the question which area gets the file when the page has more than one
export default function UploadHost() {
  const { t } = useTranslation()
  const { over, ask } = useDropStore()
  const asking = Boolean(ask)
  useEffect(() => {
    if (!asking) return undefined
    // Escape closes this question only, not the window under it
    const onKey = (e) => { if (e.key === 'Escape') { e.stopImmediatePropagation(); closeAsk() } }
    window.addEventListener('keydown', onKey, true)
    return () => window.removeEventListener('keydown', onKey, true)
  }, [asking])
  return (
    <>
      <HeldFile />   {/* UPL.4 */}
      {over && (
        <div className="pointer-events-none fixed inset-0 z-[60] flex items-end justify-center p-6 [border:4px_dashed_var(--color-primary)] print:hidden" data-testid="drop-here">
          <p role="status" className="flex items-center gap-2 rounded-token bg-primary px-4 py-2 font-medium text-on-primary shadow-card"><Upload aria-hidden="true" className="h-5 w-5" />{t('upload.drop_here')}</p>
        </div>
      )}
      <Modal open={asking} onClose={closeAsk} title={t('upload.which')}>
        <div className="flex flex-col gap-2" data-testid="which-area">
          <p className="break-all text-sm text-content-muted" dir="auto">{ask?.url ?? ask?.files.map(f => f.name).join(', ')}</p>
          {ask?.areas.map(a => <Button key={a.id} variant="secondary" onClick={() => choose(a.id)}>{a.label}</Button>)}
        </div>
      </Modal>
    </>
  )
}
