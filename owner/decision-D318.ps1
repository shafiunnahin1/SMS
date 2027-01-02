$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = '| D318 | Admission-form board results, achievers with scholarship / SSC-HSC results, upcoming students from younger siblings, address filter (owner, 2026-12-13; amends D294 board_results, extends D286 achievers and D315) | (1) The admission form drops the class 5 and class 8 board-result boxes (scholarship exams replaced them); the SSC result box shows only for colleges. Stored values are kept, not deleted. (2) An "Achievers" menu: scholarship results for class 5 and class 8 (kind: talentpool / general preset, labelled in Bangla and English, or another kind the institution types in), and SSC / HSC results as GPA (0.00-5.00, two decimals) plus grade (A+ … F). An achiever is picked from the institution\'s students (current or former) or typed in by name. Shown on the public home page; for these results D286\'s guardian-consent requirement is lifted (owner, 2026-12-13: the institution publishes as it needs) - still no roll / phone / address, and each can be hidden or removed. (3) Younger siblings get a date of birth, a class if studying, and an institution, all inside the existing `siblings` JSON. Every institution user\'s dashboard (admin, teachers, accountants, staff; no SMS) lists "upcoming students": a sibling aged 4 or more stays listed for 2 years; a sibling in class 5 elsewhere, or aged 10-12, gets a reminder for class 6 admission next year. Admitting the sibling (marked as from that list) ends the reminder, and the elder student\'s parent account is linked to the new student. (4) The student list filters by present address: district > upazila > union > village > area, each a searchable dropdown filled from the values already stored (no fixed list of places). (5) The dashboard\'s "SMS credit" label becomes "Wallet balance" (ওয়ালেট ব্যালেন্স); the amounts do not change. Columns / migrations: (2) needs result columns on `site_achievers` (new migration); (1), (3) and (4) need none. Tasks, in order: AFM.1 (admission form board boxes, wallet-balance label), ACH.1 (site_achievers result columns, server), ACH.2 (achievers menu and public home page), UPC.1 (siblings\' birth date, upcoming students and class-6 reminders on every institution user\'s dashboard, guardian linked on admission), AFL.1 (present-address filter with searchable dropdowns). Commits carry `Change-Request: D318`. |\n'
    def f(s):
        assert '| D318 |' not in s, 'D318 exists already'
        i = s.index('| D317 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "'WVR.1': ('D317', ['GDE.1'])"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D318: board boxes, achievers, upcoming students, address filter\n"
            "R21_APPROVED.update({'AFM.1': ('D318', ['SF.2']), 'ACH.1': ('D318', ['AFM.1']), 'ACH.2': ('D318', ['ACH.1']), 'UPC.1': ('D318', ['ACH.2']), 'AFL.1': ('D318', ['UPC.1'])})\n"
            "R21_TABLES.update({'ACH.1': {'site_achievers': 'D318'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d318.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D318 board boxes, achievers, upcoming students, address filter" -m "Change-Request: D318"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D318 AFM.1 ACH.1 ACH.2 UPC.1 AFL.1" -m "Change-Request: D318"
git push origin claude/r216-omr-d127
git log --oneline -3
