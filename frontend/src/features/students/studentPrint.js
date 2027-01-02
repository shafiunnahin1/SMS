// D361 PRB.2 / D362 PRB.3: the A4 student list, 12 point, portrait. Whatever every listed student shares goes above the list
// (academic year, class, section, district > upazila > union > village); several classes or sections, or several villages of
// one union, split the list into one table per class + section + village, captioned with them. Columns: number, name, father's
// name, guardian phone (the SMS number), roll, para/mohalla, and an address column only for levels neither above nor captioned.
export const ADDR_LEVELS = ['district', 'upazila', 'union', 'village']

const txt = (v) => (v ?? '').toString().trim()
const one = (values) => {
  const set = new Set(values.map(txt))
  return set.size === 1 ? [...set][0] : null
}

export function printLayout(students) {
  const list = students ?? []
  const years = [...new Set(list.map(s => s.batch?.academic_year).filter(Boolean))]
  const any = list.length > 0
  const program = any ? one(list.map(s => s.program?.name)) : null
  const section = any && program ? one(list.map(s => s.batch?.name)) : null
  // classes 9-12: the group (science, business...) beside the class, wherever the class is written
  const group = any && program ? one(list.map(s => s.batch?.group)) : null
  const shared = {}
  if (any) for (const k of ADDR_LEVELS) { const v = one(list.map(s => s.present_address?.[k])); if (v) shared[k] = v }
  const byVillage = !!shared.union && !shared.village
  // class, group and section always go in the table caption, never above the list (owner, 2026-12-24)
  const byClass = any
  // levels that are neither above the list nor in a caption go to an address column
  const rest = ADDR_LEVELS.filter(k => !shared[k] && !(k === 'village' && byVillage))
  const groups = new Map()
  for (const s of list) {
    const parts = []
    if (byClass) parts.push(s.batch?.title && s.batch.title !== s.batch.name ? s.batch.title   // D401 (3): a school's own whole name
      : [s.program?.name, s.batch?.group, s.batch?.name].map(txt).filter(Boolean).join(' - '))
    if (byVillage) parts.push(txt(s.present_address?.village))
    const key = parts.join(' | ')
    if (!groups.has(key)) groups.set(key, { caption: parts.filter(Boolean).join(', '), rows: [] })
    const a = s.present_address ?? {}
    groups.get(key).rows.push({
      id: s.id, name: s.name ?? '', father: s.father_name ?? '', phone: s.guardian_phone ?? '', roll: s.roll_no ?? '',
      area: txt(a.area),
      address: [...rest].reverse().map(k => txt(a[k])).filter(Boolean).join(', '),
    })
  }
  return { years, program, group, section, shared, showAddress: rest.length > 0, count: list.length, tables: [...groups.values()] }
}

/** every page of GET /students with the same filters (the server checks access and the institution on each page) */
export async function allStudents(get, params) {
  const out = []
  for (let page = 1; page <= 200; page++) {
    const r = await get('/students', { params: { ...params, page, per_page: 100 } })
    out.push(...(r.data.data ?? []))
    if (!r.data.meta || page >= r.data.meta.last_page) break
  }
  return out
}
