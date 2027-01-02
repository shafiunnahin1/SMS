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
    row = '| D328 | Institution contact in the general settings, used everywhere; a new receipt look (owner, 2026-12-14; amends D325 and D202 contact) | Owner approved (2026-12-14). (A, task CONT.1) The general settings get, beside upazila and district: an address in Bangla and in English, up to three phone numbers and an email, kept in the institution\'s existing settings JSON (no new table or column). Receipts, the website and every other place take the address, phones and email from there. The website settings lose their address, phone and email fields; Facebook, the map link and WhatsApp stay there. Nothing is lost: while a general field is empty the old website value is shown. (B, task RCT.5) The receipt keeps its width and fills the full page height (A5 portrait single, A4 landscape with the office copy); the layout, colours and CSS of the owner\'s sample owner/receipt-design-D328.html (mapped to theme tokens): top rule, logo, large name, the address as plain names in order (village, upazila, district, without labels), phones and email under it, the office-copy mark, the title "Tuition / Fee Receipt" (bn: \u09ac\u09c7\u09a4\u09a8 / \u09ab\u09bf \u0986\u09a6\u09be\u09df\u09c7\u09b0 \u09b0\u09b8\u09bf\u09a6) on a light band with a left accent rule and more padding, fee table, amount in words with total / paid / due, payment method and collector, two signatures, and a one-line footer of the name and slogan; the class and roll are those of the student\'s enrollment in the academic year of the payment date, also when a line has no enrollment ("-" when none); the whole receipt (labels, dates, numbers, amount in words, address, slogan) follows the user\'s language, English or Bangla, on screen, print, PDF and JPG; the slogan (D325 footer) is kept in Bangla and English, each falling back to the other. Everything else in D325 stands. Tests: the fields save, a bad email or more than three phones is 422; receipt and website show the general contact, falling back to the old website values; the new title; English address, slogan and words in English; the class and roll of the payment year without a line enrollment; another institution unchanged. Tasks: CONT.1, then RCT.5, after WEBD.6. |' + '\n'
    def f(s):
        assert '| D328 |' not in s, 'D328 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-7]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'WEBD.2'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D328: institution contact in the general settings; a new receipt look\n"
            "R21_APPROVED.update({'CONT.1': ('D328', ['WEBD.6']), 'RCT.5': ('D328', ['CONT.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d328.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D328 institution contact and receipt look" -m "Change-Request: D328"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D328 CONT.1 RCT.5" -m "Change-Request: D328"
git push origin claude/r216-omr-d127
git log --oneline -3
