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
    row = '| D331 | The receipt PDF link: the black-and-white flag stays (owner, 2026-12-15; amends D331) | Owner approved (2026-12-15). (Task RCT.6) D331 said the PDF link takes a colour flag and is black-and-white without it. Instead the PDF link keeps its old black-and-white flag (print=bw) and is in colour without it, as two existing tests (FeeCollectionTest, ReceiptLayoutTest) check; the receipt screen starts in black-and-white and always asks for black-and-white unless colour is chosen, so what the user sees and prints is as D331 says. Everything else in D331 stays. Task: RCT.6. |' + '\n'
    def f(s):
        assert '| D331 |' not in s, 'D331 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|30) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
'@
$f = Join-Path $env:TEMP "d331.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D331 receipt PDF keeps the black-and-white flag" -m "Change-Request: D331"
git push origin claude/r216-omr-d127
git log --oneline -3
