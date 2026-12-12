import { buildNav, MENU } from '../nav/menu'

// D285 (6) MNU.2: in every role's menu, an item whose module the institution has not bought is not shown
const flat = (items) => items.flatMap(i => [i, ...(i.children ?? [])])
const allModules = [...new Set(Object.values(MENU).flatMap(items => flat(items).map(i => i.module).filter(Boolean)))]

describe('an unbought module is hidden in every role menu', () => {
  for (const role of Object.keys(MENU)) {
    it(role, () => {
      const ctx = { modules: allModules, settings: { use_programs: true, syllabus: { show_parents: true } }, roles: Object.keys(MENU), release: 'R7', features: { custom_domain: true }, staffKeys: flat(MENU[role]).map(i => i.staffKey).filter(Boolean) }
      const items = flat(MENU[role]).filter(i => i.module)
      for (const item of items) {
        const shown = flat(buildNav(role, { ...ctx, modules: allModules.filter(m => m !== item.module) }))
        expect(shown.some(s => s.key === item.key && s.module === item.module), `${role} ${item.key} (${item.module})`).toBe(false)
      }
      const on = flat(buildNav(role, ctx))
      for (const item of items) if (!item.hideWhen && !item.roleNeeds) expect(on.some(s => s.key === item.key), `${role} ${item.key} shown when bought`).toBe(true)
    })
  }
})
