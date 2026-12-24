import { describe, it, expect } from 'vitest'
import { buildNav, foldTabs, tabsFor } from '../nav/menu'
import { panelNav } from '../features/admin-panel/adminPanel'

// D360 MENU.1: same-work pages fold into one menu line and show as tabs; each tab keeps its own page grant
const opts = { modules: ['fees', 'fee_installment', 'scholarships', 'accounting', 'teacher_payouts', 'cashbook', 'expenses'], release: 'R3' }
const fees = (nav) => nav.find(i => i.key === 'fees').children

describe('menu tab groups (D360)', () => {
  it('folds each group into one line and drops the second teacher payment line', () => {
    const lines = fees(foldTabs(buildNav('admin', opts)))
    const paths = lines.map(i => i.path)
    expect(lines.filter(i => i.path === '/admin/teacher-payouts')).toHaveLength(1)
    expect(paths).toContain('/admin/accounting/vouchers')
    expect(paths).not.toContain('/admin/accounting/budgets')
    expect(paths).not.toContain('/admin/fees/refunds')
    expect(lines.find(i => i.path === '/admin/accounting/vouchers').label).toBe('হিসাব')
  })

  it('shows all five accounting tabs to the admin, on any of those pages', () => {
    const nav = buildNav('admin', opts)
    expect(tabsFor(nav, '/admin/accounting/bank').map(i => i.path)).toEqual(['/admin/accounting/vouchers', '/admin/accounting/accounts',
      '/admin/accounting/budgets', '/admin/accounting/bank', '/admin/accounting/reports'])
    expect(tabsFor(nav, '/admin/fees/collect')).toEqual([])
  })

  it('gives a person ticked only for vouchers no other accounting tab, and one line under the voucher page', () => {
    const nav = panelNav(buildNav('admin', opts), ['acc-vouchers'])
    expect(tabsFor(nav, '/admin/accounting/vouchers')).toEqual([])
    expect(fees(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/accounting/vouchers'])
    const two = panelNav(buildNav('admin', opts), ['acc-budgets', 'refunds'])
    expect(tabsFor(two, '/admin/accounting/budgets')).toEqual([])
    expect(fees(foldTabs(two)).map(i => i.path)).toEqual(['/admin/fees/refunds', '/admin/accounting/budgets'])
    const pair = panelNav(buildNav('admin', opts), ['acc-budgets', 'acc-reports'])
    expect(tabsFor(pair, '/admin/accounting/reports').map(i => i.path)).toEqual(['/admin/accounting/budgets', '/admin/accounting/reports'])
  })
})

describe('the hidden second teacher payment line (D360)', () => {
  it('still shows the teacher payment page to a person ticked for it', () => {
    const nav = panelNav(buildNav('admin', opts), ['payouts'])
    expect(fees(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/teacher-payouts'])
  })
})
