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
    row = '| D351 | Rolls unique per class + group + academic year (RPG.1) (owner, 2026-12-19; changes D300 (5), D317, D332/D333 roll uniqueness) | Owner approved (2026-12-19). (1) A roll number is unique among the open places of one class, one group (academic_groups) and one academic year, not the whole class; a class without groups works as before (one list). (2) The roll page (new roll setup) gets a group picker for a class with groups; a setup, ranking, apply and lock are per class + group + year. (3) Schema: roll_setups gains academic_group_id NULL (FK academic_groups) and the unique key becomes (academic_year_id, program_id, group_key) where group_key = IFNULL(academic_group_id, 0) (stored generated column); append-only migration; existing setups keep NULL (whole class) and stay valid. (4) Saving or applying a roll already used in the same class + group + year is refused with a clear error (roll_taken), never silently ignored; direct admission (D332/D333) checks the same scope. (5) Help text says two students of the same group cannot share a roll. (6) Saved rolls are not changed by the migration (Class 10 2027 Science 1-17 stay). (7) Tests that assumed whole-class uniqueness change only to the group scope; every other assert kept. Task: RPG.1. |' + '\n'
    def f(s):
        assert '| D351 |' not in s, 'D351 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'YE.4'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D351: rolls unique per class + group + year (RPG.1)\n"
            "R21_APPROVED.update({'RPG.1': ('D351', ['YE.4'])})\n"
            "R21_TABLES.update({'RPG.1': {'roll_setups': 'D351'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d351.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D351 rolls unique per class + group + year (RPG.1)" -m "Change-Request: D351"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D351 RPG.1" -m "Change-Request: D351"
git push origin claude/r216-omr-d127
git log --oneline -3
