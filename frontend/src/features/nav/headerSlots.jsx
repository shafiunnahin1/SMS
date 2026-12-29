import { createContext, useCallback, useContext, useState } from 'react'
import { createPortal } from 'react-dom'

// Owner 2026-12-29: a page starts with one line - title, tabs, guide. The app shell owns the guide button, the tabs of the menu
// group and the print buttons, the page owns its header, so the header gives the shell places to draw in. Without a header (or
// before the page has loaded) the shell draws them above the page, as before.
const Places = createContext(null)
const Register = createContext(null)

export function HeaderSlots({ children }) {
  const [list, setList] = useState([])
  const register = useCallback((places) => { setList(l => [...l, places]); return () => setList(l => l.filter(x => x !== places)) }, [])
  return <Register.Provider value={register}><Places.Provider value={list[0] ?? null}>{children}</Places.Provider></Register.Provider>
}

/** the page header calls this to offer its places: {tabs, guide, print} */
// eslint-disable-next-line react-refresh/only-export-components
export const useRegisterHeader = () => useContext(Register)

/** draws `children` at `name` of the page's header, else inside `className` where it stands */
export function InHeader({ name, className, children }) {
  const place = useContext(Places)?.[name]
  return place ? createPortal(children, place) : <div className={className}>{children}</div>
}
