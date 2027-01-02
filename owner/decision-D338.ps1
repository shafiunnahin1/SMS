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
    row = '| D338 | Exam subjects as folders with a menu, question kinds with own kinds kept, kinds changeable after marks (owner, 2026-12-15; under D337, task EXF.1; amends D297/D158 subject editing) | Owner approved (2026-12-15, owner/decision-D338.md). (Task EXF.1, after YE.2) (1) Inside an exam every subject is a folder card with its full marks, kinds and progress (students with marks of all students); a click opens its entry sheet (columns = kinds, as now). (2) A menu on each card: question kinds with full and pass marks, schedule (date, time, room), link a paper (as now), teacher (opens the subject page where the teacher is set), remove (only without marks, as now). (3) Kinds offered: MCQ, short, knowledge, comprehension, application, higher ability, creative, practical, and other written by the user; no limit on the number of parts per subject (was 5; owner: unlimited). (4) Own written kinds are kept per institution in institutions.settings key exam_part_kinds (at most 30 names) and offered next time; an own kind can be deleted from that list (owner: kinds can be deleted), which leaves subjects that used it unchanged; no new table or column. (5) Kinds, full and pass marks may change even after marks exist (owner: can be changed): the subject results are recalculated as now; an added kind starts empty, a removed kind no longer counts in the total; a change that leaves a saved mark above its new full mark is refused, as now; a published exam stays closed (D159). (6) Permissions as now (D297, D299, D322); teachers enter marks for their own subjects. Old exams and live data are unchanged. No test is weakened or removed; new tests: eight kinds and an own kind kept, offered back and deleted from the list, more than five parts (for example 12) kept, kinds added or removed after marks regrade the totals, a saved mark above a new full mark refused, progress counts, another institution 404, the page cards and menu at 360px and desktop in Bangla and English. Task: EXF.1. |' + '\n'
    def f(s):
        assert '| D338 |' not in s, 'D338 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-7]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D338: EXF.1 exam subject folders and question kinds\n"
            "R21_APPROVED.update({'EXF.1': ('D338', ['YE.2'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d336.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D338 exam subject folders and question kinds" -m "Change-Request: D338"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D338 EXF.1" -m "Change-Request: D338"
git push origin claude/r216-omr-d127
git log --oneline -3
