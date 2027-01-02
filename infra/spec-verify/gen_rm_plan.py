#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
infra/spec-verify/gen_rm_plan.py - D271: builds the RM (mobile app) planning plan from docs/release/rm-scope.json.
Reads only docs/release/rm-scope.json and (read-only) docs/database/schema.sql for the DDL of each task's tables.
Writes docs/AGENT-PLAN-RM.md and docs/release/rm-plan.json.   Usage: gen_rm_plan.py [root] [--check]
D271: planning only. D273: exactly the server tasks in EXECUTABLE may be executable; every other RM task stays blocked.
Importing this module writes nothing (test_rm_plan.py imports it).
"""
import json
import os
import re
import sys
from pathlib import Path

SCOPE = 'docs/release/rm-scope.json'
SCHEMA = 'docs/database/schema.sql'
OUTPUTS = ('docs/AGENT-PLAN-RM.md', 'docs/release/rm-plan.json')
EXECUTABLE = {'RM.1', 'RM.2', 'RM.3', 'RM.4', 'RM.5', 'RM.11', 'RM.13', 'RM.16'}   # D273 (2); RM.16: D278
TASK_KEYS = ('id', 'title', 'after', 'executable', 'status', 'goal', 'spec', 'modules', 'controllers', 'tables', 'tests', 'done', 'verify', 'scope')


def load(root):
    return json.loads((Path(root) / SCOPE).read_text(encoding='utf-8'))


def ddl_of(schema, table):
    m = re.search(r'^CREATE TABLE ' + re.escape(table) + r' \(.*?\n\);', schema, re.M | re.S)
    return m.group(0).replace('\r\n', '\n') if m else None


def spec_path(ref):
    return ref.split(' ', 1)[0]


def validate(root, scope):
    errors = []
    root = Path(root)
    schema = (root / SCHEMA).read_text(encoding='utf-8')
    if scope.get('release') != 'RM' or scope.get('decision') != 'D268':
        errors.append('scope must be release RM under D268')
    if scope.get('runtime_switch_authorized') is not False:
        errors.append('RM must not switch the runtime or release (D273 (6))')
    if set(scope.get('executable_tasks', [])) != EXECUTABLE or scope.get('executable_decision') != 'D273':
        errors.append('executable_tasks must equal the D273 list')
    tasks = scope.get('tasks', [])
    ids = [t.get('id') for t in tasks]
    if len(ids) != len(set(ids)):
        errors.append('duplicate task id')
    for t in tasks:
        missing = [k for k in TASK_KEYS if k not in t]
        if missing:
            errors.append(f"{t.get('id')}: missing keys {missing}")
            continue
        if t['executable'] is not (t['id'] in EXECUTABLE):
            errors.append(f"{t['id']}: executable must be {t['id'] in EXECUTABLE} (D273 list)")
        for a in t['after']:
            if a not in ids:
                errors.append(f"{t['id']}: unknown dependency {a}")
        for tb in t['tables']:
            if ddl_of(schema, tb) is None:
                errors.append(f"{t['id']}: table {tb} is not in schema.sql")
        for ref in t['spec']:
            if not (root / spec_path(ref)).exists():
                errors.append(f"{t['id']}: spec reference does not resolve: {spec_path(ref)}")
    for tb in scope.get('tables', []):
        if ddl_of(schema, tb) is None:
            errors.append(f'scope table {tb} is not in schema.sql')
    # acyclic dependencies
    graph = {t['id']: t.get('after', []) for t in tasks}
    state = {}

    def visit(n, stack):
        if state.get(n) == 1:
            errors.append('dependency cycle: ' + ' -> '.join(stack + [n]))
            return
        if state.get(n) == 2 or n not in graph:
            return
        state[n] = 1
        for d in graph[n]:
            visit(d, stack + [n])
        state[n] = 2

    for n in graph:
        visit(n, [])
    return errors


def build(root):
    root = Path(root)
    scope = load(root)
    schema = (root / SCHEMA).read_text(encoding='utf-8')
    plan = {
        'release': scope['release'], 'title': scope['title'], 'decision': scope['decision'],
        'generator_decision': 'D271', 'executable_decision': 'D273', 'executable_tasks': sorted(EXECUTABLE, key=lambda i: int(i.split('.')[1])),
        'tasks': [{k: t[k] for k in TASK_KEYS} for t in scope['tasks']],
    }
    lines = [
        f"# AGENT PLAN — RM: {scope['title']}",
        '',
        '> **এই ফাইল হাতে সম্পাদনা করবেন না।** স্বয়ংক্রিয় তৈরি: `python3 infra/spec-verify/gen_rm_plan.py .` (যাচাই: `--check`; উৎস `docs/release/rm-scope.json`; D271)।',
        '> **চালানো যায় (D273, D278):** শুধু সার্ভারের টাস্ক ' + ', '.join(t['id'] for t in scope['tasks'] if t['executable']) + '; বাকি সব বন্ধ, পরের সিদ্ধান্ত পর্যন্ত (package-তালিকা, মানচিত্র-সেবা, store অ্যাকাউন্ট)। guard-এর task-map-এ শুধু এই টাস্কগুলো।',
        f"> **স্থান:** {scope['placement']}",
        '',
        '## ক. টাস্ক-তালিকা',
        '',
        '| টাস্ক | শিরোনাম | নির্ভরতা | টেবিল | অবস্থা |',
        '|---|---|---|---|---|',
    ]
    for t in scope['tasks']:
        lines.append(f"| {t['id']} | {t['title']} | {', '.join(t['after']) or '—'} | {', '.join('`'+x+'`' for x in t['tables']) or '—'} | {'চালানো যায়' if t['executable'] else ('সম্পন্ন' if t['id'] == 'RM.0' else 'বন্ধ')} |")
    lines += ['', '## খ. টাস্ক-বিবরণ', '']
    for t in scope['tasks']:
        lines += [f"### {t['id']} — {t['title']}", '',
                  f"- **অবস্থা:** {t['status']}",
                  f"- **নির্ভরতা:** {', '.join(t['after']) or '—'}",
                  f"- **লক্ষ্য:** {t['goal']}",
                  f"- **spec:** {', '.join('`'+s+'`' for s in t['spec'])}"]
        if t['modules']:
            lines.append(f"- **মডিউল:** {', '.join('`'+m+'`' for m in t['modules'])}")
        if t['controllers']:
            lines.append(f"- **controller (প্রস্তাবিত):** {', '.join('`'+c+'`' for c in t['controllers'])}")
        if t['tests']:
            lines.append(f"- **পরীক্ষা:** {', '.join('`'+x+'`' for x in t['tests'])}")
        lines.append(f"- **শেষ-শর্ত:** {t['done']}")
        if t['verify']:
            lines.append(f"- **যাচাই:** {'; '.join('`'+v+'`' for v in t['verify'])}")
        if t['scope']:
            lines.append(f"- **সীমা:** {t['scope']}")
        for tb in t['tables']:
            lines += ['', f'```sql\n{ddl_of(schema, tb)}\n```']
        lines.append('')
    lines += ['## গ. এই প্ল্যানের বাইরে (ধাপ ২)', '', '- ' + '\n- '.join(scope.get('phase_2_not_in_plan', [])), '',
              '## ঘ. গ্রহণ', '', '- ' + '\n- '.join(scope.get('acceptance', [])), '',
              '## ঙ. বাইরের ইনপুট', '', '- ' + '\n- '.join(scope.get('external', [])), '']
    md = '\n'.join(lines)
    js = json.dumps(plan, ensure_ascii=False, indent=2) + '\n'
    return md, js


def main(argv):
    root = next((a for a in argv[1:] if not a.startswith('--')), os.path.join(os.path.dirname(__file__), '..', '..'))
    errors = validate(root, load(root))
    if errors:
        print('RM plan invalid: ' + '; '.join(errors[:5]))
        return 1
    outputs = build(root)
    if '--check' in argv:
        stale = [p for p, text in zip(OUTPUTS, outputs)
                 if not (Path(root) / p).exists() or (Path(root) / p).read_text(encoding='utf-8').replace('\r\n', '\n') != text]
        if stale:
            print('RM plan is STALE (run: python3 infra/spec-verify/gen_rm_plan.py .): ' + ', '.join(stale))
            return 1
        print(f'RM plan fresh: {len(load(root)["tasks"])} tasks, {len(EXECUTABLE)} executable (D273)')
        return 0
    for p, text in zip(OUTPUTS, outputs):
        (Path(root) / p).write_text(text, encoding='utf-8', newline='\n')
    print(f'wrote {OUTPUTS[0]}, {OUTPUTS[1]}: {len(load(root)["tasks"])} tasks, {len(EXECUTABLE)} executable (D273)')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
