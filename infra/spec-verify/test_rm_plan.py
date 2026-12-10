#!/usr/bin/env python3
"""D271/D273: RM planning self-tests - only the D273 tasks executable, dependencies exist and are acyclic, tables exist, spec references resolve, outputs fresh."""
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

    def test_only_d273_tasks_are_executable(self):
        self.assertEqual(G.EXECUTABLE, {t['id'] for t in self.scope['tasks'] if t['executable']})
        pick = lambda s, i: next(t for t in s['tasks'] if t['id'] == i)
        self.reject(lambda s: pick(s, 'RM.6').__setitem__('executable', True), 'executable must be False')
        self.reject(lambda s: pick(s, 'RM.1').__setitem__('executable', False), 'executable must be True')
        self.reject(lambda s: s['executable_tasks'].append('RM.6'), 'must equal the D273 list')

    def test_d278_offline_content_tasks(self):
        # D278: RM.16 (server) runs after RM.2; RM.17 (app screen) stays blocked until the app base exists
        self.assertIn('RM.16', G.EXECUTABLE)
        self.assertNotIn('RM.17', G.EXECUTABLE)
        pick = lambda s, i: next(t for t in s['tasks'] if t['id'] == i)
        rm16, rm17 = pick(self.scope, 'RM.16'), pick(self.scope, 'RM.17')
        self.assertEqual(['RM.2'], rm16['after'])
        self.assertEqual([], rm16['tables'])
        self.assertFalse(rm17['executable'])
        self.assertIn('RM.16', rm17['after'])
        self.reject(lambda s: pick(s, 'RM.17').__setitem__('executable', True), 'executable must be False')

    def test_no_runtime_switch(self):
        self.reject(lambda s: s.__setitem__('runtime_switch_authorized', True), 'must not switch')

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

    def test_guard_task_map_opens_no_blocked_rm_task(self):
        guard = (ROOT / 'infra/guard/agent_guard.py').read_text(encoding='utf-8')
        for t in self.scope['tasks']:
            if not t['executable']:
                self.assertNotIn("'" + t['id'] + "':", guard, t['id'])


if __name__ == '__main__':
    unittest.main()
