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
    row = '| D323 | One exams page as folders: year > exam group > class > exam (owner, 2026-12-14; merges the D158 results workspace into the D297 exam groups page; amends D285/D311 menu) | Owner approved (2026-12-14). (1) The admin menu keeps one item "পরীক্ষা ও ফলাফল" (`/admin/exams`); "ফলাফল" leaves the menu and `/admin/exams/results` opens the same page (old links keep working). Teacher menu the same. (2) The page is folders: year > exam group (1st term, annual, …) > class > exam; an exam holds one or more subjects. Every exam belongs to a group: a new exam is created only inside a group. Exams made earlier without a group (the old "পুরনো পরীক্ষা" card) show in their year as one folder "পুরনো পরীক্ষা" and keep working as today (no move between groups: the API does not allow changing an exam\'s group; nothing is deleted or changed). The place is kept in the address. (3) Everything both pages do today stays: create/edit an exam group and add classes and its routine at the group level; at the exam: subjects, marks entry, publish, merit list, question-paper link, result sheets. No table or API change; only the frontend. (4) A page grant (D312) for "results" counts as "exams" (existing grants keep working). (5) Tests: every action of both old pages reachable from the new folders; old address works; one menu item active. Task EXM.1. |' + '\n'
    def f(s):
        assert '| D323 |' not in s, 'D323 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-2]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PRC.6'" if "R21_APPROVED.update({'PRC.6'" in s else "R21_TABLES.update({'BIL.1': {'institutions': 'D320'}})"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D323: one exams page as folders\n"
            "R21_APPROVED.update({'EXM.1': ('D323', ['BIL.3'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d323.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D323 one exams page as folders" -m "Change-Request: D323"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D323 EXM.1" -m "Change-Request: D323"
git push origin claude/r216-omr-d127
git log --oneline -3
