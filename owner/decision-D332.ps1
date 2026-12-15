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
    row = '| D332 | A new student\'s admission form for a coming year, with a referrer (owner, 2026-12-15) | Owner approved (2026-12-15). (Task NYA.4) On the Next year page, the Admit dialog offers two ways: (1) find an existing student, as now; (2) a new admission form: the same fields as Add student (name, guardian phone, gender, religion, date of birth, consents) but no class of the current year; saving creates the student and admits them at once in the chosen class of the chosen coming year: confirmed straight away, with no admission test or lottery (none for such a class, e.g. Play), whether paid or not; unpaid fees stay as dues to collect later. The form has an optional roll field: given, that roll (unique in the class of that year); empty, the next roll by serial in that class of that year. The roll can be changed later, as other rolls. The form has a checkbox "Referred by someone"; ticked, it shows a picker of the institution\'s teachers and staff (as D203 referrals) and the chosen person is kept on the student as the referrer: a new nullable column students.referred_by (users.id, same institution), shown on the student profile and editable by the admin. Unticked, nothing is kept. Who may use it: admin, institution_staff and teachers (the new form; finding an existing student stays as now). One migration (students.referred_by) and schema.sql to match. Tests: a new student is created and admitted (confirmed) in the coming year in one step, also unpaid with the dues left; a given roll is kept, a duplicate roll refused, an empty roll takes the next serial; a teacher may use the form; the referrer is kept and must be of the same institution; without the box no referrer; an existing student admit is unchanged; another institution unchanged. Task: NYA.4, after RCT.6. |' + '\n'
    def f(s):
        assert '| D332 |' not in s, 'D332 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[01]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D332: a new student's admission form for a coming year, with a referrer\n"
            "R21_APPROVED.update({'NYA.4': ('D332', ['RCT.6'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d332.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D332 new student admission form for a coming year" -m "Change-Request: D332"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D332 NYA.4" -m "Change-Request: D332"
git push origin claude/r216-omr-d127
git log --oneline -3
