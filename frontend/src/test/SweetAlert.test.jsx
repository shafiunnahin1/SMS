import { render, screen, fireEvent, act, waitFor } from '@testing-library/react'
import i18n from '../i18n'
import ConfirmModal from '../components/ConfirmModal'
import Toaster from '../components/Toaster'
import { useUiStore } from '../store/uiStore'

// D339 SWA.1: every popup is SweetAlert2 - confirm runs the action, Cancel and Esc do not; a danger action has the warning icon and
// a red button; a short message is a toast; a toast waits while a confirm is open; Bangla and English
describe('SweetAlert2 popups (D339 SWA.1)', () => {
  afterEach(() => act(() => { useUiStore.setState({ confirmModal: null, toasts: [] }) }))

  it('confirm runs the action; Cancel does not', async () => {
    i18n.changeLanguage('en')
    const onConfirm = vi.fn()
    render(<><ConfirmModal /><Toaster /></>)
    act(() => useUiStore.getState().openConfirm({ title: 'Remove Abu?', type: 'danger', confirmLabel: 'Remove', onConfirm }))
    const dialog = screen.getByRole('alertdialog')
    expect(dialog).toHaveTextContent('Remove Abu?')
    expect(dialog.querySelector('.swal2-icon-warning, .swal2-warning')).not.toBeNull()
    expect(screen.getByText('Remove').className).toContain('bg-red-600')
    expect(document.activeElement).toHaveTextContent('Cancel')
    await act(async () => { fireEvent.click(screen.getByText('Cancel')) })
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect(onConfirm).not.toHaveBeenCalled()
    expect(useUiStore.getState().confirmModal).toBeNull()

    act(() => useUiStore.getState().openConfirm({ title: 'Save?', onConfirm }))
    expect(screen.getByText('Confirm').className).toContain('bg-primary')
    await act(async () => { fireEvent.click(screen.getByText('Confirm')) })
    await waitFor(() => expect(onConfirm).toHaveBeenCalledTimes(1))
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
  })

  it('when the action itself is "Cancel", the safe button says "Close"', async () => {
    i18n.changeLanguage('bn')
    const onConfirm = vi.fn()
    render(<ConfirmModal />)
    act(() => useUiStore.getState().openConfirm({ title: 'আবু বক্কর-এর স্থান বাতিল করবেন?', type: 'danger', confirmLabel: 'বাতিল', onConfirm }))
    expect(screen.getAllByText('বাতিল')).toHaveLength(1)
    expect(document.activeElement).toHaveTextContent('বন্ধ')
    await act(async () => { fireEvent.click(screen.getByText('বন্ধ')) })
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect(onConfirm).not.toHaveBeenCalled()
  })

  it('a toast shows the message, and waits while a confirm is open', async () => {
    i18n.changeLanguage('bn')
    render(<><ConfirmModal /><Toaster /></>)
    act(() => useUiStore.getState().openConfirm({ title: 'মুছবেন?', onConfirm: () => {} }))
    expect(screen.getByText('বাতিল')).toBeInTheDocument()
    act(() => useUiStore.getState().addToast('সংরক্ষিত'))
    expect(screen.queryByText('সংরক্ষিত')).toBeNull()
    fireEvent.keyDown(document, { key: 'Escape' })
    await waitFor(() => expect(screen.getByRole('status')).toHaveTextContent('সংরক্ষিত'))
    act(() => useUiStore.getState().addToast('ভুল হয়েছে', 'error'))
    await waitFor(() => expect(screen.getByRole('alert')).toHaveTextContent('ভুল হয়েছে'))
  })
})
