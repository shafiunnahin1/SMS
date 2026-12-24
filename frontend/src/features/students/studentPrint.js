// D361 PRB.2: the A4 student list. Anything every listed student shares moves above the list instead of a column:
// the academic year, the class, and each present-address level (district > upazila > union > village) all students share.
export const ADDR_LEVELS = ['district', 'upazila', 'union', 'village']

const one = (values) => {
  const set = new Set(values.map(v => (v ?? '').toString().trim()))
  return set.size === 1 ? [...set][0] : null
}

export function printLayout(students) {
  const rows = students ?? []
  const years = [...new Set(rows.map(s => s.batch?.academic_year).filter(Boolean))]
  const program = rows.length ? one(rows.map(s => s.program?.name)) : null
  const shared = {}
  if (rows.length) for (const k of ADDR_LEVELS) {
    const v = one(rows.map(s => s.present_address?.[k]))
    if (v) shared[k] = v
  }
  const address = (s) => {
    const a = s.present_address ?? {}
    const parts = [a.house, a.area, ...[...ADDR_LEVELS].reverse().filter(k => !shared[k]).map(k => a[k])]
    const text = parts.map(p => (p ?? '').toString().trim()).filter(Boolean).join(', ')
    return text || (s.address ?? '')
  }
  return {
    years,
    program,
    shared,
    showClass: !program,
    rows: rows.map(s => ({
      id: s.id, name: s.name ?? '', phone: s.guardian_phone ?? '',
      klass: [s.program?.name, s.batch?.name].filter(Boolean).join(' - '), section: s.batch?.name ?? '',
      roll: s.roll_no ?? '', address: address(s),
    })),
  }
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
