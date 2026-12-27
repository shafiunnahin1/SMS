$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git pull failed: nothing was changed, run the script again" }
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D379 |' not in s and "('D379'" not in s, 'D379 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new.replace(chr(10), nl) + nl + s[j:]
if sys.argv[1] == 'decision':
    row = """| D379 | Privacy policy and terms of service written by the institution's admin in the general settings and published (LGL.1) (owner, 2026-12-27; amends D27 and docs/legal/privacy-and-consent.md section 8) | Owner approved (2026-12-27). (1) (Task LGL.1) The general settings page gets text areas for the privacy policy and the terms of service, each in Bangla and in English; they start with the platform's own text, and the name, phone and email in it are taken from the general settings. (2) "Save" keeps a draft that only the admin sees; "Publish" puts it on the institution's `/privacy` and `/terms` pages with the date and without the "draft" note and without the notes meant for developers. Until the first publish the platform's text shows with the "draft" note, as now. (3) Only the real admin of the institution writes and publishes, and only for their own institution; who published what and when is logged (never the text itself). Plain text only (headings, lists, paragraphs), never HTML. (4) Stored in the new table `institution_legal_texts` (institution, privacy / terms, bn / en, draft, published text, when, by whom), served by a public read route for the institution's own host. (5) The platform's starting text is completed (no unfinished lines) and names SN-LMS as the software. It has not been checked by a lawyer; the owner knows this and publishes on their own responsibility, and may replace the text at any time. The rest of D27 stays. (6) The schema, the API list, the role matrix, the menu guides and the test fixtures may be updated for this task. |"""
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D378 |', row))
else:
    new = chr(10).join(["""R21_APPROVED.update({'LGL.1': ('D379', ['CPL.3'])})   # D379: privacy policy and terms written in the settings""", """R21_TABLES.update({'LGL.1': {'institution_legal_texts': 'D379'}})""", """R21_CONTROLLERS.update({'LGL.1': {'LegalTextController': 'D379', 'PublicLegalController': 'D379'}})"""])
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_TABLES.update({'WPUSH.1': {'mobile_devices': 'D378'}, 'WPUSH.3': {", new))
'@
$f = Join-Path $env:TEMP "d379.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D379 privacy policy and terms in the settings (LGL.1)" -m "Change-Request: D379"; if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D379 LGL.1" -m "Change-Request: D379"; if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git push failed: the commits are only on this computer, run: git push origin claude/r216-omr-d127" }
git log --oneline -3
