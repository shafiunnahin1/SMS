$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D371 |' not in s and "('D371'" not in s, 'D371 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new + nl + s[j:]
step = sys.argv[1]
if step == 'decision':
    row = '| D371 | The map on the glossy home page shows the institution\'s exact place: one new optional field in the website settings (WEBD.9) (owner, 2026-12-25; extends D370 and amends its (4)) | Owner approved (2026-12-25). (Task WEBD.9) Why: the map frame asks Google for the institution\'s address, and for a village address Google shows the whole village, not the institution. (1) What is new: one optional field beside the map link in the website settings, "\u09ae\u09cd\u09af\u09be\u09aa\u09c7 \u09aa\u09cd\u09b0\u09a4\u09bf\u09b7\u09cd\u09a0\u09be\u09a8\u09c7\u09b0 \u099c\u09be\u09af\u09bc\u0997\u09be": what one types in the search box of Google Maps to find the institution, that is its name with the upazila, or its coordinates (latitude, longitude). Plain text, at most 200 characters, kept with the other contact texts in `settings.public_site.contact` as `map_place`; no new table, column, migration or package. docs/modules/public-website.md gets the field. (2) Filled: the map frame shows this place instead of the address, and so does the map button while the map link is empty; a map link that is given stays the button\'s address. Empty: everything is as today. This amends D370 (4): there is a map frame when this field or the address has a text, and no location section only when this field, the address and the map link are all empty. (3) What does not change: the address text shown on the site, on receipts and everywhere else; the map link; when the frame loads, the button beside it, the line under it and its size (D370 (2), (3), (5)); what Google learns about the visitor (D370 (6)); the other six designs (a link only, D327 (4)); every institution that leaves the field empty. (4) In the settings: a line under the field says what to write, that an empty field means the address, and that the address text on the site stays as it is. A link beside it opens the typed text on Google Maps in a new tab, only when the admin taps it, so that the place can be seen before saving. A web link typed in this field is refused with a line saying that it belongs in the map link field. Coordinates typed in Bangla digits are saved in English digits, because Google does not find them otherwise. (5) Checked on 2026-12-25 with Google\'s real frame in a browser: the school\'s name with the upazila and its coordinates both show the red mark at the school, at the width of a computer and of a phone. With the name, the mark also carries the name as Google has it, and on a wide screen Google\'s own small card; with coordinates there is only the mark. A common name shows several marks, and a name that Google does not find shows a map of the whole world without a mark; that is why (4) has a link to look first. The map link cannot serve the frame by itself: a short link (maps.app.goo.gl) does not say where the place is, and our server does not follow links to other sites. (6) Tests: the frame and the button with the field filled and empty, with and without a map link; the address text the same in both; a web link refused; Bangla digits; the line and the link in the settings; the other designs and another institution unchanged. |'
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D370 |', row))
else:
    new = "R21_APPROVED.update({'WEBD.9': ('D371', ['WEBD.8'])})   # D371: the map's own place field, empty = the address"
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_APPROVED.update({'WEBD.8': ('D370'", new))
'@
$f = Join-Path $env:TEMP "d371.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D371 the map on the glossy home page shows the institution's exact place (WEBD.9)" -m "Change-Request: D371"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D371 WEBD.9" -m "Change-Request: D371"
git push origin claude/r216-omr-d127
git log --oneline -3
