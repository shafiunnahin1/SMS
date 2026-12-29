$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, re, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = """| D391 | Update existing question-bank questions from a file (QBUP.1, QBUP.2) (owner, 2026-12-29; extends D123) | Owner approved (owner/decision-D391.md; approved by running owner/decision-D391.ps1; asked for in chat, 2026-12-29). (1) QBUP.1, after QBL.4: the Super Admin downloads the questions of one import batch as JSON: id, file name, file_index, record_index, type, status, text and sources. (2) QBUP.2, after QBUP.1: the Super Admin uploads JSON, or a ZIP with images/ and [[image:name]]; questions are matched by id only, none is created, an unknown or repeated id is an error. (3) Only the stimulus, the answers of the creative parts, the correct option of an MCQ, the explanation and the source type can change; a field the file does not have is not touched. (4) A preview shows the old and the new value of each question; replacing a filled field is a separate warning and is not selected at the start; only selected questions are written, and one changed since its preview is refused. (5) Every change keeps a revision and an audit row; the status never changes; the same file a second time changes nothing. (6) Published questions are left out unless a separate tick is given. (7) Page /super-admin/qb/updates, Super Admin only. No new table, column or package; no permission to deploy or to change live data. |""" + '\n'
    def f(s):
        assert '| D391 |' not in s, 'D391 exists already'
        i = s.index('\n| D390 |' if '\n| D390 |' in s else '\n| D389 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        i = s.index("R21_CONTROLLERS.update({'QBL.4'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D391: update existing questions from a file\n"
            "R21_APPROVED.update({'QBUP.1': ('D391', ['QBL.4']), 'QBUP.2': ('D391', ['QBUP.1'])})\n"
            "R21_CONTROLLERS.update({'QBUP.1': {'QbBulkUpdateController': 'D391'}, 'QBUP.2': {'QbBulkUpdateController': 'D391'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d391.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D391 update questions from a file (QBUP.1, QBUP.2)" -m "Change-Request: D391"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D391 QBUP.1, QBUP.2" -m "Change-Request: D391"
git push origin claude/r216-omr-d127
git log --oneline -3
