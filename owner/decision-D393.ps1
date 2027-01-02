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
    row = """| D393 | Leave: days used and left on the screen, address during leave, printed application (LVF.1-LVF.3) (owner, 2026-12-30; extends D366) | Owner approved (owner/decision-D393.md; approved by running owner/decision-D393.ps1). (1) LVF.1, after LCR.4: per leave type the days allowed, used and left in the current calendar year, the total used and the pending days apart, as LeaveService counts them now; a teacher sees only their own on the own leave page, an approver those of the teacher or staff member whose leave is looked at or entered. (2) LVF.2, after LVF.1: `leave_applications` gains the optional `leave_address` VARCHAR(255) (append-only migration, `schema.sql` updated); seen only by the applicant and by who may see the leave page, never by a substitute, never in an SMS, push, bell text or log; not changed after handing in. (3) LVF.3, after LVF.2: an A4 PDF of the application in the order of the paper form of the owner: institution name and address from its settings, date, addressee, subject, text with the neutral greeting, applicant, address during leave, the substitutes with how each came to the class (accepted / given by the approver / waiting) and room to sign, blank lines where there is none and for staff, the table of leave days as of the print date, room for the head's signature. Printed by the applicant teacher (own only) and by who may see the leave page; never a draft; a rejected or cancelled one says so. No digital signature. Not included: cover requests for staff, staff asking for leave in the app, rules of a leave type of its own. No new table or package; D366 stays as it is. |""" + '\n'
    def f(s):
        assert '| D393 |' not in s, 'D393 exists already'
        i = s.index('\n| D392 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'LVF.1'" not in s, 'LVF exists already'
        i = s.index("R21_APPROVED.update({'MENU.24'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D393: leave days on the screen, address during leave, printed application\n"
            "R21_APPROVED.update({'LVF.1': ('D393', ['LCR.4']), 'LVF.2': ('D393', ['LVF.1']), 'LVF.3': ('D393', ['LVF.2'])})\n"
            "R21_TABLES.update({'LVF.2': {'leave_applications': 'D393'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d393.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D393 leave days, address during leave, printed application (LVF.1-LVF.3)" -m "Change-Request: D393"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D393 LVF.1-LVF.3" -m "Change-Request: D393"
git push origin claude/r216-omr-d127
git log --oneline -3
