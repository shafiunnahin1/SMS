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
    row = '| D330 | The receipt in black-and-white or colour, both printable (owner, 2026-12-14; amends D329) | Owner approved (2026-12-14). (Task RCT.6) Instead of black-and-white only, the receipt has two looks, and both can be printed and downloaded as PDF: (1) black-and-white, as D329 says, the default; (2) colour, in the institution primary colour: the title band solid primary with white text; header, table head and footer a strong tint of the primary (about 32-35 percent) with near-black text; top rule, logo ring and name in the primary. Text in the primary colour never sits on a primary background. The receipt screen shows a switch between the two looks (a preview of each); the print and the PDF download follow the chosen look (the PDF link takes a colour flag; without it the PDF is black-and-white). print-color-adjust exact in both, so the backgrounds print without background graphics. Everything else in D329 stays. Tests: the PDF without the flag has no institution colour; with the flag it has the primary colour; the screen switch changes the look; the PDF link follows the switch. Task: RCT.6. |' + '\n'
    def f(s):
        assert '| D330 |' not in s, 'D330 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
'@
$f = Join-Path $env:TEMP "d330.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D330 receipt in black-and-white or colour" -m "Change-Request: D330"
git push origin claude/r216-omr-d127
git log --oneline -3
