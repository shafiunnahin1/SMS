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
    row = '| D364 | The glossy home page made exactly like the owner\'s sample, new website settings, and the photo gallery (WEBD.7, GAL.1, LOGO.2) (owner, 2026-12-24; amends D326 and D327 (4)) | Owner approved (2026-12-24). (A, task WEBD.7) The existing glossy design (`home_design` = glossy, D327) is rebuilt to match the owner\'s sample islamia-school-landing-page-v2.html exactly: layout, section order, spacing, card sizes, shadows, gradients, the tilted hero picture with floating cards, scroll and hover animations, a day/night button, and the phone and tablet forms. Order: top bar, navbar, hero, statistics, 8 shortcuts, why us, about, founders, teachers, managing committee, achievers, gallery, notices and Facebook, parent comments, admission, FAQ, contact, map, footer. The top bar, navbar and footer follow the sample on the glossy home page only; other public pages and the other six designs stay as they are. Colours: the sample\'s navy, cyan and gold kept as theme tokens in one place (no hex in components; lint rules unchanged). On a phone the navbar stays one line and the menu opens floating over the page, closing on Escape, an outside tap or a link. Kept from D252/D326/D327: SolaimanLipi and Tinos only (no Google Fonts or CDN), no sample pictures, placeholder names, made-up comments or figures, the name from the institution\'s data, no demo login or admission form (links to /login and /admission, the admission button only while admission is open), texts through t() in bn and en, reduced motion. Changed from D327 (4): the map is shown in its place in the sample as an iframe that loads only when the visitor taps it, with a direct link beside it. New fields in `settings.public_site` (no new table or column): up to 4 statistics (number and label) and up to 2 hero floating cards, entered by the institution; office hours (one line); FAQ, up to 10 question and answer pairs, plain text only; an empty field is not shown. (B, task GAL.1) The photo gallery of public-website-plus section 1: tables `gallery_albums` and `gallery_items` exactly as in schema.sql; a \"Photo gallery\" tab in the admin website settings (albums: create, edit, delete; several photos uploaded at once; caption, order, show/hide; a confirmation before deleting); jpg/png/webp up to 3 MB each, up to 200 per album; the server re-encodes (EXIF/GPS removed), at most 1600px with a 400px thumbnail, UUID names, public disk; deleting removes the files; the photo-consent checkbox is required (without it 422) and a warning not to name students in captions. The glossy home page shows the newest photos of public albums in the sample\'s gallery grid with an \"All photos\" link, and a public /gallery page (album list, keyboard lightbox) is added to the public menu; without gallery photos the glossy page shows the hero and consenting teachers\' pictures as today. Tenant-separated, inside module public_site and admin permission; the website settings guide is updated. Tests as in public-website-plus section 9 (GalleryConsentTest) plus: a hidden album is not public, a deleted photo\'s file is gone, another institution\'s album is 404; for WEBD.7: sections with data shown, without data hidden, no admission button while closed, another institution and the other designs unchanged. (C, task LOGO.2) The admin website settings get separate logo uploads: the header logo (wide, transparent PNG, the existing institution logo), a square icon (one upload of at least 512px; the server makes the 512, 192 and 180 px PNGs for the phone home screen and the web app) and the browser tab icon (the existing favicon; the server makes a 32 px PNG and favicon.ico); PNG/JPG/WebP, re-encoded on the server, transparency kept, public disk; the square icon path in `settings.public_site` (no new table or column); while one is empty the header logo is used as today. Tests: each upload saved and served, a wrong type or too small 422, another institution unchanged. |\n'
    def f(s):
        assert '| D364 |' not in s, 'D364 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1': ('D328'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D364: the glossy home page as the owner's sample, and the photo gallery\n"
            "R21_APPROVED.update({'WEBD.7': ('D364', ['WEBD.5']), 'GAL.1': ('D364', ['WEBD.7']), 'LOGO.2': ('D364', ['GAL.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
    def g(s):
        anchor = "R21_TABLES.update({'WEB.1':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + "R21_TABLES.update({'GAL.1': {'gallery_albums': 'D364', 'gallery_items': 'D364'}})\n" + s[j:]
    rw('infra/guard/agent_guard.py', g)
'@
$f = Join-Path $env:TEMP "d364.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D364 the glossy home page as the sample, the photo gallery and logo uploads (WEBD.7, GAL.1, LOGO.2)" -m "Change-Request: D364"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D364 WEBD.7, GAL.1 and LOGO.2" -m "Change-Request: D364"
git push origin claude/r216-omr-d127
git log --oneline -3
