import { useTranslation } from 'react-i18next'
import CommentReviews from '../../features/qb/CommentReviews'

// D387 (3) QBL.3 /admin/question-bank/comments: the reported comments written in this institution, and the switch of comments for it
export default function QbComments() {
  const { t } = useTranslation()
  return <CommentReviews url="/question-bank/comment-reviews" settingsUrl="/question-bank/comment-settings" title={t('qbcm.page')} />
}
