import { describe, it, expect, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import NavItem from '../layouts/parts/NavItem'
import { ITEM_ICONS } from '../layouts/parts/navIcons'
import { MENU } from '../nav/menu'

const group = { key: 'registration', label: 'নিবন্ধন', icon: 'Users', children: [
  { key: 'students', path: '/admin/students', label: 'ছাত্রছাত্রী' },
  { key: 'teachers', path: '/admin/teachers', label: 'শিক্ষক' },
] }
const other = { key: 'fees', label: 'ফি ও হিসাব', icon: 'Banknote', children: [{ key: 'collect', path: '/admin/fees/collect', label: 'ফি আদায়' }] }
const at = (path) => render(<MemoryRouter initialEntries={[path]}><NavItem item={group} /><NavItem item={other} /></MemoryRouter>)

// D313 MNU.4: every menu item shows an icon; a group is a framed block that opens and closes; the current page's group starts open
describe('menu groups and icons (D313)', () => {
  beforeEach(() => { try { localStorage.clear() } catch { /* none */ } })

  it('opens the group of the current page and closes the others', () => {
    at('/admin/students')
    expect(screen.getByRole('button', { name: 'নিবন্ধন' })).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getByRole('button', { name: 'ফি ও হিসাব' })).toHaveAttribute('aria-expanded', 'false')
    expect(screen.getByRole('link', { name: 'ছাত্রছাত্রী' })).toBeVisible()
  })

  it('opens and closes a group and remembers it', () => {
    const { unmount } = at('/admin/dashboard')
    const fees = screen.getByRole('button', { name: 'ফি ও হিসাব' })
    expect(fees).toHaveAttribute('aria-expanded', 'false')
    fireEvent.click(fees)
    expect(fees).toHaveAttribute('aria-expanded', 'true')
    unmount()
    at('/admin/dashboard')
    expect(screen.getByRole('button', { name: 'ফি ও হিসাব' })).toHaveAttribute('aria-expanded', 'true')
  })

  it('gives every item an icon', () => {
    at('/admin/students')
    for (const name of ['ছাত্রছাত্রী', 'শিক্ষক']) expect(screen.getByRole('link', { name }).querySelector('svg')).not.toBeNull()
    const missing = MENU.admin.flatMap(i => i.children ?? [i]).filter(i => !i.icon && !ITEM_ICONS[i.key]).map(i => i.key)
    expect(missing).toEqual([])
  })
})
