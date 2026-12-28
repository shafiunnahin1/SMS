import { describe, it, expect } from 'vitest'
import { readdirSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { parseSync } from 'vite'

// D353 (3): on a page ticked "view" a person only reads. index.css hides [data-write] there, so everything that changes something
// has to be marked. Fine is: `write` on the Button (a form's submit and a "danger" button are changes by themselves), data-write
// on the element or around it, the PageHeader's actions, or a condition on the tick (usePageEdit, usePageAccess, useStaffCan).
// This reads the source of every screen of an admin page and names the controls that send a change without any of these.
const SRC = resolve(process.cwd(), 'src')   // vitest runs in frontend/

// screens that never stand on a ticked admin page: a writer's, a student's, a parent's, the public site's, the platform's own ...
const ELSEWHERE = new RegExp('^(test|layouts|router|pages/(writer|student|parent|public|central|super|auth|dev|teacher|learner)|features/(consent|profile|landing))/'
  + '|/Super[A-Z]|/Parent[A-Z]|/My[A-Z]|/Family|/TakeOnline|/StudentWallet|/HomeworkStudent')
// ... and single controls on shared screens that are not the page's own changes
const NOT_THE_PAGE = {
  'components/NotificationBell.jsx': ['readAll'],                          // one's own notifications
  'features/push/PushChoice.jsx': ['change(', 'press'],                             // one's own push choice (D365 PUSH.2, D378 WPUSH.2)
  'features/alarm/AlarmChoice.jsx': ['change('],                                      // one's own morning alarm (D386 WAKE.1)
  'pages/notices/NoticeBoard.jsx': ['ack('],                               // one's own "I have read it"
  'pages/calendar/CalendarView.jsx': ['act('],                             // one's own registration for an event
  'features/branches/BranchSessionBanner.jsx': ['leave'],                  // leaving a branch one has entered
  'features/access/PageGrants.jsx': ['save'],                              // never grantable (D353 (5), D359)
  'pages/admin/access/StaffMode.jsx': ['switchTo(', 'review'],             // never grantable
  'pages/admin/settings/PortalSettings.jsx': ['save'],                     // never grantable
  'features/substitution/SlotCard.jsx': ['run('],                          // shown by `can`, which the page sets from the tick
  'pages/payments/OnlinePayments.jsx': ['resolve(', 'verify('],            // the platform's owner only
  'pages/support/SupportTickets.jsx': ['call(() => api.post(`${base}/${d.id}/status`'],   // the platform's owner only
  'features/brand/PlatformLogoCard.jsx': ['{ upload(', 'reset'],            // the platform's owner only
  'features/qb/content.jsx': ['act(', '{ if (await act('],                  // the review of a writer's question
}

const SENDS = /\bapi\.(post|put|patch|delete|request)\(|\bapi\[|\.mutate\(/
const TICK = /\b(usePageEdit|usePageAccess|useStaffCan)\(/
const EVENTS = ['onClick', 'onChange', 'onBlur', 'onDrop', 'onPicked']

const screens = () => readdirSync(SRC, { recursive: true }).map(f => f.replaceAll('\\', '/')).filter(f => f.endsWith('.jsx') && !ELSEWHERE.test(f))
const children = (node) => Object.entries(node).flatMap(([k, v]) => (k === 'parent' ? [] : Array.isArray(v) ? v : [v])).filter(v => v && typeof v.type === 'string')
const walk = (node, seen, parents = []) => { seen(node, parents); for (const c of children(node)) walk(c, seen, [...parents, node]) }

/** the controls of one source file that change something without a mark, as "line: handler" */
function unmarked(name, code) {
  const { program } = parseSync(name, code)
  const text = (n) => code.slice(n.start, n.end)
  const defs = new Map(); const add = (k, t) => defs.set(k, [...(defs.get(k) ?? []), t])
  walk(program, (n) => {
    if (n.type === 'VariableDeclarator' && n.id.type === 'Identifier' && n.init) add(n.id.name, text(n.init))
    if (n.type === 'FunctionDeclaration' && n.id) add(n.id.name, text(n))
  })
  const uses = (t, names) => names.some(k => new RegExp(`\\b${k}\\b`).test(t))
  // names that carry the tick: `const edit = usePageEdit()`, then `const canAdd = edit && ...`
  let ticks = [...defs].filter(([, ts]) => ts.some(t => t.length < 300 && TICK.test(t))).map(([k]) => k)
  for (let i = 0; i < 2; i++) ticks = [...new Set([...ticks, ...[...defs].filter(([, ts]) => ts.some(t => t.length < 300 && uses(t, ticks))).map(([k]) => k)])]
  // does this handler send a change, itself or through the functions of this file it calls?
  const sends = (t, depth = 0) => SENDS.test(t) || (depth < 4 && [...new Set([...t.matchAll(/\b([a-zA-Z_]\w*)\s*\(|\bonConfirm: (\w+)/g)].map(m => m[1] ?? m[2]).concat(/^\w+$/.test(t.trim()) ? t.trim() : []))]
    .some(k => !/^use[A-Z]/.test(k) && (defs.get(k) ?? []).some(d => d !== t && d.length < 6000 && sends(d.replace(/^(async )?function \w+/, ''), depth + 1))))
  const attr = (el, k) => el.openingElement.attributes.find(a => a.type === 'JSXAttribute' && a.name.name === k)
  const found = []
  walk(program, (n, parents) => {
    if (n.type !== 'JSXElement') return
    const on = EVENTS.map(k => attr(n, k)).find(a => a?.value?.expression && sends(text(a.value.expression).replace(/^(async\s*)?\(?[^=()]*\)?\s*=>/, '')))
    if (!on) return
    if (attr(n, 'write') || attr(n, 'type')?.value?.value === 'submit' || attr(n, 'variant')?.value?.value === 'danger') return
    if ([...parents, n].some(p => p.type === 'JSXElement' && attr(p, 'data-write'))) return
    if (parents.some((p, i) => p.type === 'JSXAttribute' && p.name.name === 'actions' && parents[i - 1]?.name?.name === 'PageHeader')) return
    if (attr(n, 'disabled')?.value?.expression && uses(text(attr(n, 'disabled').value.expression), ticks)) return
    const inside = (i) => parents[i + 1] ?? n
    if (parents.some((p, i) => (p.type === 'LogicalExpression' && inside(i) === p.right && uses(text(p.left), ticks)) || (p.type === 'ConditionalExpression' && inside(i) !== p.test && uses(text(p.test), ticks)))) return
    found.push({ line: code.slice(0, n.start).split('\n').length, does: text(on.value.expression).replace(/^(async\s*)?\(?[^=()]*\)?\s*=>\s*/, '').replace(/\s+/g, ' ').slice(0, 80) })
  })
  return found
}

describe('what changes something on a page is hidden from a person who only has "view" (D353 (3))', () => {
  it('knows a change, and every way it may be marked', () => {
    const page = (jsx, more = '') => unmarked('Page.jsx', `export default function Page() {\n${more}\nconst save = async () => { await api.post('/x') }\nconst ask = () => openConfirm({ onConfirm: save })\nreturn ${jsx} }`)
    expect(page('<Button onClick={save}>Save</Button>')).toHaveLength(1)
    expect(page('<button type="button" onClick={() => ask()}>Ask first</button>')).toHaveLength(1)
    expect(page('<Select onChange={e => api.put(`/x/${e.target.value}`)} />')).toHaveLength(1)
    expect(page('<Button onClick={() => setTab("a")}>Tab</Button>')).toEqual([])
    expect(page('<Button onClick={() => api.get("/x")}>Read</Button>')).toEqual([])
    for (const fine of ['<Button write onClick={save}>Save</Button>', '<Button type="submit" onClick={save}>Save</Button>', '<Button variant="danger" onClick={save}>Delete</Button>',
      '<button data-write="1" onClick={save}>Save</button>', '<div data-write="1"><p><Button onClick={save}>Save</Button></p></div>', '<PageHeader actions={<Button onClick={save}>New</Button>} />']) expect(page(fine), fine).toEqual([])
    const tick = 'const edit = usePageEdit()\nconst canAdd = edit && open'
    for (const fine of ['edit && <Button onClick={save}>Save</Button>', 'canAdd ? <Button onClick={save}>Save</Button> : null', '<Select disabled={!edit} onChange={save} />']) expect(page(`<>{${fine}}</>`, tick), fine).toEqual([])
  })

  it('no screen of an admin page has an unmarked one', () => {
    const left = screens().flatMap(f => unmarked(f, readFileSync(resolve(SRC, f), 'utf8')).filter(c => !(NOT_THE_PAGE[f] ?? []).some(own => c.does.startsWith(own))).map(c => `${f}:${c.line} ${c.does}`))
    expect(left, 'mark it with `write` on the Button, or data-write="1" on the element or around it').toEqual([])
  })
})
