import { MENU } from '../nav/menu'

// D260 SAP.6: D47 replaced plans with module prices, so the Super Admin menu has no "Plans" or "Subscription billing" item;
// module prices and subscriptions stay
describe('Super Admin menu after D47 (D260 SAP.6)', () => {
  const paths = MENU.super_admin.flatMap(s => s.items ?? [s]).map(i => i.to ?? i.path)
  it('has no plan or plan-billing page', () => {
    expect(paths).toContain('/super-admin/module-prices')
    expect(paths).not.toContain('/super-admin/plans')
    expect(paths).not.toContain('/super-admin/billing')
  })
})
