import { useId, useState } from 'react'
import { useTranslation } from 'react-i18next'
import PhotoPositioner from './PhotoPositioner'

// D354 PHOTO.1: a profile photo box - pick a photo (it opens in the positioner before it is used) or place the saved photo again.
// `onPicked(file)` gets the square picture as placed. `currentUrl`: the saved photo, if any; `preview` shows the chosen one.
export default function PhotoField({ currentUrl, onPicked, label, maxSize = 5, preview = true, testid = 'photo-field' }) {
  const { t } = useTranslation()
  const id = useId()
  const [src, setSrc] = useState(null)
  const [chosen, setChosen] = useState(null)
  const [error, setError] = useState(null)
  const pick = (f) => {
    if (!f) return
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) return setError(t('upload.wrong_type', { types: 'JPG, PNG, WEBP' }))
    if (f.size > maxSize * 1024 * 1024) return setError(t('upload.too_big', { max: maxSize }))
    setError(null); setSrc(f)
  }
  const done = (file) => {
    setSrc(null)
    if (preview) setChosen(old => { if (old) URL.revokeObjectURL(old); return URL.createObjectURL(file) })
    onPicked(file)
  }
  const shown = chosen ?? currentUrl
  return (
    <div className="flex flex-col items-start gap-2" data-testid={testid}>
      {label && <span className="text-sm font-medium">{label}</span>}
      {preview && shown && <img src={shown} alt="" className="h-24 w-24 rounded-full object-cover" />}
      <div className="flex flex-wrap gap-3 text-sm font-medium text-primary-fg">
        <label htmlFor={id} className="cursor-pointer">{t(shown ? 'photo.new' : 'photo.choose')}</label>
        <input id={id} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" data-action="photo"
          onChange={e => { pick(e.target.files?.[0]); e.target.value = '' }} />
        {currentUrl && !chosen && <button type="button" className="text-primary-fg" onClick={() => setSrc(currentUrl)} data-action="photo-place">{t('photo.place_again')}</button>}
      </div>
      {error && <p role="alert" className="text-xs text-danger">{error}</p>}
      <PhotoPositioner key={src ? (src.name ?? src) + (src.lastModified ?? '') : 'closed'} open={Boolean(src)} src={src} onClose={() => setSrc(null)} onDone={done} />
    </div>
  )
}
