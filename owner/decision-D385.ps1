$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git pull failed: nothing was changed, run the script again" }
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D385 |' not in s and "'D385'" not in s, 'D385 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new.replace(chr(10), nl) + nl + s[j:]
if sys.argv[1] == 'decision':
    row = """| D385 | A soft look (raised cards and buttons) as a further ready-made theme (SOFT.1) (owner, 2026-12-27; extends docs/THEMING.md "Token Schema" and "Seeded Presets") | Owner approved (2026-12-27). Owner (chat, with a sample picture): a theme whose cards and buttons look like the picture. (Task SOFT.1) (1) The card style of a theme gets a fourth value, `soft`: one light grey ground, cards and buttons raised by a light and a dark shadow, the chosen button, tab and menu item and the input fields pressed in, round icon buttons, large corners. (2) A new ready-made theme `soft-grey` uses it, with orange as its main colour; an institution can keep its own colours with it, and can choose the card style `soft` with any other theme in the appearance settings. (3) No institution's look changes by itself: it is chosen in the appearance settings as every theme, and left the same way. (4) Clear to read before pretty: normal text and the words on buttons have a contrast of at least 4.5 to 1; the main button is filled with the main colour; input fields and buttons also keep a thin visible edge, the keyboard focus ring stays, and what is chosen is shown by colour too, never by the shadow alone. (5) Tables and long lists stay flat on white with plain lines, without a shadow on each row, so they stay readable and quick on slow phones. (6) In dark mode the shadows are weaker and the edge does the work; with the high contrast mode of the device there are edges and no shadows. (7) Printed pages, PDFs, marksheets, receipts and the public home pages do not change. (8) No new table or column, no new package, no new page: only the new value in the list of allowed values, the shared components (card, button, input, tabs, menu, dialog) and their preview; the ready-made theme is added on a running site by a new migration that adds this one row only if it is missing and changes no other theme. (9) The existing tests that count or list the ready-made themes get the seventh; docs/THEMING.md is updated. |"""
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D384 |', row))
else:
    new = """R21_APPROVED.update({'SOFT.1': ('D385', ['LGL.1'])})   # D385: a soft look as a ready-made theme"""
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_CONTROLLERS.update({'LGL.1': {", new))
'@
$f = Join-Path $env:TEMP "d385.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D385 a soft look as a ready-made theme (SOFT.1)" -m "Change-Request: D385"; if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D385 SOFT.1" -m "Change-Request: D385"; if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git push failed: the commits are only on this computer, run: git push origin claude/r216-omr-d127" }
git log --oneline -3
