import { useTranslation } from 'react-i18next'
import MathText from './MathText'

// D373 (QBZ.1): [[image:name.png]] of an uploaded file is drawn from the file's own private pictures; a picture that is not there says so.
// `media` = pictures of the bank the text may show too (D391: a question that is updated)
const PICTURE_MARK = /\[\[\s*image\s*:\s*([^[\]\r\n]{1,200}?)\s*\]\]/gi
const pictureKey = name => name.replace(/\\/g, '/').split('/').pop().normalize('NFC').toLowerCase()
export default function RecordText({ text, pictures = [], media = [] }) {
  const { t } = useTranslation()
  const shown = String(text ?? '').replace(PICTURE_MARK, (mark, name) => {
    const picture = pictures.find(p => p.key === pictureKey(name))
    return picture ? `<img data-qmx-media="${picture.id}" data-qmx-width="100" data-qmx-align="center">` : `[${t('qbi.no_picture', { name })}]`
  })
  return <MathText text={shown} media={[...media, ...pictures]} />
}
