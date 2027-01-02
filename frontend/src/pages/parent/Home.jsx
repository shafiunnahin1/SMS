import ConsentScreen from '../../features/consent/ConsentScreen'
import ChildGiftCoupon from '../../features/wallet/ChildGiftCoupon'
import Dashboard from '../common/Dashboard'

// The parent's home: the privacy and consent screen first (privacy-and-consent.md section 3), then the dashboard (Step 4.7) and the box for a child's gift coupon (D390 GIFT.2)
export default function ParentHome() {
  return <ConsentScreen><Dashboard /><ChildGiftCoupon /></ConsentScreen>
}
