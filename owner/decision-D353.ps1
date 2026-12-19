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
    row = '| D353 | One page per admin page for a teacher / accountant / staff member: none hides it, view or edit opens the whole page (ONEP.1) (owner, 2026-12-19; changes D322 (3) and ACC.4) | Owner approved (2026-12-19). (1) On `/admin/access` each admin page is none / view / edit for a person, as today. (2) None: the page and its menu item are gone for that person, also their own work on it (for example own class attendance or marks); the server refuses the page (403) as for any page not granted. (3) View or edit: one page, no "mine | all" switch; it opens with all the institution data. View = read only; edit = every add / edit / delete button of the admin page. (4) Own pages with no admin page on the access page (own salary slips, own leave request, profile, password, notices and the like) are not controlled there and stay in the menu as today. (5) This replaces D322 (3) "own work is always there without a tick" and the mine | all switch; the ACC.4 mine mapping is no longer used for the menu or the page. (6) Existing grants keep their values (no migration); before deploy the owner ticks view or edit for the pages each teacher needs (attendance, marks, ...), else those pages disappear for them. (7) Tests that assumed the mine | all switch or always-present own work change only to this rule; every other assert kept. Task: ONEP.1. |' + '\n'
    def f(s):
        assert '| D353 |' not in s, 'D353 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'RCP.1': ('D352'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D353: one page per admin page for staff roles; none hides it (ONEP.1)\n"
            "R21_APPROVED.update({'ONEP.1': ('D353', ['RCP.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d353.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D353 one page per admin page, none hides it (ONEP.1)" -m "Change-Request: D353"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D353 ONEP.1" -m "Change-Request: D353"
git push origin claude/r216-omr-d127
git log --oneline -3
