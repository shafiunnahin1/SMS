// D399 YR.2: who would go to which section - shown in the list before "Divide" is pressed. The server works it out again the same way
// (YearSectionService::divide). rows = [{ id, roll, gender, score }] by main roll; returns { student id: section id }.
export const byResult = (rows) => [...rows].sort((a, b) => (b.score ?? -1) - (a.score ?? -1) || a.roll - b.roll)

/** as equal as possible, the first ones one more */
export const equalParts = (total, n) => Array.from({ length: n }, (_, i) => Math.floor(total / n) + (i < total % n ? 1 : 0))

export function sectionPlan(method, form, sections, rows) {
  const to = {}
  const n = (k) => Number(form[k]) || 0
  if (method === 'serial') {
    for (const s of sections) for (const r of rows) if (n(`from_${s.id}`) && r.roll >= n(`from_${s.id}`) && r.roll <= n(`to_${s.id}`)) to[r.id] = s.id
  } else if (method === 'odd_even') {
    if (n('odd') && n('even')) for (const r of rows) to[r.id] = r.roll % 2 ? n('odd') : n('even')
  } else if (method === 'gender') {
    if (n('male') && n('female')) for (const r of rows) if (r.gender === 'male' || r.gender === 'female') to[r.id] = n(r.gender)
  } else if (method === 'merit') {
    const left = byResult(rows)
    meritParts(form, sections, rows.length).forEach(p => left.splice(0, p.count).forEach(r => { to[r.id] = p.batch_id }))
  } else if (method === 'balanced' && sections.length > 1) {
    const k = sections.length
    byResult(rows).forEach((r, i) => { to[r.id] = sections[Math.floor(i / k) % 2 ? k - 1 - (i % k) : i % k].id })
  }
  return to
}

/** how many go to each section by result: what was typed, else equal shares */
export const meritParts = (form, sections, total) => equalParts(total, sections.length || 1)
  .slice(0, sections.length).map((c, i) => ({ batch_id: sections[i].id, count: form[`count_${sections[i].id}`] === undefined ? c : Number(form[`count_${sections[i].id}`]) || 0 }))
