import { describe, it, expect, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
import { MemoryRouter, useLocation } from 'react-router-dom'
import i18n from '../i18n'
import { useAuthStore } from '../store/authStore'
import { unifiedNav, pageKeyOf, accessOf } from '../features/admin-panel/adminPanel'
import MineAllSwitch from '../features/admin-panel/MineAll'
import Button from '../components/Button'
import PageHeader from '../components/PageHeader'
import { MENU } from '../nav/menu'

const Where = () => <span data-testid="where">{useLocation().search}</span>
const switchAt = (user, url = '/teacher/attendance') => { useAuthStore.setState({ user, role: user.role })
  return render(<MemoryRouter initialEntries={[url]}><MineAllSwitch pageKey="attendance" /><Where /></MemoryRouter>) }

// D322 ACC.3: one menu (own work + ticked admin pages), view-only hides changes, the "mine | all" switch
describe('access menu and mine/all (D322 ACC.3)', () => {
  beforeEach(() => { i18n.changeLanguage('en') })

  it('the menu is own-work pages then only the ticked admin pages', () => {
    const own = [{ key: 'dashboard', path: '/teacher/dashboard' }, { key: 'attendance', path: '/teacher/attendance' }]
    const nav = unifiedNav(own, MENU.admin, ['students'])
    expect(nav.slice(0, 2)).toEqual(own)
    const admin = nav.slice(2).flatMap(i => i.children ?? [i])
    expect(admin.map(i => i.key)).toEqual(['admin:students'])
    expect(admin[0].path).toBe('/admin/students')
    expect(unifiedNav(own, MENU.admin, [])).toEqual(own)   // nothing ticked: own work only
  })

  it('reads view / edit per page; an old grant without a level is edit', () => {
    const pages = ['students', 'subjects', 'results']
    expect(pageKeyOf(pages, '/admin/students/12')).toBe('students')
    expect(pageKeyOf(pages, '/admin/batches')).toBeNull()
    expect(accessOf(pages, { students: 'view' }, 'students')).toBe('view')
    expect(accessOf(pages, {}, 'subjects')).toBe('edit')
    expect(accessOf(pages, { results: 'view' }, 'exams')).toBe('view')   // exams rides on an old results grant
    expect(accessOf(pages, {}, 'batches')).toBeNull()
  })

  it('marks add / delete as changes so a view-only page hides them', () => {
    render(<div data-readonly="1"><PageHeader title="x" actions={<Button>New</Button>} /><Button variant="danger">Delete</Button><Button>Search</Button></div>)
    expect(screen.getByText('New').closest('[data-write]')).not.toBeNull()
    expect(screen.getByText('Delete').closest('[data-write]')).not.toBeNull()
    expect(screen.getByText('Search').closest('[data-write]')).toBeNull()
  })

  it('shows "mine | all" only when the page is ticked; mine is the default and "all" is kept in the address', () => {
    const { unmount } = switchAt({ role: 'teacher', admin_pages: [] })
    expect(screen.queryByTestId('mine-all')).toBeNull()
    unmount()
    switchAt({ role: 'teacher', admin_pages: ['attendance'] })
    expect(screen.getByRole('button', { name: 'Mine' })).toHaveAttribute('aria-pressed', 'true')
    fireEvent.click(screen.getByRole('button', { name: 'All' }))
    expect(screen.getByTestId('where')).toHaveTextContent('?scope=all')
    expect(screen.getByRole('button', { name: 'All' })).toHaveAttribute('aria-pressed', 'true')
  })

  it('the admin sees no switch (always the whole institution)', () => {
    switchAt({ role: 'admin' })
    expect(screen.queryByTestId('mine-all')).toBeNull()
  })
})
