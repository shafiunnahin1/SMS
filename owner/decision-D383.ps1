$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git pull failed: nothing was changed, run the script again" }
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D383 |' not in s and "'D383'" not in s, 'D383 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new.replace(chr(10), nl) + nl + s[j:]
if sys.argv[1] == 'decision':
    row = """| D383 | How the source type of a question is worked out for the students' source page (QBSRC.1) (owner, 2026-12-27; amends D382 (1), (3) only) | Owner approved (2026-12-27). Reason: none of the published questions has one of the eight source types written in `note`, so D382 as written would show students nothing. (1) The source type of a source row is worked out by the server from what is already there, the first rule that fits: (a) `note` is one of the eight source types (the question editor and the import review write it): that type; (b) `exam_type` names an admission test: admission; (c) `board` is filled: board; (d) `exam_type` names a model test: model_test; (e) `institution_name` is filled: madrasa or college when the name says so, else school; (f) anything else, such as a guide's practice question: other. (2) The name shown and switched under a type is the exam type; when it is empty, the free text of `note` without the part in brackets; when that is empty too, "no name". (3) At the start open: board and admission as a whole, and under every other type the names that are a test (selection) exam; everything else is closed, guide practice questions and ordinary school exams too. (4) The source data itself is not changed or rewritten, and the filters of writers and institutions stay as they are. (5) The rule is one place in the code, used by the list of the page, its counts and the students' check alike, and the tests hold every form of source found on the live site on 2026-12-27. Everything else in D382 stays. No new table, column or package. |"""
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D382 |', row))
else:
    new = """R21_ADDITIONAL_DECISIONS.update({'QBSRC.1': [*R21_ADDITIONAL_DECISIONS.get('QBSRC.1', []), 'D383']})   # D383: how the source type is worked out"""
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_CONTROLLERS.update({'LGL.1': {", new))
'@
$f = Join-Path $env:TEMP "d383.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D383 how the source type is worked out (QBSRC.1)" -m "Change-Request: D383"; if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D383 QBSRC.1" -m "Change-Request: D383"; if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git push failed: the commits are only on this computer, run: git push origin claude/r216-omr-d127" }
git log --oneline -3
