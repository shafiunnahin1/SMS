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
    row = """| D400 | First salaries and pay methods for many at once; each institution's own rules for absence and late days; excused late (PRL.1-PRL.4) (owner, 2027-01-02; amends D383 (13), D85, D86) | Owner approved (owner/decision-D400.md; approved by running owner/decision-D400.ps1). (1) PRL.1, after YR.1: one page lists every active teacher and staff member, those without a salary first; basic and the amounts of the components (house rent, medical, transport; the defaults are created on first use) are entered for many at once with one effective date that a row may change; each row becomes an `initial` revision, a wrong row is refused with its reason and the others are kept; the admin approves the list at once. Maker-checker stays (D33): who proposed does not approve, except a sole admin. `initial` leaves the old revision form. (2) PRL.2, after PRL.1: the pay method of each person on the same page (cash, bank, bkash, nagad, rocket, cheque), cash for everybody at once; bank and mobile need an account number, shown as the last 4 digits only and never logged; an item held for a missing method can then be released. (3) PRL.3, after PRL.2: the admin sets the institution's own rules in `institutions.settings.payroll`: how many late days make one absent day (0 = off, the default), and from which date attendance counts. Late days are counted within a month as whole-number division, the rest is not carried over. A working day before that date without an entry is not deducted; from that date on, and when no date is set, it counts as absent as before; a day marked absent and unpaid leave are deducted as before, approved paid leave never. A day after today never counts as absent. The draft shows for each person the absent, late, excused late, leave and unmarked days and the amount each reason deducts, and warns when no weekly holiday is set. Approved and paid runs never change. No institution's rule is written in code; for IPS the admin sets 3 late days and 2027-01-01. (4) PRL.4, after PRL.3: a late day can be excused with a reason by the admin and by the persons the admin names for it (at IPS the head and the assistant head teacher), never guessed from a designation; nobody but an admin excuses the own late day; it can be taken back; the status and the times stay, and an excused late day is not counted in the pay. Not possible once the month has an approved or paid run of that person. Who excuses sees no salary. Those who may enter attendance (D383 (12)) keep entering any past day without a day limit until the month has an approved or paid run of that person; the attendance page also lists the working days without an entry and whose they are, from the date attendance counts, each opening that day. New nullable columns on `teacher_attendances` and `staff_attendances`, append-only with `schema.sql`. No new table or package; no money row is deleted (D32); amounts, names and account numbers never in logs; every change audited. New salary routes: admin and accountant; the rules: admin. |""" + '\n'
    def f(s):
        assert '| D400 |' not in s, 'D400 exists already'
        i = s.index('\n| D399 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'PRL.1'" not in s, 'PRL exists already'
        i = s.index("R21_TABLES.update({t: {'batches': 'D399'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D400: first salaries, pay methods and each institution's own pay rules\n"
            "R21_APPROVED.update({'PRL.1': ('D400', ['YR.1']), 'PRL.2': ('D400', ['PRL.1']), 'PRL.3': ('D400', ['PRL.2']), 'PRL.4': ('D400', ['PRL.3'])})\n"
            "R21_TABLES.update({'PRL.4': {'teacher_attendances': 'D400', 'staff_attendances': 'D400'}})\n"
            "R21_CONTROLLERS.update({'PRL.1': {'SalarySetupController': 'D400'}, 'PRL.2': {'SalarySetupController': 'D400'}, 'PRL.3': {'PayrollRulesController': 'D400'}, 'PRL.4': {'LateExcuseController': 'D400'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d400.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D400 first salaries, pay methods and pay rules (PRL.1-PRL.4)" -m "Change-Request: D400"
if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D400 PRL.1-PRL.4" -m "Change-Request: D400"
if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git push failed" }
git log --oneline -3
