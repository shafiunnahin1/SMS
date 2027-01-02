#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
infra/guard/agent_guard.py - turns the rules of docs/ops/agent-guardrails.md into a check that FAILS a commit range. Run it in CI (the agent cannot skip CI) and in a local hook.

    python3 infra/guard/agent_guard.py --base origin/develop --head HEAD      # every non-merge commit in base..head
    python3 infra/guard/agent_guard.py --staged --msg-file .git/COMMIT_EDITMSG # the index against HEAD (commit-msg hook: the trailers are in the message file)
    python3 infra/guard/agent_guard.py --list-checks

Checks (the ids are cited by docs/ops/agent-guardrails.md and verified by verify.py):
  C1  protected      a protected path (infra/guard/protected-paths.txt) changed without `Change-Request: D<n>` naming an existing decision; LOCKED-DECISIONS is append-only
  C2  migrations     an existing migration file was edited / deleted / renamed (migrations are append-only)
  C3  scope-tables   a NEW migration touches a table that does not belong to the current release (api/config/release.php -> docs/release/r*-scope.json)
  C4  scope-routes   a route file names a controller that belongs to a LATER release
  C5  tests          a test file was deleted, got a skip/only marker, or lost assertions
  C7  forbidden      forbidden code in added lines (tenant-scope bypass, raw bulk writes, money as float, env() outside config, debug output, hex colours in components, token in localStorage, ...)
  C8  secrets        a secret-looking string or a committed .env
  C9  task-order     a code commit lacks `Task: <id>`, names an unknown / later-release / BLOCKED task, or the task's dependencies are not [x] in docs/PROGRESS.md
  C10 progress       a code commit did not update PROGRESS, un-checked a line, or checked a task other than its own
  C11 size           too many files / lines in one commit (split the task)
  C12 release        api/config/release.php changed without `Release: R1|R3|FULL`, with the wrong module list, or before the previous release was accepted
  C14 dependencies   composer.json / package.json dependencies or lockfiles changed outside the scaffold tasks without a Change-Request
Exit 0 = clean (warnings allowed), 1 = at least one failure, 2 = the guard itself could not run.
A justified exception on one line: append `guard:allow(<rule>)` - it is reported as a WARNING for the human reviewer.
"""
import os, re, sys, json, hashlib, subprocess, fnmatch, argparse

CHECKS = ['C1', 'C2', 'C3', 'C4', 'C5', 'C7', 'C8', 'C9', 'C10', 'C11', 'C12', 'C14']
FRAMEWORK_TABLES = {'migrations', 'jobs', 'job_batches', 'failed_jobs', 'personal_access_tokens', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'notifications'}
SCAFFOLD_TASKS = {'0.1', '0.2', '0.3'}
CODE_DIRS = ('api/', 'frontend/')
WARN_FILES, WARN_LINES, FAIL_FILES, FAIL_LINES = 40, 1500, 80, 4000
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
EMPTY_TREE = None   # resolved lazily with `git hash-object -t tree /dev/null`

def git(root, *args, check=True):
    r = subprocess.run(['git', '-C', root] + list(args), capture_output=True, text=True, encoding='utf-8', errors='replace')
    if check and r.returncode != 0: raise RuntimeError(f"git {' '.join(args)} failed: {r.stderr.strip()}")
    return r.stdout

def empty_tree(root):
    global EMPTY_TREE
    if not EMPTY_TREE: EMPTY_TREE = git(root, 'hash-object', '-t', 'tree', '/dev/null').strip()
    return EMPTY_TREE

# D111 clause 7 / D139: R2.1 tasks whose refined scope a locked decision approved -> (decision, dependencies); all other R2.1 tasks stay blocked
R21_APPROVED = {'R2.1.0': ('D109', ['R3.A']), 'R2.1.1': ('D111', ['R2.1.0']), 'R2.1.2': ('D114', ['R2.1.1']), 'R2.1.2-language-curriculum': ('D145', ['R2.1.2']), 'R2.1.2-gap-fill-authoring': ('D142', ['R2.1.2']), 'R2.1.2-graph-tool-viewport': ('D146', ['R2.1.2']), 'R2.1.2-ai-prompt-library': ('D151', ['R2.1.2']), 'R2.1.2-json-v5-language-curriculum-import': ('D152', ['R2.1.2']), 'R2.1.3-json-toon-import': ('D123', ['R2.1.2']), 'R2.1.4': ('D124', ['R2.1.3']), 'R2.1.5': ('D126', ['R2.1.4']), 'R2.1.6': ('D127', ['R2.1.5']), 'R2.1.7': ('D158', ['R2.1.6']), 'AI-P1.1': ('D164', ['R2.1.7']), 'AI-P1.2': ('D164', ['AI-P1.1']), 'AI-P1.3': ('D164', ['AI-P1.2']), 'AI-P1.4': ('D164', ['AI-P1.3']), 'AI-P1.5': ('D164', ['AI-P1.4']), 'AI-P1.6': ('D164', ['AI-P1.5']), 'AI-P1.6.1': ('D164', ['AI-P1.6']), 'ST.1': ('D165', ['AI-P1.6.1']), 'ST.2': ('D165', ['ST.1']), 'ST.3': ('D165', ['ST.2']), 'ST.4': ('D165', ['ST.3']), 'ST.5': ('D165', ['ST.4']), 'ST.6': ('D165', ['ST.5']), 'AI-Q1': ('D166', ['AI-P1.6.1']), 'AI-Q2': ('D166', ['AI-Q1']), 'AI-Q3': ('D166', ['AI-Q2']), 'AI-Q4': ('D166', ['AI-Q3']), 'STW.1': ('D169', ['AI-Q4']), 'STW.2': ('D169', ['STW.1']), 'STW.3': ('D169', ['STW.2']), 'STW.4': ('D169', ['STW.3']), 'STW.5': ('D169', ['STW.4']), 'AI-Q4S': ('D168', ['AI-Q4', 'STW.5']), 'STIM.3': ('D171', ['STW.5']), 'STIM.1': ('D171', ['STIM.3']), 'STIM.2': ('D171', ['STIM.1']), 'BASE.1': ('D172', ['STIM.3']), 'BASE.2': ('D172', ['BASE.1']), 'BASE.3': ('D172', ['BASE.2']), 'SETC.1': ('D173', ['STIM.2']), 'SETC.2': ('D173', ['SETC.1']), 'QBF.1': ('D175', ['SETC.2']), 'QBS.1': ('D176', ['QBF.1']), 'QBG.1': ('D178', ['QBS.1']), 'PDFW.1': ('D185', ['QBG.1']), 'SUB.1': ('D187', ['PDFW.1']), 'SUB.2': ('D187', ['SUB.1']), 'SUB.3': ('D187', ['SUB.2']), 'SVR.1': ('D188', ['SUB.3']), 'R1-SUP': ('D190', ['SVR.1']), 'R2.1.8': ('D191', ['R2.1.7']), 'R2.1.9': ('D192', ['R2.1.8']), 'NTC.1': ('D193', ['R2.1.9']), 'ADM.1': ('D193', ['NTC.1']), 'RTN.1': ('D193', ['ADM.1']), 'SUP.1': ('D193', ['RTN.1']), 'MIG.1': ('D193', ['SUP.1']), 'EXP.1': ('D193', ['MIG.1']), 'STP.1': ('D195', ['EXP.1']), 'R1.1-ACC': ('D195', ['STP.1']), 'OPS.1': ('D196', ['R1.1-ACC']), 'AAD.1': ('D197', ['OPS.1']), 'AAD.2': ('D197', ['AAD.1']), 'AAD.3': ('D197', ['AAD.2']), 'AAD.4': ('D197', ['AAD.3']), 'AAD.5': ('D197', ['AAD.4']), 'AAD.6': ('D197', ['AAD.5']), 'SUBL.1': ('D200', ['AAD.6']), 'SUBL.2': ('D200', ['SUBL.1']), 'SUBL.3': ('D200', ['SUBL.2']), 'SUBL.4': ('D200', ['SUBL.3']), 'SUBL.5': ('D200', ['SUBL.4']), 'SUBL.6': ('D200', ['SUBL.5']), 'SUBM.1': ('D201', ['SUBL.6']), 'SUBM.2': ('D201', ['SUBM.1']), 'SUBM.3': ('D201', ['SUBM.2']), 'PUB.1': ('D202', ['SUBM.3']), 'PUB.2': ('D202', ['PUB.1']), 'PUB.3': ('D202', ['PUB.2']), 'PUB.4': ('D202', ['PUB.3']), 'REF.1': ('D203', ['PUB.1']), 'GAP.1': ('D204', ['REF.1']), 'GAP.2': ('D204', ['GAP.1']), 'GAP.3': ('D204', ['GAP.2']), 'GAP.4': ('D204', ['GAP.3']), 'PERM.1': ('D205', ['GAP.4']), 'PERM.2': ('D205', ['PERM.1']), 'PERM.3': ('D205', ['PERM.2']), 'TDM.1': ('D206', ['PERM.3']), 'TDM.2': ('D206', ['TDM.1']), 'TDM.3': ('D206', ['TDM.2']), 'TDM.4': ('D206', ['TDM.3']), 'MODE.1': ('D207', ['TDM.4']), 'NET.1': ('D207', ['MODE.1']), 'SMSC.1': ('D208', ['NET.1']), 'SMSC.2': ('D208', ['SMSC.1']), 'SMSC.3': ('D208', ['SMSC.2']), 'ACY.1': ('D209', ['SMSC.3']), 'ACY.2': ('D209', ['ACY.1']), 'ACY.3': ('D209', ['ACY.2']), 'ACY.4': ('D209', ['ACY.3']), 'ACY.5': ('D209', ['ACY.4']), 'MEMO.1': ('D210', ['ACY.5']), 'PTC.1': ('D210', ['MEMO.1']), 'CERT.1': ('D210', ['PTC.1']), 'LTR.1': ('D210', ['CERT.1']), 'INST.1': ('D211', ['LTR.1']), 'INST.2': ('D211', ['INST.1']), 'HW.1': ('D212', ['INST.2']), 'HW.2': ('D212', ['HW.1']), 'CAL.1': ('D213', ['HW.2']), 'CAL.2': ('D213', ['CAL.1']), 'CAL.3': ('D213', ['CAL.2']), 'MAD.1': ('D214', ['CAL.3']), 'MAD.2': ('D214', ['MAD.1']), 'MAD.3': ('D214', ['MAD.2']), 'MAD.4': ('D214', ['MAD.3']), 'RISK.1': ('D216', ['MAD.4']), 'RISK.2': ('D216', ['RISK.1']), 'OPAY.1': ('D217', ['RISK.2']), 'OPAY.2': ('D217', ['OPAY.1']), 'OPAY.3': ('D217', ['OPAY.2']), 'WAL.1': ('D218', ['OPAY.3']), 'WAL.2': ('D218', ['WAL.1']), 'WAL.3': ('D218', ['WAL.2']), 'WAL.4': ('D218', ['WAL.3']), 'TPO.1': ('D223', ['WAL.4']), 'TPO.2': ('D223', ['TPO.1']), 'SYL.1': ('D224', ['TPO.2']), 'SYL.2': ('D224', ['SYL.1']), 'SYL.3': ('D224', ['SYL.2']), 'LIB.1': ('D227', ['SYL.3']), 'LIB.2': ('D227', ['LIB.1']), 'TRN.1': ('D229', ['LIB.2']), 'TRN.2': ('D229', ['TRN.1']), 'OCL.1': ('D231', ['TRN.2']), 'OCL.2': ('D231', ['OCL.1']), 'STW.6': ('D232', ['OCL.2']), 'HST.1': ('D233', ['STW.6']), 'HST.2': ('D233', ['HST.1']), 'HST.3': ('D233', ['HST.2']), 'HST.4': ('D233', ['HST.3']), 'HST.5': ('D233', ['HST.4']), 'MTG.1': ('D235', ['HST.5']), 'MTG.2': ('D235', ['MTG.1']), 'HLT.1': ('D235', ['MTG.2']), 'HLT.2': ('D235', ['HLT.1']), 'BHV.1': ('D235', ['HLT.2']), 'BHV.2': ('D235', ['BHV.1']), 'SCH.1': ('D236', ['BHV.2']), 'SCH.2': ('D236', ['SCH.1']), 'SCH.3': ('D236', ['SCH.2']), 'QZ.1': ('D237', ['SCH.3']), 'MST.1': ('D238', ['QZ.1']), 'MST.2': ('D238', ['MST.1']), 'DRK.1': ('D239', ['MST.2']), 'VIS.1': ('D240', ['DRK.1']), 'VIS.2': ('D240', ['VIS.1']), 'EVT.1': ('D242', ['VIS.2']), 'EVT.2': ('D242', ['EVT.1']), 'ALM.1': ('D243', ['EVT.2']), 'ALM.2': ('D243', ['ALM.1']), 'SYLM.1': ('D246', ['ALM.2']), 'PDFS.1': ('D245', ['SYLM.1']), 'CPD.1': ('D244', ['PDFS.1']), 'CPD.2': ('D244', ['CPD.1']), 'OQZ.1': ('D247', ['CPD.2']), 'OQZ.2': ('D247', ['OQZ.1']), 'OQZ.3': ('D247', ['OQZ.2']), 'OQZ.4': ('D247', ['OQZ.3']), 'ANL.1': ('D248', ['OQZ.4']), 'ANL.2': ('D248', ['ANL.1']), 'ANL.3': ('D248', ['ANL.2']), 'ADV.1': ('D249', ['ANL.3']), 'ADV.2': ('D249', ['ADV.1']), 'ADV.3': ('D249', ['ADV.2']), 'MB.1': ('D250', ['ADV.3']), 'MB.2': ('D250', ['MB.1']), 'MB.3': ('D250', ['MB.2']), 'LND.1': ('D251', ['MB.3']), 'LND.2': ('D251', ['LND.1']), 'FNT.1': ('D252', ['LND.2']), 'DSH.1': ('D253', ['FNT.1']), 'SAP.6': ('D260', ['DSH.1']), 'LOGO.1': ('D262', ['SAP.6']), 'WQR.1': ('D263', ['LOGO.1']), 'WQR.2': ('D263', ['WQR.1']), 'WQR.3': ('D264', ['WQR.2']), 'BKM.1': ('D265', ['WQR.3']), 'BKM.2': ('D265', ['BKM.1']), 'REG.1': ('D266', ['BKM.1']), 'REG.2': ('D266', ['REG.1']), 'SBAL.1': ('D267', ['REG.2']), 'SBAL.2': ('D267', ['SBAL.1']), 'SAP.1': ('D260', ['SAP.6']), 'SAP.2': ('D260', ['SAP.1']), 'SAP.3': ('D260', ['SAP.2']), 'SAP.4': ('D260', ['SAP.3']), 'SAP.5': ('D260', ['SAP.4']), 'QBK.1': ('D177', ['QBS.1']), 'QBO.1': ('D179', ['QBS.1']), 'QBO.3': ('D181', ['QBO.1']), 'QBO.2': ('D180', ['QBS.1']), 'QBR.1': ('D174', ['SETC.2']), 'AI-Q5': ('D166', ['AI-Q4S']), 'AI-Q6': ('D166', ['AI-Q5'])}
R21_ADDITIONAL_DECISIONS = {'R2.1.3-json-toon-import': ['D150']}
R21_REQUIRED_TRAILERS = {'AI-Q1': ['D166'], 'AI-Q2': ['D166'], 'AI-Q3': ['D166'], 'AI-Q4': ['D166'], 'STW.1': ['D169'], 'STW.2': ['D169'], 'STW.3': ['D169'], 'STW.4': ['D169'], 'STW.5': ['D169'], 'AI-Q4S': ['D166', 'D168'], 'STIM.3': ['D171'], 'STIM.1': ['D171'], 'STIM.2': ['D171'], 'BASE.1': ['D172'], 'BASE.2': ['D172'], 'BASE.3': ['D172'], 'SETC.1': ['D173'], 'SETC.2': ['D173'], 'QBF.1': ['D175'], 'QBS.1': ['D176'], 'QBG.1': ['D178'], 'PDFW.1': ['D185'], 'SUB.1': ['D187'], 'SUB.2': ['D187'], 'SUB.3': ['D187'], 'SVR.1': ['D188'], 'R1-SUP': ['D190'], 'R2.1.8': ['D191'], 'R2.1.9': ['D192'], 'NTC.1': ['D193'], 'ADM.1': ['D193'], 'RTN.1': ['D193'], 'SUP.1': ['D193'], 'MIG.1': ['D193'], 'EXP.1': ['D193'], 'STP.1': ['D195'], 'R1.1-ACC': ['D195'], 'OPS.1': ['D196'], 'AAD.1': ['D197'], 'AAD.2': ['D197'], 'AAD.3': ['D197'], 'AAD.4': ['D197'], 'AAD.5': ['D197'], 'AAD.6': ['D197'], 'SUBL.1': ['D200'], 'SUBL.2': ['D200'], 'SUBL.3': ['D200'], 'SUBL.4': ['D200'], 'SUBL.5': ['D200'], 'SUBL.6': ['D200'], 'SUBM.1': ['D201'], 'SUBM.2': ['D201'], 'SUBM.3': ['D201'], 'PUB.1': ['D202'], 'PUB.2': ['D202'], 'PUB.3': ['D202'], 'PUB.4': ['D202'], 'REF.1': ['D203'], 'GAP.1': ['D204'], 'GAP.2': ['D204'], 'GAP.3': ['D204'], 'GAP.4': ['D204'], 'PERM.1': ['D205'], 'PERM.2': ['D205'], 'PERM.3': ['D205'], 'TDM.1': ['D206'], 'TDM.2': ['D206'], 'TDM.3': ['D206'], 'TDM.4': ['D206'], 'MODE.1': ['D207'], 'NET.1': ['D207'], 'SMSC.1': ['D208'], 'SMSC.2': ['D208'], 'SMSC.3': ['D208'], 'ACY.1': ['D209'], 'ACY.2': ['D209'], 'ACY.3': ['D209'], 'ACY.4': ['D209'], 'ACY.5': ['D209'], 'MEMO.1': ['D210'], 'PTC.1': ['D210'], 'CERT.1': ['D210'], 'LTR.1': ['D210'], 'INST.1': ['D211'], 'INST.2': ['D211'], 'HW.1': ['D212'], 'HW.2': ['D212'], 'CAL.1': ['D213'], 'CAL.2': ['D213'], 'CAL.3': ['D213'], 'MAD.1': ['D214'], 'MAD.2': ['D214'], 'MAD.3': ['D214'], 'MAD.4': ['D214'], 'RISK.1': ['D216'], 'RISK.2': ['D216'], 'OPAY.1': ['D217'], 'OPAY.2': ['D217'], 'OPAY.3': ['D217'], 'WAL.1': ['D218'], 'WAL.2': ['D218'], 'WAL.3': ['D218'], 'WAL.4': ['D218'], 'TPO.1': ['D223'], 'TPO.2': ['D223'], 'SYL.1': ['D224'], 'SYL.2': ['D224'], 'SYL.3': ['D224'], 'LIB.1': ['D227'], 'LIB.2': ['D227'], 'TRN.1': ['D229'], 'TRN.2': ['D229'], 'OCL.1': ['D231'], 'OCL.2': ['D231'], 'STW.6': ['D232'], 'HST.1': ['D233'], 'HST.2': ['D233'], 'HST.3': ['D233'], 'HST.4': ['D233'], 'HST.5': ['D233'], 'MTG.1': ['D235'], 'MTG.2': ['D235'], 'HLT.1': ['D235'], 'HLT.2': ['D235'], 'BHV.1': ['D235'], 'BHV.2': ['D235'], 'SCH.1': ['D236'], 'SCH.2': ['D236'], 'SCH.3': ['D236'], 'QZ.1': ['D237'], 'MST.1': ['D238'], 'MST.2': ['D238'], 'DRK.1': ['D239'], 'VIS.1': ['D240'], 'VIS.2': ['D240'], 'EVT.1': ['D242'], 'EVT.2': ['D242'], 'ALM.1': ['D243'], 'ALM.2': ['D243'], 'SYLM.1': ['D246'], 'PDFS.1': ['D245'], 'CPD.1': ['D244'], 'CPD.2': ['D244'], 'OQZ.1': ['D247'], 'OQZ.2': ['D247'], 'OQZ.3': ['D247'], 'OQZ.4': ['D247'], 'ANL.1': ['D248'], 'ANL.2': ['D248'], 'ANL.3': ['D248'], 'ADV.1': ['D249'], 'ADV.2': ['D249'], 'ADV.3': ['D249'], 'MB.1': ['D250'], 'MB.2': ['D250'], 'MB.3': ['D250'], 'LND.1': ['D251'], 'LND.2': ['D251'], 'FNT.1': ['D252'], 'DSH.1': ['D253'], 'SAP.6': ['D260'], 'LOGO.1': ['D262'], 'WQR.1': ['D263'], 'WQR.2': ['D263'], 'WQR.3': ['D264'], 'BKM.1': ['D265'], 'BKM.2': ['D265'], 'REG.1': ['D266'], 'REG.2': ['D266'], 'SBAL.1': ['D267'], 'SBAL.2': ['D267'], 'SAP.1': ['D260'], 'SAP.2': ['D260'], 'SAP.3': ['D260'], 'SAP.4': ['D260'], 'SAP.5': ['D260'], 'QBK.1': ['D177'], 'QBO.1': ['D179'], 'QBO.3': ['D181'], 'QBO.2': ['D180'], 'QBR.1': ['D174'], 'AI-Q5': ['D166'], 'AI-Q6': ['D166'], 'ST.1': ['D165'], 'ST.2': ['D165'], 'ST.3': ['D165'], 'ST.4': ['D165'], 'ST.5': ['D165'], 'ST.6': ['D165'], 'AI-P1.6.1': ['D164'], 'AI-P1.1': ['D164'], 'AI-P1.2': ['D164'], 'AI-P1.3': ['D164'], 'AI-P1.4': ['D164'], 'AI-P1.5': ['D164'], 'AI-P1.6': ['D164'], 'R2.1.3-json-toon-import': ['D123', 'D150'], 'R2.1.2-ai-prompt-library': ['D151'], 'R2.1.2-json-v5-language-curriculum-import': ['D152']}
# D170: direct principal activation follows the staff student view and precedes staff admission.
R21_APPROVED.update({'D170.1': ('D170', ['STW.2']), 'STW.3': ('D169', ['D170.1'])})
# D273: RM (mobile app) server tasks; every other RM task stays blocked.
R21_APPROVED.update({'RM.1': ('D273', ['R3.A']), 'RM.2': ('D273', ['RM.1']), 'RM.3': ('D273', ['RM.2']), 'RM.4': ('D273', ['RM.3']), 'RM.5': ('D273', ['RM.1']), 'RM.11': ('D273', ['RM.3']), 'RM.13': ('D273', ['RM.3', 'RM.5'])})
R21_APPROVED.update({'RM.16': ('D278', ['RM.2'])})   # D278: offline question bank and study content, server
R21_TABLES_RM = {'RM.2': {'notices': 'D276'}}   # D276: updated_at on notices for the RM change feed
R21_REQUIRED_TRAILERS.update({'D170.1': ['D170']})
# D119: qbank's tool files copied unchanged (D118); C7 and C11 skip them, a sha256 manifest pins them instead
QBANK_VENDOR = 'frontend/public/vendor/qbank/'
QBANK_MANIFEST = QBANK_VENDOR + 'MANIFEST.sha256'
# D122: the local OCR copy (D121) follows the same rule; its wasm files' base64 also trips the AWS-key pattern, so C8's text scan skips it
TESS_VENDOR = 'frontend/public/vendor/tesseract/'
# D127: the local pdf.js and heic2any copies for reading scanned OMR sheets, pinned the same way
PINNED = {QBANK_VENDOR: 'D119', TESS_VENDOR: 'D122', 'frontend/public/vendor/pdfjs/': 'D127', 'frontend/public/vendor/heic2any/': 'D127'}
# D115/D139: each explicitly approved R2.1 task's new tables and approving decision
R21_TABLES = {'R2.1.2': {'qb_graph_datasets': 'D115'}, 'R2.1.2-language-curriculum': {'qb_curriculum_versions': 'D139', 'qb_curriculum_nodes': 'D139', 'qb_question_curriculum_nodes': 'D139', 'qb_curriculum_version_class_level': 'D145'}, 'R2.1.2-graph-tool-viewport': {}, 'R2.1.3': {'qb_import_batches': 'D123', 'qb_import_records': 'D123'}, 'R2.1.4': {'qb_import_batches': 'D124', 'qb_import_records': 'D124'}, 'R2.1.5': {'qb_paper_folders': 'D126', 'qb_paper_variants': 'D126', 'qb_blueprints': 'D126', 'qb_blueprint_items': 'D126', 'qb_papers': 'D126'}, 'R2.1.6': {'qb_omr_forms': 'D127', 'qb_omr_scans': 'D127'}, 'R2.1.7': {'exam_papers': 'D158', 'exam_result_sms': 'D161', 'exam_mark_submissions': 'D162'}, 'AI-P1.1': {'ai_conversations': 'D164', 'ai_messages': 'D164', 'ai_reviews': 'D164', 'ai_answer_bank': 'D164', 'qb_questions': 'D164', 'qb_question_options': 'D164', 'qb_creative_parts': 'D164', 'qb_curriculum_nodes': 'D164'}, 'AI-P1.2': {'ai_answer_reveals': 'D164'}, 'AI-P1.6.1': {'ai_messages': 'D164'}, 'ST.1': {'institutions': 'D165', 'learner_profiles': 'D165'}, 'ST.2': {'qb_exam_batches': 'D165', 'learner_profiles': 'D165', 'qb_student_unlocks': 'D165'}, 'ST.3': {'qb_student_scope_access': 'D165', 'qb_prices': 'D165', 'qb_student_orders': 'D165'}, 'ST.4': {'qb_practice_attempts': 'D165'}, 'ST.6': {'ai_answer_reveals': 'D165', 'ai_conversations': 'D165'}, 'AI-Q4': {'ai_help_articles': 'D166'}, 'STW.5': {'staff_attendance_grants': 'D169'}, 'AI-Q5': {'ai_attachments': 'D166'}, 'SETC.1': {'qb_paper_variants': 'D173'}}
D148_MIGRATION_FIX = 'api/database/migrations/2026_10_22_000001_create_qb_curriculum_version_class_level.php'
R21_TABLES.update({'QBO.2': {'qb_paper_revisions': 'D180', 'qb_paper_variants': 'D180', 'qb_omr_forms': 'D180'}, 'SUB.1': {'module_prices': 'D187', 'institution_module_subscriptions': 'D187', 'subscription_invoice_lines': 'D187'}, 'SUB.2': {'coupons': 'D187', 'coupon_redemptions': 'D187'}, 'NTC.1': {'notices': 'D193', 'notice_receipts': 'D193'}, 'ADM.1': {'exams': 'D193'}, 'RTN.1': {'routines': 'D193'}, 'SUP.1': {'support_tickets': 'D193', 'support_ticket_messages': 'D193'}, 'MIG.1': {'import_jobs': 'D193', 'import_rows': 'D193'}, 'EXP.1': {'tenant_exports': 'D193'}, 'AAD.1': {'due_block_exemptions': 'D197'}, 'AAD.2': {'result_sheets': 'D197', 'final_results': 'D197'}, 'AAD.3': {'student_leave_requests': 'D197'}, 'AAD.4': {'period_attendances': 'D197'}, 'AAD.5': {'routine_blocks': 'D197'}, 'SUBL.1': {'leave_substitution_operations': 'D200', 'leave_substitution_slots': 'D200', 'leave_substitution_events': 'D200'}, 'PUB.1': {'admission_leads': 'D202'}, 'REF.1': {'admission_leads': 'D203'}, 'PERM.1': {'teacher_feature_overrides': 'D205'}, 'SMSC.1': {'sms_logs': 'D208'}, 'ACY.1': {'admission_cycles': 'D209', 'admission_draws': 'D209', 'admission_leads': 'D209'}, 'ACY.2': {'lead_payments': 'D209'}, 'MEMO.1': {'memo_files': 'D210', 'memo_numbers': 'D210'}, 'PTC.1': {'tc_certificates': 'D210'}, 'CERT.1': {'certificates': 'D210'}, 'LTR.1': {'official_letters': 'D210', 'notices': 'D210'}, 'INST.1': {'fee_installment_plans': 'D211', 'fee_installments': 'D211'}, 'INST.2': {'fee_installments': 'D211'}, 'HW.1': {'homeworks': 'D212'}, 'HW.2': {'homework_submissions': 'D212'}, 'CAL.2': {'institution_events': 'D213', 'event_registrations': 'D213'}, 'CAL.3': {'exam_seat_plans': 'D213'}, 'MAD.1': {'hifz_records': 'D214'}, 'RISK.1': {'risk_flags': 'D216'}, 'OPAY.1': {'online_payments': 'D217', 'institution_payment_gateways': 'D217'}, 'WAL.1': {'wallet_recharge_requests': 'D218'}, 'WQR.1': {'wallet_recharge_requests': 'D263'}, 'BKM.1': {'platform_settings': 'D265'}, 'WAL.2': {'sms_credit_transactions': 'D218'}, 'WAL.3': {'user_wallets': 'D218', 'user_wallet_transactions': 'D218'}, 'TPO.1': {'teacher_payouts': 'D223'}, 'SYL.1': {'syllabus_units': 'D224', 'lesson_plans': 'D224', 'syllabus_coverage': 'D224'}, 'LIB.1': {'books': 'D227', 'book_issues': 'D227'}, 'TRN.1': {'vehicles': 'D229', 'transport_routes': 'D229', 'route_stops': 'D229', 'student_transport': 'D229'}, 'OCL.1': {'online_classes': 'D231'}, 'HST.1': {'hostels': 'D233', 'hostel_rooms': 'D233', 'hostel_allocations': 'D233'}, 'HST.3': {'hostels': 'D233', 'hostel_allocations': 'D233', 'hostel_meal_offs': 'D233', 'hostel_mess_bazar': 'D233', 'hostel_mess_months': 'D233', 'hostel_mess_bills': 'D233'}, 'HST.4': {'hostel_visitors': 'D233', 'hostel_attendance': 'D233'}, 'MTG.1': {'parent_meetings': 'D235'}, 'HLT.1': {'student_health_records': 'D235'}, 'BHV.1': {'behavior_logs': 'D235'}, 'SCH.1': {'scholarships': 'D236', 'scholarship_applications': 'D236'}, 'VIS.1': {'visitor_logs': 'D240'}, 'EVT.1': {'event_results': 'D242'}, 'ALM.1': {'alumni': 'D243'}, 'CPD.1': {'training_programs': 'D244', 'teacher_trainings': 'D244'}, 'OQZ.1': {'online_exams': 'D247', 'exam_questions': 'D247', 'exam_attempts': 'D247', 'sms_credit_transactions': 'D247'}, 'OQZ.4': {'exam_attempts': 'D247', 'exam_attempt_recordings': 'D247'}, 'ADV.1': {'attendance_devices': 'D249', 'person_credentials': 'D249', 'device_punches': 'D249'}})
R21_TABLES.update(R21_TABLES_RM)
# D270: custom domains through Cloudflare for SaaS (CDM.1 backend + institution_domains, CDM.2 screen); D272: public signups get the trial (LND.3)
R21_APPROVED.update({'CDM.1': ('D270', ['LND.2']), 'CDM.2': ('D270', ['CDM.1']), 'LND.3': ('D272', ['LND.2'])})
R21_TABLES.update({'CDM.1': {'institution_domains': 'D270'}})
# D274: guardian mobile number optional when the institution admits a student (GPH.1)
R21_APPROVED.update({'GPH.1': ('D274', ['STW.3'])})
# D275: admission fee, discounts and free admission (ADF.1-ADF.4)
R21_APPROVED.update({'ADF.1': ('D275', ['GPH.1']), 'ADF.2': ('D275', ['ADF.1']), 'ADF.3': ('D275', ['ADF.2']), 'ADF.4': ('D275', ['ADF.3'])})
R21_TABLES.update({'ADF.1': {'fee_waivers': 'D275', 'fee_categories': 'D275', 'students': 'D275', 'enrollments': 'D275', 'fee_payments': 'D275'}})
R21_CONTROLLERS = {'SUB.2': {'CouponController': 'D187'}, 'NTC.1': {'NoticeController': 'D193', 'NoticeAckController': 'D193'}, 'RTN.1': {'RoutineController': 'D193'}, 'SUP.1': {'SupportTicketController': 'D193', 'SuperSupportController': 'D193'}, 'EXP.1': {'ExportController': 'D193', 'SuperBackupController': 'D193', 'SuperImportController': 'D193'}, 'AAD.1': {'DueBlockController': 'D197'}, 'AAD.2': {'ResultSheetController': 'D197'}, 'AAD.3': {'StudentLeaveController': 'D197'}, 'AAD.4': {'PeriodAttendanceController': 'D197'}, 'AAD.5': {'RoutineBlockController': 'D197'}, 'AAD.6': {'MarksLockController': 'D197'}, 'SUBL.4': {'LeaveSubstitutionController': 'D200'}, 'SUBL.5': {'LeaveSubstitutionController': 'D200', 'SubstitutionOfferController': 'D200'}, 'SUBM.3': {'LeaveSubstitutionController': 'D201', 'SubstitutionOfferController': 'D201'}, 'PUB.1': {'LeadController': 'D202'}, 'PUB.2': {'PublicSiteController': 'D202', 'PublicAdmissionController': 'D202', 'WebsiteSettingsController': 'D202'}, 'PUB.4': {'PublicShellController': 'D202'}, 'REF.1': {'LeadController': 'D203', 'LeadReferralController': 'D203'}, 'GAP.2': {'DashboardController': 'D204'}, 'GAP.3': {'LeadController': 'D204'}, 'PERM.1': {'TeacherFeatureController': 'D205'}, 'PERM.3': {'UserAccessController': 'D205'}, 'MODE.1': {'StaffModeController': 'D207'}, 'SMSC.3': {'SmsEventController': 'D208', 'SmsLogController': 'D208'}, 'ACY.1': {'AdmissionCycleController': 'D209'}, 'ACY.2': {'LeadPaymentController': 'D209'}, 'ACY.3': {'AdmissionListController': 'D209'}, 'ACY.4': {'AdmissionDecisionController': 'D209'}, 'ACY.5': {'PublicAdmissionStatusController': 'D209'}, 'MEMO.1': {'MemoSettingsController': 'D210', 'MemoRegisterController': 'D210'}, 'PTC.1': {'PromotionController': 'D210', 'TcController': 'D210'}, 'CERT.1': {'CertificateController': 'D210'}, 'LTR.1': {'LetterController': 'D210', 'NoticeController': 'D210'}, 'INST.1': {'FeeInstallmentController': 'D211'}, 'INST.2': {'FeeInstallmentController': 'D211'}, 'HW.1': {'HomeworkController': 'D212'}, 'HW.2': {'HomeworkSubmissionController': 'D212'}, 'CAL.1': {'AcademicYearController': 'D213', 'HolidayController': 'D213'}, 'CAL.2': {'InstitutionEventController': 'D213', 'PublicCalendarController': 'D213'}, 'CAL.3': {'ExamSeatPlanController': 'D213'}, 'MAD.1': {'HifzController': 'D214'}, 'MAD.2': {'MadrasaSettingsController': 'D214'}, 'RISK.2': {'RiskController': 'D216'}, 'OPAY.1': {'FeePaymentCallbackController': 'D217'}, 'OPAY.2': {'OnlinePaymentController': 'D217'}, 'OPAY.3': {'PaymentSettingsController': 'D217', 'SuperOnlinePaymentController': 'D217'}, 'WAL.1': {'WalletRechargeController': 'D218', 'SuperWalletRechargeController': 'D218'}, 'WQR.1': {'WalletRechargeController': 'D263', 'SuperWalletRechargeController': 'D263'}, 'WQR.3': {'WalletRechargeController': 'D264', 'SuperWalletRechargeController': 'D264'}, 'WAL.2': {'WalletSubscriptionController': 'D218'}, 'WAL.3': {'StudentWalletController': 'D218', 'StudentWalletCallbackController': 'D218'}, 'WAL.4': {'QbStudentWalletOrderController': 'D218'}, 'TPO.1': {'TeacherPayoutController': 'D223'}, 'TPO.2': {'TeacherPayoutController': 'D223'}, 'SYL.1': {'SyllabusUnitController': 'D224', 'LessonPlanController': 'D224', 'SyllabusCoverageController': 'D224'}, 'SYL.2': {'SyllabusUnitController': 'D224', 'LessonPlanController': 'D224', 'SyllabusCoverageController': 'D224', 'SyllabusReportController': 'D224', 'SyllabusImportController': 'D224'}, 'SYL.3': {'SyllabusUnitController': 'D224', 'LessonPlanController': 'D224', 'SyllabusCoverageController': 'D224', 'SyllabusReportController': 'D224', 'SyllabusImportController': 'D224'}, 'LIB.1': {'LibraryBookController': 'D227', 'LibraryIssueController': 'D227'}, 'LIB.2': {'LibraryBookController': 'D227', 'LibraryIssueController': 'D227'}, 'TRN.1': {'TransportVehicleController': 'D229', 'TransportRouteController': 'D229', 'TransportAssignmentController': 'D229'}, 'TRN.2': {'TransportVehicleController': 'D229', 'TransportRouteController': 'D229', 'TransportAssignmentController': 'D229'}, 'OCL.1': {'OnlineClassController': 'D231'}, 'OCL.2': {'OnlineClassController': 'D231'}, 'HST.1': {'HostelController': 'D233', 'HostelRoomController': 'D233', 'HostelAllocationController': 'D233', 'HostelMessController': 'D233', 'HostelVisitorController': 'D233', 'HostelAttendanceController': 'D233'}, 'HST.2': {'HostelController': 'D233', 'HostelRoomController': 'D233', 'HostelAllocationController': 'D233', 'HostelMessController': 'D233', 'HostelVisitorController': 'D233', 'HostelAttendanceController': 'D233'}, 'HST.3': {'HostelController': 'D233', 'HostelRoomController': 'D233', 'HostelAllocationController': 'D233', 'HostelMessController': 'D233', 'HostelVisitorController': 'D233', 'HostelAttendanceController': 'D233'}, 'HST.4': {'HostelController': 'D233', 'HostelRoomController': 'D233', 'HostelAllocationController': 'D233', 'HostelMessController': 'D233', 'HostelVisitorController': 'D233', 'HostelAttendanceController': 'D233'}, 'HST.5': {'HostelController': 'D233', 'HostelRoomController': 'D233', 'HostelAllocationController': 'D233', 'HostelMessController': 'D233', 'HostelVisitorController': 'D233', 'HostelAttendanceController': 'D233'}, 'MTG.1': {'ParentMeetingController': 'D235', 'HealthRecordController': 'D235', 'BehaviorLogController': 'D235'}, 'MTG.2': {'ParentMeetingController': 'D235', 'HealthRecordController': 'D235', 'BehaviorLogController': 'D235'}, 'HLT.1': {'ParentMeetingController': 'D235', 'HealthRecordController': 'D235', 'BehaviorLogController': 'D235'}, 'HLT.2': {'ParentMeetingController': 'D235', 'HealthRecordController': 'D235', 'BehaviorLogController': 'D235'}, 'BHV.1': {'ParentMeetingController': 'D235', 'HealthRecordController': 'D235', 'BehaviorLogController': 'D235'}, 'BHV.2': {'ParentMeetingController': 'D235', 'HealthRecordController': 'D235', 'BehaviorLogController': 'D235'}, 'SCH.1': {'ScholarshipController': 'D236', 'ScholarshipApplicationController': 'D236'}, 'SCH.2': {'ScholarshipController': 'D236', 'ScholarshipApplicationController': 'D236'}, 'SCH.3': {'ScholarshipController': 'D236', 'ScholarshipApplicationController': 'D236'}, 'MST.1': {'QbMistakeController': 'D238'}, 'MST.2': {'QbMistakeController': 'D238'}, 'VIS.1': {'VisitorLogController': 'D240'}, 'VIS.2': {'VisitorLogController': 'D240'}, 'EVT.1': {'EventResultController': 'D242'}, 'EVT.2': {'EventResultController': 'D242'}, 'ALM.1': {'AlumniController': 'D243'}, 'ALM.2': {'AlumniController': 'D243'}, 'CPD.1': {'TrainingProgramController': 'D244', 'TeacherTrainingController': 'D244'}, 'CPD.2': {'TrainingProgramController': 'D244', 'TeacherTrainingController': 'D244'}, 'OQZ.1': {'OnlineExamController': 'D247', 'OnlineExamQuestionController': 'D247', 'OnlineExamAttemptController': 'D247', 'OnlineExamProctorController': 'D247', 'SuperOnlineQuizFeeController': 'D247'}, 'OQZ.2': {'OnlineExamController': 'D247', 'OnlineExamQuestionController': 'D247', 'OnlineExamAttemptController': 'D247', 'OnlineExamProctorController': 'D247', 'SuperOnlineQuizFeeController': 'D247'}, 'OQZ.3': {'OnlineExamController': 'D247', 'OnlineExamQuestionController': 'D247', 'OnlineExamAttemptController': 'D247', 'OnlineExamProctorController': 'D247', 'SuperOnlineQuizFeeController': 'D247'}, 'OQZ.4': {'OnlineExamController': 'D247', 'OnlineExamQuestionController': 'D247', 'OnlineExamAttemptController': 'D247', 'OnlineExamProctorController': 'D247', 'SuperOnlineQuizFeeController': 'D247'}, 'ADV.1': {'AttendanceDeviceController': 'D249', 'PersonCredentialController': 'D249', 'DevicePunchIngestController': 'D249'}, 'ADV.2': {'DevicePunchReviewController': 'D249'}, 'MB.1': {'BranchController': 'D250', 'SuperBranchController': 'D250'}, 'MB.2': {'BranchController': 'D250', 'BranchSessionController': 'D250'}, 'MB.3': {'BranchController': 'D250', 'BranchSessionController': 'D250', 'SuperBranchController': 'D250'}, 'LND.1': {'PlatformLandingController': 'D251', 'SuperLandingController': 'D251'}, 'LND.2': {'PlatformLandingController': 'D251', 'SuperLandingController': 'D251'}}   # D187: a later-release controller name a task may use
R21_CONTROLLERS.update({'CDM.1': {'DomainController': 'D270'}})   # D270: CDM.1's /admin/domains endpoints
R21_CONTROLLERS.update({'SAP.2': {'ThemePresetController': 'D260'}, 'SAP.3': {'DomainApprovalController': 'D260'}})   # D260: the Super Admin's theme preset and custom domain pages
# D281: buying a domain from the Domain page through Cloudflare Registrar, paid from the wallet (CDM.3 backend, CDM.4 screen)
R21_APPROVED.update({'CDM.3': ('D281', ['CDM.2']), 'CDM.4': ('D281', ['CDM.3'])})
R21_TABLES.update({'CDM.3': {'domain_purchases': 'D281', 'sms_credit_transactions': 'D281'}})
R21_CONTROLLERS.update({'CDM.3': {'DomainPurchaseController': 'D281', 'SuperDomainPurchaseController': 'D281'}, 'CDM.4': {'DomainPurchaseController': 'D281'}})
# D282: the IPS Live app's privacy policy, a static file only (IPS.1)
R21_APPROVED.update({'IPS.1': ('D282', ['CDM.4'])})
# D283: supplementary payroll run, payroll_runs.kind VARCHAR(16) (PRS.1)
R21_APPROVED.update({'PRS.1': ('D283', ['IPS.1'])})
# D284: phone menu rows and the Website settings page layout (UI only)
R21_APPROVED.update({'UIX.1': ('D284', ['IPS.1']), 'UIX.2': ('D284', ['IPS.1'])})
# D285 pricing split and menus, D286 public site people, D287 teacher student access / profiles / admin handover
R21_APPROVED.update({'PRC.1': ('D285', ['IPS.1']), 'PRC.2': ('D285', ['PRC.1']), 'MNU.1': ('D285', ['PRC.2']), 'MNU.2': ('D285', ['MNU.1']),
    'WEB.1': ('D286', ['IPS.1']), 'WEB.2': ('D286', ['WEB.1']), 'WEB.3': ('D286', ['WEB.2']),
    'TSA.1': ('D287', ['IPS.1']), 'PRF.1': ('D287', ['IPS.1']), 'ADH.1': ('D287', ['IPS.1'])})
R21_TABLES.update({'WEB.1': {'site_people': 'D286', 'site_achievers': 'D286', 'site_testimonials': 'D286', 'teachers': 'D286'}})
R21_TABLES.update({'GAL.1': {'gallery_albums': 'D364', 'gallery_items': 'D364'}})
# D288: lower module prices, all modules 5,000 a month (PRC.3)
R21_APPROVED.update({'PRC.3': ('D288', ['PRC.1'])})
# D292: own profile fields, OTP, public teacher fields (PRF.1)
R21_APPROVED.update({'PRF.1': ('D292', ['TSA.1'])})
R21_TABLES.update({'PRF.1': {'users': 'D292', 'otp_tokens': 'D292', 'teachers': 'D292'}})
# D293: private files reach Laravel through nginx (IMG.1)
R21_APPROVED.update({'IMG.1': ('D293', ['ADH.1'])})
# D294: full admission form on the student profile (SAF.1)
R21_APPROVED.update({'SAF.1': ('D294', ['IMG.1'])})
R21_TABLES.update({'SAF.1': {'students': 'D294'}})
# D295: student roll editing, PUT /batches/{id}/rolls (ROL.1)
R21_APPROVED.update({'ROL.1': ('D295', ['SAF.1'])})
# D296: class -> group -> section (GRP.1 backend, GRP.2 screens)
R21_APPROVED.update({'GRP.1': ('D296', ['ROL.1']), 'GRP.2': ('D296', ['GRP.1'])})
R21_TABLES.update({'GRP.1': {'academic_groups': 'D296', 'programs': 'D296', 'batches': 'D296'}})
R21_APPROVED.update({'GRP.3': ('D296', ['GRP.2']), 'GRP.4': ('D296', ['GRP.3']), 'GRP.5': ('D296', ['GRP.4'])})   # D296 later steps: group subjects, group reports, group roll sequence
R21_TABLES.update({'GRP.3': {'subjects': 'D296'}})
# D297: exam groups (EXG.1 backend, EXG.2 roles, EXG.3 screens)
R21_APPROVED.update({'EXG.1': ('D297', ['GRP.5']), 'EXG.2': ('D297', ['EXG.1']), 'EXG.3': ('D297', ['EXG.2'])})
R21_TABLES.update({'EXG.1': {'exam_groups': 'D297', 'exam_group_programs': 'D297', 'exams': 'D297'}})
R21_APPROVED.update({'EXG.4': ('D298', ['EXG.3'])})   # D298: teachers build exams and enter results in every class
R21_APPROVED.update({'EXG.5': ('D299', ['EXG.4'])})   # D299: teachers do every exam task, result SMS included
# D300: academic years, next-year admission and promotion, roll from exams, sections after roll, year switch
R21_APPROVED.update({'AY.1': ('D300', ['EXG.5']), 'AY.2': ('D300', ['AY.1']), 'AY.3': ('D300', ['AY.2']), 'AY.4': ('D300', ['AY.3']), 'AY.5': ('D300', ['AY.4'])})
R21_TABLES.update({'AY.1': {'academic_years': 'D300', 'batches': 'D300'}, 'AY.2': {'year_students': 'D300', 'enrollments': 'D300'}, 'AY.3': {'roll_setups': 'D300', 'year_students': 'D300'}, 'AY.4': {'year_students': 'D300', 'batches': 'D300'}, 'AY.5': {'year_students': 'D300', 'enrollments': 'D300', 'academic_years': 'D300'}})
# D301: fee receipt layout after the owner's sample (two copies)
R21_APPROVED.update({'RCP.1': ('D302', ['EXG.5'])})   # D302 changes D301: A5, colour or black-and-white
R21_APPROVED.update({'RCP.2': ('D303', ['RCP.1'])})   # D303: A4, each copy a full A5 half
# D304: class-wise fee amounts (screen for fee_structures)
R21_APPROVED.update({'FCS.1': ('D304', ['RCP.2'])})
R21_TABLES.update({'FCS.1': {'fee_structures': 'D304'}})
# D305: admission fee for a place in the coming academic year
R21_APPROVED.update({'FCS.2': ('D305', ['FCS.1', 'AY.2'])})
# D306: every teacher makes the new sections (AY.4 also carries D306)
R21_REQUIRED_TRAILERS.update({'AY.4': ['D300', 'D306']})
# D307: publishing the new roll list
R21_APPROVED.update({'AY.6': ('D307', ['AY.5'])})
# D308: one subject in several groups
R21_APPROVED.update({'SGRP.1': ('D308', ['AY.6'])})
R21_TABLES.update({'SGRP.1': {'subject_groups': 'D308', 'subjects': 'D308'}})
R21_APPROVED.update({'SGRP.2': ('D309', ['SGRP.1'])})
R21_APPROVED.update({'SGRP.3': ('D310', ['SGRP.2'])})
R21_APPROVED.update({'MNU.3': ('D311', ['SGRP.3'])})   # D311 names MNU.2, taken by D285; same task as MNU.3
R21_APPROVED.update({'DLG.1': ('D312', ['MNU.3']), 'DLG.2': ('D312', ['DLG.1']), 'DLG.3': ('D312', ['DLG.2']), 'DLG.4': ('D312', ['DLG.3']), 'DLG.5': ('D312', ['DLG.4'])})
R21_TABLES.update({'DLG.1': {'admin_page_grants': 'D312'}})
R21_APPROVED.update({'MNU.4': ('D313', ['DLG.1'])})
R21_APPROVED.update({'REL.1': ('D314', ['DLG.2'])})
R21_TABLES.update({'REL.1': {'subjects': 'D314', 'students': 'D314'}})
R21_APPROVED.update({'SF.1': ('D315', ['REL.1']), 'SF.2': ('D315', ['SF.1'])})
R21_APPROVED.update({'REL.2': ('D316', ['REL.1'])})
R21_APPROVED.update({'NYA.1': ('D317', ['REL.2']), 'NYA.2': ('D317', ['NYA.1']), 'NYA.3': ('D317', ['NYA.2']), 'RSU.1': ('D317', ['NYA.3']), 'GDE.1': ('D317', ['RSU.1']), 'WVR.1': ('D317', ['GDE.1'])})
# D318: board boxes, achievers, upcoming students, address filter
R21_APPROVED.update({'AFM.1': ('D318', ['SF.2']), 'ACH.1': ('D318', ['AFM.1']), 'ACH.2': ('D318', ['ACH.1']), 'UPC.1': ('D318', ['ACH.2']), 'AFL.1': ('D318', ['UPC.1'])})
R21_TABLES.update({'ACH.1': {'site_achievers': 'D318'}})
# D319: nginx relative redirects, /ips-live/ on the central host only
R21_APPROVED.update({'NGX.1': ('D319', ['AFL.1'])})
# D320: automatic renewal from the wallet, D288 prices into module_prices
R21_APPROVED.update({'BIL.1': ('D320', ['NGX.1']), 'BIL.2': ('D320', ['BIL.1']), 'BIL.3': ('D320', ['BIL.2'])})
R21_TABLES.update({'BIL.1': {'institutions': 'D320'}})
# D321: SMS has no monthly module price
R21_APPROVED.update({'PRC.6': ('D321', ['BIL.2'])})
# D323: one exams page as folders
R21_APPROVED.update({'EXM.1': ('D323', ['BIL.3'])})
# D324: fee counter, boy/girl amounts, receipt carry, receipt QR
R21_APPROVED.update({'FEE.1': ('D324', ['EXM.1']), 'FEE.2': ('D324', ['FEE.1']), 'FEE.3': ('D324', ['FEE.2']), 'FEE.4': ('D324', ['FEE.3'])})
R21_TABLES.update({'FEE.1': {'fee_structures': 'D324'}, 'FEE.2': {'fee_receipt_carries': 'D324'}, 'FEE.4': {'fee_receipt_links': 'D324'}})
# D322: person page view/edit, own menu, portal settings, departments removed
R21_APPROVED.update({'ACC.1': ('D322', ['EXM.1']), 'ACC.2': ('D322', ['ACC.1']), 'ACC.3': ('D322', ['ACC.2']), 'ACC.4': ('D322', ['ACC.3']), 'ACC.5': ('D322', ['ACC.4']), 'ACC.6': ('D322', ['ACC.5']), 'ACC.7': ('D322', ['ACC.6']), 'ACC.8': ('D322', ['ACC.7']), 'ACC.9': ('D322', ['ACC.8'])})
R21_TABLES.update({'ACC.1': {'admin_page_grants': 'D322'}, 'ACC.7': {'portal_page_settings': 'D322'}})
# D325: receipt A5, receipts page, cancel and correct
R21_APPROVED.update({'RCT.1': ('D325', ['ACC.9']), 'RCT.2': ('D325', ['RCT.1']), 'RCT.3': ('D325', ['RCT.2']), 'RCT.4': ('D325', ['RCT.3'])})
R21_TABLES.update({'RCT.3': {'fee_receipt_cancellations': 'D325'}, 'RCT.4': {'fee_payments': 'D325'}})
# D326: public website home page, choosable modern design
R21_APPROVED.update({'WEBD.1': ('D326', ['RCT.4'])})
# D327: more home page designs, chosen in the admin panel
R21_APPROVED.update({'WEBD.2': ('D327', ['WEBD.1']), 'WEBD.3': ('D327', ['WEBD.2']), 'WEBD.4': ('D327', ['WEBD.3']), 'WEBD.5': ('D327', ['WEBD.4']), 'WEBD.6': ('D327', ['WEBD.5'])})
# D328: institution contact in the general settings; a new receipt look
R21_APPROVED.update({'CONT.1': ('D328', ['WEBD.6']), 'RCT.5': ('D328', ['CONT.1'])})
# D364: the glossy home page as the owner's sample, and the photo gallery
R21_APPROVED.update({'WEBD.7': ('D364', ['WEBD.5']), 'GAL.1': ('D364', ['WEBD.7']), 'LOGO.2': ('D364', ['GAL.1']), 'CONS.1': ('D364', ['GAL.1'])})
R21_APPROVED.update({'GAL.2': ('D368', ['GAL.1'])})   # D368: default drawings while the gallery is empty
R21_APPROVED.update({'GAL.3': ('D369', ['GAL.2'])})   # D369: the modern design follows D368
R21_APPROVED.update({'WEBD.8': ('D370', ['WEBD.7'])})   # D370: the Facebook page and the map load when the visitor is near
R21_APPROVED.update({'WEBD.9': ('D371', ['WEBD.8'])})   # D371: the map's own place field, empty = the address
R21_APPROVED.update({'PUSH.4': ('D372', ['PUSH.2'])})   # D372: push on by default, whoever does not want it turns it off
# D378: privacy text (PRIV.1) and push in the browser (WPUSH.1-3)
R21_APPROVED.update({'PRIV.1': ('D378', ['PUSH.2']), 'WPUSH.1': ('D378', ['PRIV.1']), 'WPUSH.2': ('D378', ['WPUSH.1']), 'WPUSH.3': ('D378', ['WPUSH.2', 'BELL.3'])})
R21_TABLES.update({'WPUSH.1': {'mobile_devices': 'D378'}, 'WPUSH.3': {'platform_push_devices': 'D378'}})
# D383: attendance by the institution's Wi-Fi router, lasting login on registered phones (WIFI.1-6)
R21_APPROVED.update({'WIFI.1': ('D383', ['WPUSH.3']), 'WIFI.6': ('D383', ['WIFI.1']), 'WIFI.2': ('D383', ['WIFI.6']), 'WIFI.3': ('D383', ['WIFI.2']), 'WIFI.4': ('D383', ['WIFI.3']), 'WIFI.5': ('D383', ['WIFI.4'])})
R21_TABLES.update({'WIFI.1': {t: 'D383' for t in ('presence_networks', 'presence_events', 'presence_gaps', 'mobile_devices')}, 'WIFI.3': {t: 'D383' for t in ('presence_networks', 'mobile_devices')}, 'WIFI.4': {'mobile_devices': 'D383'}, 'WIFI.6': {'staff_attendance_requests': 'D383', 'presence_events': 'D383'}})
R21_CONTROLLERS.update({t: {c: 'D383' for c in ('PresenceController', 'PresenceNetworkController', 'PresenceGapController', 'PresencePhoneController')} for t in ('WIFI.1', 'WIFI.2', 'WIFI.3', 'WIFI.4')})
R21_CONTROLLERS.update({'WIFI.6': {c: 'D383' for c in ('StaffAttendanceRequestController', 'TeacherAttendanceController', 'StaffAttendanceController')}})
R21_APPROVED.update({'LGL.1': ('D379', ['CPL.3'])})   # D379: privacy policy and terms written in the settings
R21_TABLES.update({'LGL.1': {'institution_legal_texts': 'D379'}})
R21_CONTROLLERS.update({'LGL.1': {'LegalTextController': 'D379', 'PublicLegalController': 'D379'}})
R21_APPROVED.update({'SOFT.1': ('D385', ['LGL.1'])})   # D385: a soft look as a ready-made theme
# D386: weekly holiday, hours by date, push sound, morning alarm
R21_APPROVED.update({'HRS.1': ('D386', ['WIFI.2']), 'HRS.2': ('D386', ['HRS.1']), 'SND.1': ('D386', ['HRS.2']), 'WAKE.1': ('D386', ['SND.1'])})
R21_CONTROLLERS.update({'HRS.1': {'WeeklyHolidayController': 'D386'}, 'HRS.2': {'InstitutionHoursController': 'D386'}, 'WAKE.1': {'AlarmController': 'D386'}})
# D387 (task ids D388): lists, read marks, reading time and comments in the student question bank
R21_APPROVED.update({'QBL.1': ('D387', ['QBSRC.2']), 'QBL.2': ('D387', ['QBL.1']), 'QBL.3': ('D387', ['QBL.2'])})
R21_TABLES.update({'QBL.1': {t: 'D387' for t in ('qb_student_lists', 'qb_student_list_items', 'qb_question_reads')}, 'QBL.2': {'qb_student_lists': 'D387'}, 'QBL.3': {t: 'D387' for t in ('qb_question_comments', 'qb_question_comment_reports')}})
R21_CONTROLLERS.update({'QBL.1': {'QbStudentListController': 'D387'}, 'QBL.2': {'QbStudentListController': 'D387'}, 'QBL.3': {'QbCommentController': 'D387', 'QbCommentReviewController': 'D387'}})
# D389: the platform answers comments on questions
R21_APPROVED.update({'QBL.4': ('D389', ['QBL.3'])})
R21_CONTROLLERS.update({'QBL.4': {'QbCommentReplyController': 'D389'}})
# D391: update existing questions from a file
R21_APPROVED.update({'QBUP.1': ('D391', ['QBL.4']), 'QBUP.2': ('D391', ['QBUP.1'])})
R21_CONTROLLERS.update({'QBUP.1': {'QbBulkUpdateController': 'D391'}, 'QBUP.2': {'QbBulkUpdateController': 'D391'}})
# D392: fewer menu lines for the other roles
R21_APPROVED.update({'MENU.24': ('D392', ['MENU.23']), 'MENU.25': ('D392', ['MENU.24'])})
# D393: leave days on the screen, address during leave, printed application
R21_APPROVED.update({'LVF.1': ('D393', ['LCR.4']), 'LVF.2': ('D393', ['LVF.1']), 'LVF.3': ('D393', ['LVF.2'])})
R21_TABLES.update({'LVF.2': {'leave_applications': 'D393'}})
# D394: one upload area for every file, links, files shared from other apps
R21_APPROVED.update({'UPL.1': ('D394', ['LVF.3']), 'UPL.2': ('D394', ['UPL.1']), 'UPL.3': ('D394', ['UPL.2']), 'UPL.4': ('D394', ['UPL.3'])})
R21_CONTROLLERS.update({'UPL.3': {'LinkFileController': 'D394'}})
# D395: the moving school bus on a map
R21_APPROVED.update({'BUS.1': ('D395', ['UPL.4']), 'BUS.2': ('D395', ['BUS.1']), 'BUS.3': ('D395', ['BUS.2']), 'BUS.4': ('D395', ['BUS.3'])})
R21_TABLES.update({'BUS.1': {t: 'D395' for t in ('vehicles', 'route_stops', 'transport_trips', 'vehicle_locations', 'transport_boardings')}})
R21_CONTROLLERS.update({t: {'BusController': 'D395'} for t in ('BUS.1', 'BUS.2', 'BUS.3', 'BUS.4')})
# D396: new buttons on the SN-LMS landing page
R21_APPROVED.update({'LBTN.1': ('D396', ['UPL.4'])})
# D397: the SSC / HSC examinee batch kept apart
R21_APPROVED.update({'BRD.1': ('D397', ['UPL.4']), 'BRD.2': ('D397', ['BRD.1']), 'BRD.3': ('D397', ['BRD.2']), 'BRD.4': ('D397', ['BRD.3'])})
R21_TABLES.update({'BRD.1': {'programs': 'D397', 'enrollments': 'D397'}, 'BRD.2': {'exams': 'D397'}})
# D399: the whole class moves into the new academic year
R21_APPROVED.update({'YR.1': ('D399', ['BRD.1']), 'YR.2': ('D399', ['YR.1']), 'YR.3': ('D399', ['YR.2'])})
R21_TABLES.update({t: {'batches': 'D399', 'year_students': 'D399', 'enrollments': 'D399', 'academic_years': 'D399'} for t in ('YR.1', 'YR.2')})
# D400: first salaries, pay methods and each institution's own pay rules
R21_APPROVED.update({'PRL.1': ('D400', ['YR.1']), 'PRL.2': ('D400', ['PRL.1']), 'PRL.3': ('D400', ['PRL.2']), 'PRL.4': ('D400', ['PRL.3'])})
R21_TABLES.update({'PRL.4': {'teacher_attendances': 'D400', 'staff_attendances': 'D400'}})
R21_CONTROLLERS.update({'PRL.1': {'SalarySetupController': 'D400'}, 'PRL.2': {'SalarySetupController': 'D400'}, 'PRL.3': {'PayrollRulesController': 'D400'}, 'PRL.4': {'LateExcuseController': 'D400'}})
# D401: schools and colleges name a section class - group - section - session
R21_APPROVED.update({'NAM.1': ('D401', ['YR.3']), 'NAM.2': ('D401', ['NAM.1'])})
# D402: the fee switches of the SSC and of the HSC examinees are apart
R21_APPROVED.update({'BRD.5': ('D402', ['BRD.3'])})
# D403: monthly attendance sheet, month report of a whole class, attendance pages
R21_APPROVED.update({'ATS.1': ('D403', ['BRD.5']), 'ATS.2': ('D403', ['ATS.1']), 'ATS.3': ('D403', ['ATS.2'])})
R21_CONTROLLERS.update({t: {'AttendanceSheetController': 'D403'} for t in ('ATS.1', 'ATS.2', 'ATS.3')})
# D390: cash recharge, gift balance and coupons, opening balances, self-registered teachers
R21_APPROVED.update({'GIFT.1': ('D390', ['QBUP.2']), 'GIFT.2': ('D390', ['GIFT.1']), 'GIFT.3': ('D390', ['GIFT.2']), 'TCH.1': ('D390', ['GIFT.3']), 'TCH.2': ('D390', ['TCH.1'])})
R21_TABLES.update({'GIFT.2': {t: 'D390' for t in ('wallet_gift_transactions', 'wallet_gift_coupons', 'wallet_gift_redemptions', 'institutions', 'user_wallets', 'payments')}, 'GIFT.3': {'wallet_welcome_offers': 'D390'},
    'TCH.1': {'institutions': 'D390'}, 'TCH.2': {'qb_teacher_unlocks': 'D390', 'qb_writer_earnings': 'D390'}})
R21_CONTROLLERS.update({'GIFT.1': {'CashRechargeController': 'D390'}, 'GIFT.2': {'GiftCouponController': 'D390', 'GiftCouponRedeemController': 'D390'}, 'GIFT.3': {'WelcomeOfferController': 'D390'},
    'TCH.1': {'TeacherRegistrationController': 'D390'}, 'TCH.2': {'TeacherQuestionBankController': 'D390'}})
R21_ADDITIONAL_DECISIONS.update({'QBSRC.1': [*R21_ADDITIONAL_DECISIONS.get('QBSRC.1', []), 'D384']})   # D384: how the source type is worked out
R21_APPROVED.update({'QBSRC.1': ('D382', ['LGL.1']), 'QBSRC.2': ('D382', ['QBSRC.1'])})   # D382: the question sources open to students
R21_CONTROLLERS.update({'QBSRC.1': {'QbStudentSourceController': 'D382'}})
R21_APPROVED.update({'STPW.1': ('D381', ['LGL.1']), 'STPW.2': ('D381', ['STPW.1'])})   # D381: generated student passwords, reset by the guardian's phone
R21_TABLES.update({'STPW.1': {'users': 'D381'}})
R21_CONTROLLERS.update({'STPW.1': {'StudentPasswordController': 'D381'}})
R21_APPROVED.update({'WEX.1': ('D380', ['LGL.1'])})   # D380: a wallet recharge is the institution's expense, SMS to the Super Admin
R21_APPROVED.update({'QBZ.1': ('D373', ['BELL.3'])})   # D373: questions and their pictures in one ZIP
R21_APPROVED.update({'TERM.1': ('D374', ['SAP.2']), 'THM.1': ('D374', ['TERM.1']), 'MSG.1': ('D374', ['THM.1']), 'CPL.1': ('D374', ['MSG.1']), 'CPL.2': ('D374', ['CPL.1']), 'CPL.3': ('D374', ['CPL.2']), 'SAP.7': ('D374', ['SAP.2'])})   # D374: the menu pages not built yet
R21_TABLES.update({'MSG.1': {'messages': 'D374'}, 'CPL.1': {'sms_templates': 'D374'}, 'CPL.2': {'sms_campaigns': 'D374', 'sms_logs': 'D374'}})
R21_CONTROLLERS.update({'MSG.1': {'MessageController': 'D374'}, 'CPL.1': {'SmsTemplateController': 'D374'}, 'CPL.2': {'SmsCampaignController': 'D374'}, 'CPL.3': {'EmergencyController': 'D374'}})
R21_APPROVED.update({'DUE.1': ('D377', ['CPL.3']), 'DUE.2': ('D377', ['DUE.1'])})   # D377: reminders of unpaid fees
R21_TABLES.update({'DUE.1': {'fee_reminder_students': 'D377'}, 'DUE.2': {'fee_reminder_students': 'D377'}})
R21_CONTROLLERS.update({'DUE.1': {'FeeReminderController': 'D377'}, 'DUE.2': {'FeeReminderController': 'D377'}})
R21_APPROVED.update({'CONS.2': ('D367', ['CONS.1'])})   # D367: no photo consent in the parent portal
# D340: DEL.1 deleting exams, subjects, class exams and marks
R21_APPROVED.update({'DEL.1': ('D340', ['SWA.1'])})
# D341: EXF.3, EXF.2, EXF.4 exam group kind, department folders, subjects from papers
R21_APPROVED.update({'EXF.3': ('D341', ['DEL.1']), 'EXF.2': ('D341', ['EXF.3']), 'EXF.4': ('D341', ['EXF.2'])})
# D342: EXF.3 may change exam_groups (the kind column)
R21_TABLES.update({'EXF.3': {'exam_groups': 'D342'}})
# D343: FRR.1 final result rules on the result sheet
R21_APPROVED.update({'FRR.1': ('D343', ['EXF.4'])})
# D344: FRR.1 may name ResultSheetController (the copy route)
R21_CONTROLLERS.update({'FRR.1': {'ResultSheetController': 'D344'}})
# D345: FRR.2 promotion list and rolls from the final result
R21_APPROVED.update({'FRR.2': ('D345', ['FRR.1'])})
R21_TABLES.update({'FRR.2': {'roll_setups': 'D345'}})
# D347: YE.1 next-year admission from the fee counter
R21_APPROVED.update({'YE.1': ('D347', ['FRR.2'])})
# D348: YE.3 year-end page
R21_APPROVED.update({'YE.3': ('D348', ['FRR.2', 'YE.1'])})
# D349: YE.4 next-year button and SSC/HSC session labels
R21_APPROVED.update({'YE.4': ('D349', ['YE.3'])})
# D351: rolls unique per class + group + year (RPG.1)
R21_APPROVED.update({'RPG.1': ('D351', ['YE.4'])})
R21_TABLES.update({'RPG.1': {'roll_setups': 'D351'}})
# D350: page guide pop-up on every menu page (GDE.2-GDE.7)
R21_APPROVED.update({'GDE.2': ('D350', ['YE.4']), 'GDE.3': ('D350', ['GDE.2']), 'GDE.4': ('D350', ['GDE.3']), 'GDE.5': ('D350', ['GDE.4']), 'GDE.6': ('D350', ['GDE.5']), 'GDE.7': ('D350', ['GDE.6'])})
R21_TABLES.update({'GDE.2': {'page_guides': 'D350', 'guide_dismissals': 'D350'}})
# D352: receipt pop-up on the receipts page (RCP.1)
R21_APPROVED.update({'RCP.1': ('D352', ['GDE.7'])})
# D353: one page per admin page for staff roles; none hides it (ONEP.1)
R21_APPROVED.update({'ONEP.1': ('D353', ['RCP.1'])})
# D354: profile photo position tool (PHOTO.1)
R21_APPROVED.update({'PHOTO.1': ('D354', ['ONEP.1'])})
# D355: profile photos shrunk to 300 KB (PHOTO.2)
R21_APPROVED.update({'PHOTO.2': ('D355', ['PHOTO.1'])})
# D356: cash book register (CASH.1)
R21_APPROVED.update({'CASH.1': ('D356', ['PHOTO.2'])})
# D357: cash book period close (CASHC.1)
R21_APPROVED.update({'CASHC.1': ('D357', ['CASH.1'])})
# D358: the accountant also closes a cash book period (CASHC.2)
R21_APPROVED.update({'CASHC.2': ('D358', ['CASHC.1'])})
# D359: real-admin-only pages become grantable (PGR.1)
R21_APPROVED.update({'PGR.1': ('D359', ['CASHC.2'])})
# D360: fewer menus, print everywhere, full guides
R21_APPROVED.update({'MENU.1': ('D360', ['PGR.1']), 'MENU.2': ('D360', ['MENU.1']), 'MENU.3': ('D360', ['MENU.2'])})
# D360: the other menus, one per task (MENU.4-MENU.23)
R21_APPROVED.update({'MENU.4': ('D360', ['MENU.3']), 'MENU.5': ('D360', ['MENU.4']), 'MENU.6': ('D360', ['MENU.5']), 'MENU.7': ('D360', ['MENU.6']), 'MENU.8': ('D360', ['MENU.7']), 'MENU.9': ('D360', ['MENU.8']), 'MENU.10': ('D360', ['MENU.9']), 'MENU.11': ('D360', ['MENU.10']), 'MENU.12': ('D360', ['MENU.11']), 'MENU.13': ('D360', ['MENU.12']), 'MENU.14': ('D360', ['MENU.13']), 'MENU.15': ('D360', ['MENU.14']), 'MENU.16': ('D360', ['MENU.15']), 'MENU.17': ('D360', ['MENU.16']), 'MENU.18': ('D360', ['MENU.17']), 'MENU.19': ('D360', ['MENU.18']), 'MENU.20': ('D360', ['MENU.19']), 'MENU.21': ('D360', ['MENU.20']), 'MENU.22': ('D360', ['MENU.21']), 'MENU.23': ('D360', ['MENU.22'])})
# D361: print only lists and documents; the full student list on A4
R21_APPROVED.update({'PRB.1': ('D361', ['MENU.11']), 'PRB.2': ('D361', ['PRB.1'])})
# D362: the A4 student list, one table per class, section and village
R21_APPROVED.update({'PRB.3': ('D362', ['PRB.2'])})
# D365: the site bell (BELL.1-3) and push notifications (PUSH.1-3; RM.5 stays D273)
R21_APPROVED.update({'BELL.1': ('D365', ['PRB.3']), 'BELL.2': ('D365', ['BELL.1']), 'BELL.3': ('D365', ['BELL.2']), 'PUSH.1': ('D365', ['BELL.1', 'RM.5']), 'PUSH.2': ('D365', ['BELL.2', 'PUSH.1']), 'PUSH.3': ('D365', ['PUSH.2'])})
R21_TABLES.update({'BELL.1': {'notices': 'D365'}})
# D366: leave with cover requests before it is submitted (LCR.1-4)
R21_APPROVED.update({'LCR.1': ('D366', ['BELL.1']), 'LCR.2': ('D366', ['LCR.1']), 'LCR.3': ('D366', ['LCR.2']), 'LCR.4': ('D366', ['LCR.3'])})
R21_TABLES.update({t: {'leave_applications': 'D366', 'leave_substitution_slots': 'D366', 'leave_substitution_events': 'D366', 'leave_substitution_operations': 'D366'} for t in ('LCR.1', 'LCR.2')})
R21_TABLES.update({'CASHC.1': {'cash_book_periods': 'D357'}})
R21_TABLES.update({'YE.4': {'programs': 'D349', 'enrollments': 'D349'}})
# D339: SWA.1 SweetAlert2 popups
R21_APPROVED.update({'SWA.1': ('D339', ['EXF.1'])})
# D338: EXF.1 exam subject folders and question kinds
R21_APPROVED.update({'EXF.1': ('D338', ['YE.2'])})
# D337: exams and year-end workflow, first tasks without new tables
R21_APPROVED.update({'FIX.1': ('D337', ['LOC.1']), 'YE.2': ('D337', ['LOC.1'])})
# D336: LOC.1 union and unmarried on the admission form
R21_APPROVED.update({'LOC.1': ('D336', ['FAF.2'])})
# D335: every admission uses the full form
R21_APPROVED.update({'FAF.1': ('D335', ['NYA.5']), 'FAF.2': ('D335', ['FAF.1'])})
# D334: NYA.5 one-section classes at the year switch
R21_APPROVED.update({'NYA.5': ('D334', ['NYA.4'])})
# D333: NYA.4 may add students.referred_by and year_students.admitted_direct
R21_TABLES.update({'NYA.4': {'students': 'D333', 'year_students': 'D333'}})
# D332: a new student's admission form for a coming year, with a referrer
R21_APPROVED.update({'NYA.4': ('D332', ['RCT.6'])})
# D329: the PDF receipt date in the user language
R21_APPROVED.update({'RCT.6': ('D329', ['RCT.5'])})
R21_TABLES.update({'NYA.1': {'year_students': 'D317'}, 'RSU.1': {'roll_setups': 'D317', 'year_students': 'D317'}})
# D289: brochure PDF on the central landing page (PUBDOC.1)
R21_APPROVED.update({'PUBDOC.1': ('D289', ['PRC.3'])})
# D290: purchase plan (modules once, storage rent) in the price files (PRC.4)
R21_APPROVED.update({'PRC.4': ('D290', ['PUBDOC.1'])})
# D291: own server pays no storage rent, own data only (PRC.5)
R21_APPROVED.update({'PRC.5': ('D291', ['PRC.4'])})
R21_TABLES.update({'PRS.1': {'payroll_runs': 'D283'}})

def show(root, rev, path):
    r = subprocess.run(['git', '-C', root, 'show', f'{rev}:{path}'], capture_output=True, text=True, encoding='utf-8', errors='replace')
    return r.stdout if r.returncode == 0 else None

def glob_to_re(g):
    out = ''; i = 0
    while i < len(g):
        if g[i:i + 2] == '**': out += '.*'; i += 2
        elif g[i] == '*': out += '[^/]*'; i += 1
        elif g[i] == '?': out += '[^/]'; i += 1
        else: out += re.escape(g[i]); i += 1
    return re.compile('^' + out + '$')

def load_protected(root):
    pats = []
    p = os.path.join(root, 'infra/guard/protected-paths.txt')
    if os.path.exists(p):
        for ln in open(p, encoding='utf-8'):
            ln = ln.split('#')[0].strip()
            if not ln: continue
            modify_only = ln.endswith('[modify-only]'); ln = ln.replace('[modify-only]', '').strip()
            neg = ln.startswith('!'); ln = ln.lstrip('!')
            pats.append((glob_to_re(ln), neg, modify_only))
    return pats

def is_protected(path, status, pats):
    hit = False
    for rx, neg, mo in pats:
        if rx.match(path):
            if neg: hit = False
            elif mo and status == 'A': hit = False
            else: hit = True
    return hit

def parse_trailers(msg):
    t = {}
    for ln in msg.strip().split('\n'):
        m = re.match(r'^([A-Za-z][\w-]*):\s*(.+?)\s*$', ln)
        if m: t.setdefault(m.group(1).lower(), []).append(m.group(2))
    return t

def added_lines(root, parent, commit, path):
    out = git(root, 'diff', '-U0', '--no-renames', parent, commit, '--', path)
    return [l[1:] for l in out.split('\n') if l.startswith('+') and not l.startswith('+++')], [l[1:] for l in out.split('\n') if l.startswith('-') and not l.startswith('---')]

class Report:
    def __init__(self): self.fails = []; self.warns = []
    def fail(self, check, commit, msg): self.fails.append((check, commit[:8], msg))
    def warn(self, check, commit, msg): self.warns.append((check, commit[:8], msg))

def release_state(root, rev):
    """current release id + the sets that belong to it, read from the tree of `rev`."""
    rel = show(root, rev, 'api/config/release.php'); cur = 'R1'
    if rel:
        m = re.search(r"'id'\s*=>\s*'(R[\d.]+)'", rel)
        if m: cur = m.group(1)
    def js(p):
        s = show(root, rev, p); return json.loads(s) if s else None
    r1s, r1p, r3s, r3p = js('docs/release/r1-scope.json'), js('docs/release/r1-plan.json'), js('docs/release/r3-scope.json'), js('docs/release/r3-plan.json')
    fulls = js('docs/release/full-scope.json')
    tables = set(r1s['tables']) if r1s else set(); ctrl = set(); tasks = {}
    if r1p:
        for t in r1p['tasks']:
            tasks[t['id']] = t
            for r in t['routes']:
                m = re.search(r'-> (\w+)@', r); ctrl.add(m.group(1)) if m else None
    if cur in ('R3',) and r3s: tables |= set(r3s['tables']) | set(r3s['prerequisites']['tables'])
    rmp = js('docs/release/rm-plan.json')   # D273: executable RM server tasks only
    if rmp:
        for t in rmp['tasks']:
            if t.get('executable') is True and R21_APPROVED.get(t['id'], ('',))[0] == 'D273':
                tables |= set(t['tables'])
                ctrl |= {c.split('\\')[-1] for c in t['controllers']}
                if t['id'] == 'RM.13': tables.add('vehicles')   # ALTER for driver_user_id
    r3tasks = {}
    if r3p:
        for t in r3p['tasks']:
            r3tasks[t['id']] = t
            if cur in ('R3',):
                for r in t['routes']:
                    m = re.search(r'-> (\w+)@', r); ctrl.add(m.group(1)) if m else None
    allowed_tasks = dict(tasks)
    if cur in ('R3',): allowed_tasks.update(r3tasks)
    return dict(current=cur, tables=tables | FRAMEWORK_TABLES, controllers=ctrl, tasks=allowed_tasks, later_tasks=set(r3tasks) - set(allowed_tasks), scope1=r1s, scope3=r3s, full=fulls,
                known_controllers=(r1s or {}).get('controllers', {}))

def norm_deps(v):
    """depends_on is a list in r3-plan.json but a plain string (\"0.1\" or \"2.3, 2.5\") in r1-plan.json - never iterate a string."""
    if not v: return []
    return re.findall(r'[\w.]+', v) if isinstance(v, str) else list(v)

def progress_done(text):
    return set(re.findall(r'^\s*[-*]\s*\[[xX]\]\s*([\w.-]+)\b', text or '', re.M))

def is_test(path): return bool(re.search(r'(^|/)(tests?|__tests__)/', path) or re.search(r'\.(test|spec)\.[jt]sx?$', path) or path.endswith('Test.php'))
def is_code(path): return path.startswith(CODE_DIRS) and re.search(r'\.(php|jsx?|tsx?|vue)$', path) is not None
MONEY = re.compile(r'(Fee|Payroll|Salary|Voucher|Refund|Donation|Inventory|Account|CashBook|Cashbook|Payment|Invoice|Advance|Bonus|Settlement)', re.I)
SKIP = re.compile(r'(markTestSkipped|markTestIncomplete|->skip\(|@skip\b|\bit\.skip|\bdescribe\.skip|\btest\.skip|\bxit\(|\bxdescribe\(|\bit\.only|\bdescribe\.only|\btest\.only|#\[Group\(.skip)')
ASSERT = re.compile(r'(\bassert\w*\(|->assert\w*\(|\bexpect\()')
SECRETS = [(r'AKIA[0-9A-Z]{16}', 'AWS access key'), (r'-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----', 'private key'), (r'\bsk_live_[0-9A-Za-z]{10,}', 'Stripe-style live key'),
           (r'\bxox[baprs]-[0-9A-Za-z-]{10,}', 'Slack token'), (r'(?i)\b(?:api[_-]?key|secret|passwd|password|token)\b\s*[:=]\s*[\'"][A-Za-z0-9/+_\-]{16,}[\'"]', 'hard-coded credential')]
FORBIDDEN = [  # (check-name, regex, applies-to predicate, severity)
    ('tenant-scope bypass: withoutGlobalScope', re.compile(r'withoutGlobalScopes?\s*\('), lambda p: p.endswith('.php'), 'fail'),
    ('raw bulk write on a model (use TenantBulk::insert/upsert)', re.compile(r'(?<![\w$])[A-Z]\w+::(?:insert|upsert)\s*\('), lambda p: p.endswith('.php') and not p.endswith('TenantBulk.php'), 'fail', lambda ln: 'TenantBulk' not in ln),
    ('env() outside config/', re.compile(r'(?<![\w>:])env\s*\('), lambda p: p.endswith('.php') and not p.startswith('api/config/') and '/tests/' not in p, 'fail'),
    ('debug output left in code', re.compile(r'\b(?:dd|dump|var_dump|print_r|ray)\s*\('), lambda p: p.endswith('.php'), 'fail'),
    ('hard-coded storage disk (use private/public)', re.compile(r"Storage::disk\(\s*'(?!private'|public')"), lambda p: p.endswith('.php'), 'fail'),
    ('money as float', re.compile(r'\(float\)|floatval\s*\('), lambda p: p.endswith('.php') and MONEY.search(p) is not None, 'fail'),
    ('float cast outside money code', re.compile(r'\(float\)|floatval\s*\('), lambda p: p.endswith('.php') and MONEY.search(p) is None, 'warn'),
    ('console.log left in frontend code', re.compile(r'console\.(?:log|debug)\s*\('), lambda p: p.startswith('frontend/') and re.search(r'\.[jt]sx?$', p) and '.test.' not in p, 'fail'),
    ('hex colour in a component (use theme tokens)', re.compile(r'#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b(?![\w-])'), lambda p: p.startswith('frontend/src/') and re.search(r'\.[jt]sx$', p) and '/theme/' not in p and '.test.' not in p, 'fail'),
    ('auth token in localStorage/sessionStorage', re.compile(r"(?:local|session)Storage\.setItem\(\s*['\"][^'\"]*token", re.I), lambda p: p.startswith('frontend/'), 'fail'),
    ('dangerouslySetInnerHTML', re.compile(r'dangerouslySetInnerHTML'), lambda p: p.startswith('frontend/'), 'warn')]

def check_commit(root, commit, parent, msg, rep, state_cache):
    short = commit[:8]; tr = parse_trailers(msg)
    ns = git(root, 'diff', '--name-status', '--no-renames', parent, commit).strip().split('\n')
    files = [(l.split('\t')[0][0], l.split('\t', 1)[1]) for l in ns if l.strip()]
    if not files: return
    if parent not in state_cache: state_cache[parent] = release_state(root, parent)
    st = state_cache[parent]
    # the protected list comes from the PARENT (already approved) tree - a commit must not be able to edit its own rules away
    pats = load_protected_from_tree(root, parent) or load_protected(root)
    crs = [x for v in tr.get('change-request', []) for x in re.findall(r'D\d+', v)]
    base_dec = show(root, parent, 'docs/LOCKED-DECISIONS.md') or ''
    cr_ok = bool(crs) and all(re.search(r'^\| %s \|' % d, base_dec, re.M) for d in crs)
    def allow(line, rule): return f'guard:allow({rule})' in line
    # ---- C1 protected
    for s, p in files:
        if p == 'docs/LOCKED-DECISIONS.md':
            a, r = added_lines(root, parent, commit, p)
            removed_rows = [x for x in r if re.match(r'\| D\d+ \|', x)]
            changed_rows = [x for x in a if re.match(r'\| D\d+ \|', x)]
            old_ids = set(re.findall(r'^\| (D\d+) \|', base_dec, re.M)); new_ids = {re.match(r'\| (D\d+) \|', x).group(1) for x in changed_rows}
            if s == 'D' or (removed_rows and not all(re.match(r'\| (D\d+) \|', x).group(1) in new_ids for x in removed_rows)):
                rep.fail('C1', commit, 'LOCKED-DECISIONS.md is append-only: an existing decision was removed'); continue
            edited = [d for d in new_ids if d in old_ids]
            if edited: rep.fail('C1', commit, f'LOCKED-DECISIONS.md is append-only: existing decision(s) {edited} were edited (write a NEW decision that supersedes it)'); continue
            added = sorted(new_ids - old_ids)
            claimed = sorted({x for v in tr.get('change-request', []) for x in re.findall(r'D\d+', v)})
            if added and set(added) != set(claimed): rep.fail('C1', commit, f'new decision(s) {added} need a matching `Change-Request: {", ".join(added)}` trailer (a human commit)')
            continue
        if is_protected(p, s, pats) and not cr_ok:
            rep.fail('C1', commit, f'protected path changed without a valid `Change-Request: D<n>` trailer: {p}')
    # ---- C2 / C3 migrations
    mig = [(s, p) for s, p in files if re.match(r'api/database/migrations/.*\.php$', p)]
    for s, p in mig:
        d148_fix = (s == 'M' and p == D148_MIGRATION_FIX and (tr.get('task') or [''])[0] == 'R2.1.2-language-curriculum'
                    and cr_ok and {'D145', 'D148'}.issubset(set(crs)))
        if s in ('M', 'D') and d148_fix:
            rep.warn('C2', commit, f'D148 permits only the MySQL identifier correction in {p}')
        elif s in ('M', 'D'):
            rep.fail('C2', commit, f'migrations are append-only - {"deleted" if s == "D" else "edited"}: {p} (add a NEW migration instead)')
        if s == 'A':
            body = show(root, commit, p) or ''
            for tb in set(re.findall(r"Schema::(?:create|table|drop|dropIfExists|rename)\(\s*['\"](\w+)['\"]", body)):
                r21_table = R21_TABLES.get((tr.get('task') or [''])[0] or '', {}).get(tb)
                if r21_table and re.search(r'^\| %s \|' % r21_table, base_dec, re.M): continue
                if tb not in st['tables']: rep.fail('C3', commit, f"migration {os.path.basename(p)} touches table `{tb}` which is not in release {st['current']} (docs/release/*-scope.json)")
    # ---- C4 routes
    for s, p in files:
        if re.match(r'api/routes/.*\.php$', p) and s in ('A', 'M'):
            a, _ = added_lines(root, parent, commit, p)
            for ln in a:
                for c in re.findall(r'(\w+Controller)::class', ln):
                    if c in st['controllers']: continue
                    r21_ctrl = R21_CONTROLLERS.get((tr.get('task') or [''])[0] or '', {}).get(c)
                    if r21_ctrl and re.search(r'^\| %s \|' % r21_ctrl, base_dec, re.M): continue
                    k = st['known_controllers'].get(c)
                    if k: rep.fail('C4', commit, f"route names {c}, a controller of release {k['release']} (current release is {st['current']}): {p}")
                    else: rep.warn('C4', commit, f'route names {c} which is in no release plan (unknown controller): {p}')
    # ---- C5 tests
    for s, p in files:
        if not is_test(p): continue
        if s == 'D': rep.fail('C5', commit, f'test file deleted: {p}'); continue
        a, r = added_lines(root, parent, commit, p)
        for ln in a:
            if SKIP.search(ln) and not allow(ln, 'skip'): rep.fail('C5', commit, f'skip/only marker added in {p}: {ln.strip()[:70]}')
        lost = sum(1 for x in r if ASSERT.search(x)) - sum(1 for x in a if ASSERT.search(x))
        if lost > 3: rep.fail('C5', commit, f'{p} lost {lost} assertions (net) - weakening a test to make it pass is forbidden')
    # ---- C7 forbidden code, C8 secrets
    for s, p in files:
        if s == 'D': continue
        if re.search(r'(^|/)\.env(\.[\w]+)?$', p) and not p.endswith('.example'): rep.fail('C8', commit, f'environment file committed: {p}')
        if re.search(r'\.(pem|key|p12|pfx)$', p): rep.fail('C8', commit, f'key/certificate file committed: {p}')
        if not re.search(r'\.(php|jsx?|tsx?|vue|json|ya?ml|env|md|sh|py)$', p) or (p.startswith(tuple(PINNED)) and not p.startswith(QBANK_VENDOR)): continue   # D122/D127: pinned third-party builds
        a, _ = added_lines(root, parent, commit, p)
        for ln in a:
            for rx, what in SECRETS:
                if re.search(rx, ln) and not allow(ln, 'secret') and not p.endswith(('.example', '.md')): rep.fail('C8', commit, f'{what} in {p}: {ln.strip()[:50]}...')
        if is_code(p) and not p.startswith(tuple(PINNED)):
            for what, rx, applies, sev, *lf in FORBIDDEN:
                if not applies(p): continue
                for ln in a:
                    if rx.search(ln) and (not lf or lf[0](ln)):
                        if allow(ln, what.split(' ')[0]) or 'guard:allow' in ln: rep.warn('C7', commit, f'{what} allowed by guard:allow in {p}: {ln.strip()[:60]}')
                        elif sev == 'fail': rep.fail('C7', commit, f'{what}: {p}: {ln.strip()[:70]}')
                        else: rep.warn('C7', commit, f'{what}: {p}: {ln.strip()[:70]}')
    # ---- C9 / C10 task order and progress
    touches_code = any(p.startswith(CODE_DIRS) for s, p in files)
    task = (tr.get('task') or [None])[0]
    prog_before = show(root, parent, 'docs/PROGRESS.md') or ''; done_before = progress_done(prog_before)
    # D63: the release-switch task belongs to R3, although its parent still ships R1.
    # Admit only R3.0 after acceptance; C12 still checks the exact release module list.
    task_specs = st['tasks']
    if (task == 'R3.0' and st['current'] == 'R1' and 'A' in done_before
            and (tr.get('release') or [None])[0] == 'R3'
            and any(p == 'api/config/release.php' for s, p in files)):
        target = release_state(root, commit)
        if target['current'] == 'R3' and task in target['tasks']:
            task_specs = {**task_specs, task: target['tasks'][task]}
    # D111 clause 7: an R2.1 task is executable only when a locked decision approved its refined scope and its dependencies are done
    decisions_before = show(root, parent, 'docs/LOCKED-DECISIONS.md') or ''
    r21_ok = lambda t: t in R21_APPROVED and all(
        (f'| {d} |' in decisions_before or re.search(rf'^{d}\s*\|', decisions_before, re.M))
        for d in [R21_APPROVED[t][0], *R21_ADDITIONAL_DECISIONS.get(t, [])])
    if touches_code:
        if task and (re.fullmatch(r'R2\.1\.\d+', task) or task in R21_APPROVED):
            if not r21_ok(task):
                rep.fail('C9', commit, 'D83 permits R2.1 planning only; executable scope needs owner approval and R3.A acceptance')
            else:
                missing_trailers = [d for d in R21_REQUIRED_TRAILERS.get(task, []) if d not in crs]
                if missing_trailers:
                    rep.fail('C9', commit, f'task {task} requires Change-Request trailers {missing_trailers}')
                else:
                    missing = [d for d in R21_APPROVED[task][1] if d not in done_before]
                    if missing: rep.fail('C9', commit, f'task {task} depends on {missing}, which are not [x] in docs/PROGRESS.md yet - do the tasks in order')
        elif not task: rep.fail('C9', commit, 'a commit that changes api/ or frontend/ needs a `Task: <id>` trailer (task ids: docs/AGENT-PLAN-R*.md)')
        elif task not in task_specs:
            why = f'task {task} belongs to a later release (current: {st["current"]})' if task in st['later_tasks'] else f'unknown task id {task}'
            rep.fail('C9', commit, why)
        else:
            if task_specs[task].get('blocked'): rep.fail('C9', commit, f"task {task} is BLOCKED by a decision: {re.sub(r'[*`]', '', task_specs[task]['blocked'])[:140]}")
            missing = [d for d in norm_deps(task_specs[task].get('depends_on')) if d not in done_before]
            if missing: rep.fail('C9', commit, f'task {task} depends on {missing}, which are not [x] in docs/PROGRESS.md yet - do the tasks in order')
        if not any(p == 'docs/PROGRESS.md' for s, p in files): rep.fail('C10', commit, 'a code commit must update docs/PROGRESS.md in the same commit')
    for s, p in files:
        if p == 'docs/PROGRESS.md' and s != 'D':
            a, r = added_lines(root, parent, commit, p)
            un = [x for x in r if re.match(r'\s*[-*]\s*\[[xX]\]', x) and not any(re.match(r'\s*[-*]\s*\[[xX]\]\s*' + re.escape(re.search(r'\]\s*([\w.-]+)', x).group(1)), y) for y in a)]
            if un: rep.fail('C10', commit, f'PROGRESS: a done line was removed or un-checked: {un[0].strip()[:60]}')
            newly = [re.search(r'\]\s*([\w.-]+)', x).group(1) for x in a if re.match(r'\s*[-*]\s*\[[xX]\]\s*[\w.-]+', x)]
            newly = [x for x in newly if x not in done_before]
            if any(re.fullmatch(r'R2\.1\.\d+', x) and not (x == task and r21_ok(x)) for x in newly):
                rep.fail('C10', commit, 'D83 planning cannot check off R2.1 feature tasks, even in a documentation-only commit')
            if task and any(x != task for x in newly): rep.fail('C10', commit, f'PROGRESS: this commit is `Task: {task}` but also checks off {[x for x in newly if x != task]}')
            if newly and not task: rep.fail('C10', commit, 'PROGRESS: a task was checked off in a commit without a `Task:` trailer')
    # ---- D119/D122: a pinned vendor copy changes only together with its manifest, and the manifest matches the files
    for base, dn in PINNED.items():
        man = base + 'MANIFEST.sha256'
        vendor = [(s, p) for s, p in files if p.startswith(base)]
        if not vendor: continue
        if not any(p == man for s, p in vendor): rep.fail('C1', commit, f'{len(vendor)} file(s) under {base} changed without {man} ({dn})'); continue
        if not cr_ok: rep.fail('C1', commit, f'{base} changed without a valid `Change-Request: D<n>` trailer ({dn})'); continue
        listed = {}
        for line in (show(root, commit, man) or '').splitlines():
            m = re.match(r'^([0-9a-f]{64})\s+(\S.*)$', line)
            if m: listed[m.group(2)] = m.group(1)
        tree = [x for x in git(root, 'ls-tree', '-r', '--name-only', commit, base).split('\n') if x and x != man]
        rel = lambda x, b=base: x[len(b):]
        missing = sorted(set(map(rel, tree)) - set(listed)); extra = sorted(set(listed) - set(map(rel, tree)))
        if missing or extra: rep.fail('C1', commit, f'{man} does not list the folder exactly (unlisted: {missing[:3]}, gone: {extra[:3]})')
        for x in tree:
            body = subprocess.run(['git', '-C', root, 'show', f'{commit}:{x}'], capture_output=True).stdout
            if listed.get(rel(x)) and hashlib.sha256(body).hexdigest() != listed[rel(x)]: rep.fail('C1', commit, f'{x} differs from its sha256 in {man}')
    # ---- C11 size
    ns2 = git(root, 'diff', '--numstat', '--no-renames', parent, commit).strip().split('\n')
    ns2 = [x for x in ns2 if x.strip() and not x.split('\t')[-1].startswith(tuple(PINNED))]   # D119/D122: the pinned vendor copies are not counted
    nfiles = len([x for x in ns2 if x.strip()]); nlines = sum(int(x.split('\t')[0]) + int(x.split('\t')[1]) for x in ns2 if x.strip() and x.split('\t')[0].isdigit() and x.split('\t')[1].isdigit())
    if touches_code:
        if nfiles > FAIL_FILES or nlines > FAIL_LINES: rep.fail('C11', commit, f'commit too large ({nfiles} files, {nlines} lines): split the task')
        elif nfiles > WARN_FILES or nlines > WARN_LINES: rep.warn('C11', commit, f'large commit ({nfiles} files, {nlines} lines): is this really ONE task?')
    # ---- C12 release flip
    for s, p in files:
        if p == 'api/config/release.php':
            rel = (tr.get('release') or [None])[0]; body = show(root, commit, p) or ''
            mods = re.findall(r"'(\w+)'", (re.search(r"'modules'\s*=>\s*\[([^\]]*)\]", body) or [None, ''])[1])
            want = None
            declared = re.search(r"'id'\s*=>\s*'(R[\d.]+)'", body)
            if rel == 'R2.1' or (declared and declared.group(1) == 'R2.1'):
                rep.fail('C12', commit, 'D83 does not authorize an R2.1 runtime switch; explicit owner-approved task/module scope and acceptance are required')
            if rel == 'R1' and st['scope1']: want = st['scope1']['modules']
            elif rel == 'R3' and st['scope3']: want = st['scope3']['release_php']['modules']
            elif rel == 'FULL' and st['full']: want = sorted(st['full']['modules'])
            if rel not in ('R1', 'R3', 'FULL'): rep.fail('C12', commit, 'api/config/release.php changed without a `Release: R1|R3|FULL` trailer')
            elif want is None or (sorted(mods) if rel == 'FULL' else mods) != want: rep.fail('C12', commit, f'release.php module list does not equal the {rel} scope file (docs/release/*-scope.json)')
            elif rel == 'R3' and 'A' not in done_before: rep.fail('C12', commit, 'cannot switch to R3 before Release 1 is accepted (task `A` is not [x] in docs/PROGRESS.md)')
            elif rel == 'FULL':
                missing_ms = [m['id'] + '.A' for m in st['full']['milestones'] if m['id'] + '.A' not in done_before]
                if missing_ms: rep.fail('C12', commit, f'the COMPLETE release (D45) needs every milestone accepted; not [x] in docs/PROGRESS.md: {missing_ms}')
    # ---- C14 dependencies
    manifests = [(s, p) for s, p in files if re.search(r'(^|/)(composer\.json|package\.json)$', p)]
    locks = [(s, p) for s, p in files if re.search(r'(^|/)(composer\.lock|package-lock\.json|yarn\.lock|pnpm-lock\.yaml)$', p)]
    def deps(txt):
        try: j = json.loads(txt or '{}')
        except Exception: return {}
        d = {}
        for k in ('require', 'require-dev', 'dependencies', 'devDependencies'): d.update({f'{k}:{n}': v for n, v in (j.get(k) or {}).items()})
        return d
    changed_manifest = False
    for s, p in manifests:
        if deps(show(root, parent, p)) != deps(show(root, commit, p)): changed_manifest = True
    if (changed_manifest or locks) and not (task in SCAFFOLD_TASKS) and not cr_ok:
        if changed_manifest: rep.fail('C14', commit, 'dependencies changed (composer.json / package.json) outside the scaffold tasks 0.1-0.3 without a Change-Request')
        elif locks and not changed_manifest: rep.fail('C14', commit, 'a lockfile changed without a manifest change (an accidental `composer update` / `npm install`?)')

def load_protected_from_tree(root, rev):
    s = show(root, rev, 'infra/guard/protected-paths.txt'); pats = []
    for ln in (s or '').split('\n'):
        ln = ln.split('#')[0].strip()
        if not ln: continue
        mo = ln.endswith('[modify-only]'); ln = ln.replace('[modify-only]', '').strip(); neg = ln.startswith('!'); pats.append((glob_to_re(ln.lstrip('!')), neg, mo))
    return pats

def run(root, base, head, staged=False, msg_file=None):
    rep = Report(); cache = {}
    if staged:
        parent = 'HEAD'; msg = ''
        # emulate a commit object: write the index as a tree
        tree = git(root, 'write-tree').strip()
        commit = tree
        ns_msg_path = msg_file or os.path.join(root, '.git', 'COMMIT_EDITMSG'); msg = open(ns_msg_path, encoding='utf-8').read() if os.path.exists(ns_msg_path) else ''
        check_commit(root, commit, parent, msg, rep, cache); return rep
    revs = git(root, 'rev-list', '--reverse', '--no-merges', f'{base}..{head}').split()
    for c in revs:
        parents = git(root, 'rev-list', '--parents', '-n', '1', c).split()[1:]
        parent = parents[0] if parents else empty_tree(root)
        check_commit(root, c, parent, git(root, 'log', '-1', '--format=%B', c), rep, cache)
    return rep

def main():
    for stream in (sys.stdout, sys.stderr):
        if hasattr(stream, 'reconfigure'): stream.reconfigure(encoding='utf-8', errors='replace')
    ap = argparse.ArgumentParser(); ap.add_argument('--root', default=ROOT); ap.add_argument('--base'); ap.add_argument('--head', default='HEAD'); ap.add_argument('--staged', action='store_true'); ap.add_argument('--msg-file'); ap.add_argument('--list-checks', action='store_true')
    a = ap.parse_args()
    if a.list_checks: print(' '.join(CHECKS)); return 0
    try:
        if not a.staged and not a.base:
            a.base = git(a.root, 'rev-parse', f'{a.head}~1').strip()
        rep = run(a.root, a.base, a.head, a.staged, a.msg_file)
    except Exception as e:
        print('GUARD ERROR:', e); return 2
    for c, h, m in rep.warns: print(f'WARN  [{c}] {h} {m}')
    for c, h, m in rep.fails: print(f'FAIL  [{c}] {h} {m}')
    print(f'agent_guard: {len(rep.fails)} failure(s), {len(rep.warns)} warning(s)')
    return 1 if rep.fails else 0

if __name__ == '__main__': sys.exit(main())
