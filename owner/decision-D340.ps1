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
    row = '| D340 | Exams, exam subjects, a class exam in a group and marks can be deleted, drafts always (owner, 2026-12-15; task DEL.1; amends D159, D297 (3) and D338 (2) for deleting only) | Owner approved (2026-12-15, owner/decision-D340.md). (Task DEL.1, after SWA.1) (1) A mark submission row (draft, submitted or unlocked) and empty result rows (no mark and not absent) never block a delete and go with the subject or exam. (2) With real marks, deleting a subject or an exam needs a confirmation that names how many students have marks; confirmed, it deletes them with the marks; linked papers are unlinked and stay in the question bank; each delete is audited (who, when, which exam or subject, how many marks; no amounts or names). (3) Inside an exam group the exam of one class can be deleted by the same rules; the group and the other classes stay. (4) The mark sheet can delete one student mark and, with a confirmation, all marks of the subject; the cells become empty again. (5) A published exam: only admin may delete the exam, a subject, a class exam or marks, with a warning that parents and students will no longer see that result; entering or changing marks after publishing stays closed (D159 is relaxed for deleting only); nobody else deletes anything in a published exam. (6) Before publishing the permissions stay as now (D297, D299, D322); a teacher deletes marks where they may enter them. No new table or column; no financial rows (D32 not touched). No test is removed or weakened; old tests that expect a refusal because marks exist are updated only where this decision changes the behaviour, each named in PROGRESS. New tests: draft without marks deletes, marks need confirmation and are audited, one and all marks deleted, published deleted by admin only, another institution 404, the warnings in Bangla and English. Task: DEL.1. |' + '\n'
    def f(s):
        assert '| D340 |' not in s, 'D340 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D340: DEL.1 deleting exams, subjects, class exams and marks\n"
            "R21_APPROVED.update({'DEL.1': ('D340', ['SWA.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d336.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D340 deleting exams and marks" -m "Change-Request: D340"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D340 DEL.1" -m "Change-Request: D340"
git push origin claude/r216-omr-d127
git log --oneline -3
