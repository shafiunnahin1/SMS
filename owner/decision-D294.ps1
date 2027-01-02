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
    row = ("| D294 | Student admission form: every field on the profile, filled by teachers and staff (owner, 2026-12-12; refines D287 for teacher student edits) | Owner approved (2026-12-12). "
           "(1) The student profile carries every field of the paper admission form; NO new field is required (existing required fields stay as they are); a "
           "filled field is checked for its type (phone format, numbers for income and counts). New nullable columns on students: name_en, phone, study_group "
           "(science/business/humanities or free text), marital_status ENUM('unmarried','married'), nationality; board_results JSON (class 5, class 8, SSC); "
           "father_name_en, father_phone, father_occupation, father_monthly_income DECIMAL(12,2); mother_name_en, mother_phone, mother_occupation, "
           "mother_monthly_income DECIMAL(12,2); guardian_type ENUM('father','mother','other'), guardian_name, guardian_relation (guardian_phone exists); "
           "permanent_address JSON and present_address JSON (house, area, village, union, upazila, district; the old address column stays); birth_order and "
           "siblings_total small numbers; siblings JSON (elder: name, class or occupation, institution; younger: name, class or age, institution); "
           "desired_program TEXT. Class, roll, section and year stay with the enrollment; the school name stays studying_at. One new migration; schema.sql "
           "updated in the same task. The pledges and signatures stay on paper. (2) Who fills it: any teacher may fill and change the whole form for ANY "
           "student (this replaces D287's own-class, five-field teacher edit); institution staff with the students permission may fill it for all students; "
           "the admin as before. (3) Parents' monthly income is shown to everyone who can see that student's profile (owner's choice). (4) Task SAF.1 (after "
           "IMG.1); docs/AUTHORIZATION.md is updated in the same task. Commits carry `Change-Request: D294`. |\n")
    def f(s):
        assert '| D294 |' not in s, 'D294 exists already'
        i = s.index('| D293 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'IMG.1':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + "# D294: full admission form on the student profile (SAF.1)\nR21_APPROVED.update({'SAF.1': ('D294', ['IMG.1'])})\nR21_TABLES.update({'SAF.1': {'students': 'D294'}})\n" + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d294.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D294 student admission form" -m "Change-Request: D294"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D294 SAF.1" -m "Change-Request: D294"
git push origin claude/r216-omr-d127
git log --oneline -3
