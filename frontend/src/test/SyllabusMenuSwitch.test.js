import { describe, it, expect } from 'vitest'
import { buildNav } from '../nav/menu'

// D246 SYLM.1: the parent and student "সিলেবাস" items follow the institution's switch (bootstrap settings.syllabus.show_parents)
const paths = (nav) => nav.flatMap(i => [i.path, ...(i.children ?? []).map(c => c.path)])
const ctx = (on) => ({ modules: ['syllabus'], settings: { syllabus: { show_parents: on } }, release: 'R3' })

describe('syllabus menu follows the switch (D246)', () => {
  it('hides the parent and student items while off and shows them when on', () => {
    expect(paths(buildNav('parent', ctx(false)))).not.toContain('/parent/syllabus')
    expect(paths(buildNav('student', ctx(false)))).not.toContain('/student/syllabus')
    expect(paths(buildNav('parent', ctx(true)))).toContain('/parent/syllabus')
    expect(paths(buildNav('student', ctx(true)))).toContain('/student/syllabus')
  })

  it('an older bootstrap without the key keeps the items hidden; teachers are not affected', () => {
    expect(paths(buildNav('parent', { modules: ['syllabus'], settings: {}, release: 'R3' }))).not.toContain('/parent/syllabus')
    expect(paths(buildNav('teacher', ctx(false)))).toContain('/teacher/syllabus')
  })
})
