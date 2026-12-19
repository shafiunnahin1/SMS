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
    row = '| D341 | Exam folders: department folders, exam group kind, subjects from question papers (owner, 2026-12-15; tasks EXF.2, EXF.3, EXF.4 of D337) | Owner approved (2026-12-15, owner/decision-D341.md). (EXF.3, after DEL.1) exam_groups gets kind ENUM(main, continuous) NOT NULL DEFAULT main in a new migration and schema.sql; old groups are main; the kind is chosen when a group is made and can be changed later by admin or anyone with the D322 edit grant; removing a class from a group follows D340 (warning with the count). (EXF.2, after EXF.3) A class with groups (programs.has_groups) keeps one exam; its subjects show in department folders by the subject group, subjects without a group in every folder, plus an all view; the mark sheet of a group subject lists only that group students; no new table or column. (EXF.4, after EXF.2) Inside a class exam, add subjects from one or more final question bank papers: the subject is matched from the paper subject or chosen, full marks = paper total, question kinds and their marks from the paper questions, the paper is linked as in D158; shown for review before saving; an existing subject is skipped with a reason; draft papers and another institution papers are refused; no new table or column. Permissions as D297, D299, D322; a published exam takes no new subject (D159). No test is removed or weakened. Task: EXF.2, EXF.3, EXF.4. |' + '\n'
    def f(s):
        assert '| D341 |' not in s, 'D341 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'DEL.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D341: EXF.3, EXF.2, EXF.4 exam group kind, department folders, subjects from papers\n"
            "R21_APPROVED.update({'EXF.3': ('D341', ['DEL.1']), 'EXF.2': ('D341', ['EXF.3']), 'EXF.4': ('D341', ['EXF.2'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d336.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D341 exam folders, group kind, subjects from papers" -m "Change-Request: D341"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D341 EXF.2-4" -m "Change-Request: D341"
git push origin claude/r216-omr-d127
git log --oneline -3
