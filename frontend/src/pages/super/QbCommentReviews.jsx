import { useTranslation } from 'react-i18next'
import CommentReviews from '../../features/qb/CommentReviews'

// D387 (3) QBL.3 /super-admin/qb/comments: the reported comments of every institution
export default function QbCommentReviews() {
  const { t } = useTranslation()
  return <CommentReviews url="/super/qb/comment-reviews" title={t('qbcm.page')} />
}
