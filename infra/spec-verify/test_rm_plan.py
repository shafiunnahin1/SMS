#!/usr/bin/env python3
"""D271: RM planning self-tests - every task blocked, dependencies exist and are acyclic, tables exist, spec references resolve, outputs fresh."""
import copy
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import gen_rm_plan as G

ROOT = Path(__file__).resolve().parents[2]


class RmPlanTests(unittest.TestCase):
    def setUp(self):
        self.scope = G.load(ROOT)

    def reject(self, edit, expected):
        scope = copy.deepcopy(self.scope)
        edit(scope)
        errors = G.validate(ROOT, scope)
        self.assertTrue(any(expected in e for e in errors), errors)

    def test_current_scope_is_valid_deterministic_and_fresh(self):
        self.assertEqual([], G.validate(ROOT, self.scope))
        outputs = G.build(ROOT)
        self.assertEqual(outputs, G.build(ROOT))
        for path, text in zip(G.OUTPUTS, outputs):
            self.assertEqual((ROOT / path).read_text(encoding='utf-8').replace('\r\n', '\n'), text, path)

    def test_every_task_is_blocked(self):
        self.assertTrue(all(t['executable'] is False for t in self.scope['tasks']))
        self.reject(lambda s: s['tasks'][1].__setitem__('executable', True), 'must be non-executable')

    def test_planning_only_flags(self):
        self.reject(lambda s: s.__setitem__('implementation_authorized', True), 'planning only')
        self.reject(lambda s: s.__setitem__('runtime_switch_authorized', True), 'planning only')

    def test_unknown_dependency_is_rejected(self):
        self.reject(lambda s: s['tasks'][2]['after'].append('RM.99'), 'unknown dependency RM.99')

    def test_dependency_cycle_is_rejected(self):
        self.reject(lambda s: s['tasks'][0]['after'].append(s['tasks'][-1]['id']), 'dependency cycle')

    def test_unknown_table_is_rejected(self):
        self.reject(lambda s: s['tasks'][1]['tables'].append('no_such_table'), 'is not in schema.sql')

    def test_unresolved_spec_is_rejected(self):
        self.reject(lambda s: s['tasks'][1]['spec'].append('docs/modules/no-such-file.md'), 'does not resolve')

    def test_duplicate_id_is_rejected(self):
        self.reject(lambda s: s['tasks'].append(copy.deepcopy(s['tasks'][1])), 'duplicate task id')

    def test_no_rm_task_in_guard_task_map(self):
        guard = (ROOT / 'infra/guard/agent_guard.py').read_text(encoding='utf-8')
        for t in self.scope['tasks']:
            self.assertNotIn("'" + t['id'] + "'", guard, t['id'])


if __name__ == '__main__':
    unittest.main()
