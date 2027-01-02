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
    row = '| D329 | The PDF receipt date in the user language, black-and-white receipt and fee-year class (owner, 2026-12-14; amends D328 RCT.5) | Owner approved (2026-12-14). (Task RCT.6) The PDF receipt shows its dates (payment date and next due date) in the language of the user: Bangla as "14 December, 2026" in Bangla month names and Bangla digits, English as "14 December, 2026"; the Hijri date beside it (when turned on) stays as it is, in the same language digits. ReceiptHijriTest may change its expected PDF date to this form (its Hijri checks stay: off shows no Hijri date; on shows it; the offset moves it). The receipt (PDF and screen) uses only black, white and grey (owner): the title band mid grey #666666 with white text; header and footer light grey #d4d4d4 and table head #cccccc with black text; top rule, logo ring and name black; no institution colour; print-color-adjust exact so the greys print without background graphics. Class and roll: when the student has no enrollment in the year of the payment date, the receipt (PDF and screen) shows the class and roll of the enrollment in the academic year of the fee paid (the fee line period / fee structure year); with neither it shows a dash. Nothing else changes. Tests: no enrollment in the payment year but one in the fee year shows that class and roll; the Bangla and English PDF date; the Hijri date beside it; no institution colour and print-color-adjust in the PDF; another institution unchanged. Task: RCT.6, after RCT.5. |' + '\n'
    def f(s):
        assert '| D329 |' not in s, 'D329 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-8]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D329: the PDF receipt date in the user language\n"
            "R21_APPROVED.update({'RCT.6': ('D329', ['RCT.5'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d329.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D329 PDF receipt date in the user language" -m "Change-Request: D329"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D329 RCT.6" -m "Change-Request: D329"
git push origin claude/r216-omr-d127
git log --oneline -3
