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
    row = '| D335 | Every admission uses the full admission form; no short admission form (owner, 2026-12-15; changes D332 fields and the one-tap lead conversion) | Owner approved (2026-12-15). Owner rule: from now on every admission is made with the full admission form (the Add student form of D315: photo, parents, addresses, siblings, consents and its rules); there is no short admission form. Two places still admit with a short form. (1) Task FAF.1 (after NYA.5): the next year new-student form of D332 becomes the full admission form, keeping the class (and group), the optional roll (empty = next by serial) and the referred-by box; the place stays a direct confirmed admission with dues (D333 unchanged); the server checks the fields with the same rules as adding a student; teachers and staff still do not set the admission date or board numbers (D294). (2) Task FAF.2 (after FAF.1): admitting from an admission application (Leads) no longer creates the student in one tap; it opens the full admission form prefilled from the application (name, phone, guardian name, email, current school), and saving creates the student and marks the application enrolled. No new table or column. Tests: the next year form saves full-form fields and gives the same field errors, with roll, referrer and direct confirmation as before; the lead admission opens the prefilled full form, a tap alone creates no student, saving marks the application enrolled. Existing tests that admit a lead in one tap may be moved to the new path by this decision (same meaning: application to student). Tasks: FAF.1, FAF.2. |' + '\n'
    def f(s):
        assert '| D335 |' not in s, 'D335 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-4]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D335: every admission uses the full form\n"
            "R21_APPROVED.update({'FAF.1': ('D335', ['NYA.5']), 'FAF.2': ('D335', ['FAF.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d335.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D335 every admission uses the full form" -m "Change-Request: D335"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D335 FAF.1 FAF.2" -m "Change-Request: D335"
git push origin claude/r216-omr-d127
git log --oneline -3
