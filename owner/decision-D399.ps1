$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git pull failed" }
$py = @'
import io, re, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = """| D399 | The whole class moves into the new academic year with one main roll; sections any time (YR.1-YR.3) (owner, 2027-01-02; amends D300 (4) (6), D306 (3), D317 (A) (D), D334) | Owner approved (owner/decision-D399.md; approved by running owner/decision-D399.ps1). School and college only. (1) YR.1, after BRD.1: when a year starts, every promoted place of it becomes the enrollment, also without a section and with the admission fee unpaid (it stays a due, collected at any time; one taken on paper is entered later); a newcomer still needs the payment or a direct admission. Without a section the student is in the whole-class list of that class (and group) and year: one row of `batches` marked by a new column, without a capacity limit, used by attendance, exams, fees and notices like a section. A class with exactly one section keeps D334. A missing main roll becomes the next after the last. Who was not promoted is not moved and not ended; examinees follow D397. A promotion may also be given after the year started (classes 5 to 6 and 8 to 9 in 2027): the student moves at once, enrolled from the start of the year, and is shown as waiting for promotion in the earlier class until then; a monthly fee of the new year already paid there settles the same month of the new class. The promotion page starts with the current year while promotions of it are due. A student already enrolled by hand in that year is linked to the place, never enrolled twice, and the admission fee is listed once; the roll set by hand stays as the section roll. The switch runs every hour instead of once a day, and one failure never stops the others. The year-end page shows the admin how many moved, who did not and why. For a year that was current before this release nobody is moved until the admin has seen the numbers by class and confirmed once. (2) YR.2, after YR.1: `year_students.roll_no` is the main roll, unique in class, group and year, and does not change with the section; the class page lists all students of all sections by it. Sections may be made and the class divided before or after the year starts; moving from the whole-class list into a section keeps the same enrollment, so attendance, marks, dues and payments stay. The section roll is the main roll at first, or a new one from 1 in the order of the main roll, and can be set back. (3) YR.3, after YR.2: unpaid dues of the year just ended stay listed after the move until paid or waived, only after the admin saw the names and totals and turned it on (off at first); classes 9 / 11 of examinees keep the switch of D397; no payment or receipt changes (D32). No row is deleted; migrations are append-only with `schema.sql`; no new package; all audited. A test that assumed that a place without a section or payment waits changes only in that part; every other assert is kept. |""" + '\n'
    def f(s):
        assert '| D399 |' not in s, 'D399 exists already'
        i = s.index('\n| D398 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'YR.1'" not in s, 'YR exists already'
        i = s.index("R21_TABLES.update({'BRD.1'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D399: the whole class moves into the new academic year\n"
            "R21_APPROVED.update({'YR.1': ('D399', ['BRD.1']), 'YR.2': ('D399', ['YR.1']), 'YR.3': ('D399', ['YR.2'])})\n"
            "R21_TABLES.update({t: {'batches': 'D399', 'year_students': 'D399', 'enrollments': 'D399', 'academic_years': 'D399'} for t in ('YR.1', 'YR.2')})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d399.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D399 the whole class moves into the new academic year (YR.1-YR.3)" -m "Change-Request: D399"
if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D399 YR.1-YR.3" -m "Change-Request: D399"
if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git push failed" }
git log --oneline -3
