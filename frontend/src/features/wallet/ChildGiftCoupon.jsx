import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import Card from '../../components/Card'
import { Select } from '../../components/FormField'
import { GiftCode } from './GiftMoney'

// D390 (3) GIFT.2: a guardian's gift coupon goes to the wallet of the chosen child
export default function ChildGiftCoupon() {
  const { t } = useTranslation()
  const [picked, setPicked] = useState('')
  const q = useQuery({ queryKey: ['parent', 'children'], queryFn: () => api.get('/parent/children').then(r => r.data.data) })
  const children = Array.isArray(q.data) ? q.data : []
  if (!children.length) return null
  const id = picked || String(children[0].id)
  return (
    <Card className="mt-4 flex flex-col gap-3" data-testid="child-gift">
      <h2 className="font-semibold">{t('wallet.gift.child_title')}</h2>
      <p className="text-sm text-content-muted">{t('wallet.gift.child_hint')}</p>
      {children.length > 1 && <Select name="child" label={t('wallet.gift.child')} value={id} onChange={(e) => setPicked(e.target.value)} options={children.map(c => ({ value: String(c.id), label: c.name }))} />}
      {children.length === 1 && <p className="text-sm">{children[0].name}</p>}
      <GiftCode key={id} url={`/parent/children/${id}/gift-coupon`} />
    </Card>
  )
}
