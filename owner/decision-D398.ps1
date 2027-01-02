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
    row = """| D398 | An existing exam never moves silently to another batch (BRD.2) (owner, 2027-01-02; amends only the fill and the first choice of `exams.academic_year_id` in D397) | Owner approved (owner/decision-D398.md; approved by running owner/decision-D398.ps1). The date of an exam alone never decides its batch. The fill of `exams.academic_year_id` for existing exams takes the year of the exam's own section; else the one academic year, at the time of the exam, of the students who have marks; else, without marks and ended before the current academic year began, that earlier year. Every other exam (no marks, or marks of two batches) stays NULL, which works as before for the whole class, and is listed for the admin. The admin sees and can change the batch of each exam or of a whole exam group at once, audited, and refused with the reason when saved marks would fall outside. A new exam starts with the choice of the last exam of that class in its exam group, else this year's students. Saved marks never change. All else in D397 stays; no new task, table or package. |""" + '\n'
    def f(s):
        assert '| D398 |' not in s, 'D398 exists already'
        i = s.index('\n| D397 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
'@
$f = Join-Path $env:TEMP "d398.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D398 an existing exam never moves silently to another batch (BRD.2)" -m "Change-Request: D398"
if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git push failed" }
git log --oneline -2
