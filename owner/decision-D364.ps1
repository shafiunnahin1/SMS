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
    row = '| D364 | The glossy home page made exactly like the owner\'s sample, new website settings, and the photo gallery (WEBD.7, GAL.1, LOGO.2, CONS.1) (owner, 2026-12-24; amends D326 and D327 (4)) | Owner approved (2026-12-24). (A, task WEBD.7) The existing glossy design (`home_design` = glossy, D327) is rebuilt to match the owner\'s sample islamia-school-landing-page-v2.html exactly: layout, section order, spacing, card sizes, shadows, gradients, the tilted hero picture with floating cards, scroll and hover animations, a day/night button, and the phone and tablet forms. Order: top bar, navbar, hero, statistics, 8 shortcuts, why us, about, founders, teachers, managing committee, achievers, gallery, notices and Facebook, parent comments, admission, FAQ, contact, map, footer. The top bar, navbar and footer follow the sample on the glossy home page only; other public pages and the other six designs stay as they are. Colours: the sample\'s navy, cyan and gold kept as theme tokens in one place (no hex in components; lint rules unchanged). On a phone the navbar stays one line and the menu opens floating over the page, closing on Escape, an outside tap or a link. Kept from D252/D326/D327: SolaimanLipi and Tinos only (no Google Fonts or CDN), no sample pictures, placeholder names, made-up comments or figures, the name from the institution\'s data, no demo login or admission form (links to /login and /admission, the admission button only while admission is open), texts through t() in bn and en, reduced motion. Changed from D327 (4): the map is shown in its place in the sample as an iframe that loads only when the visitor taps it, with a direct link beside it. New fields in `settings.public_site` (no new table or column): up to 4 statistics (number and label) and up to 2 hero floating cards, entered by the institution; office hours (one line); FAQ, up to 10 question and answer pairs, plain text only; an empty field is not shown. (B, task GAL.1) The photo gallery of public-website-plus section 1: tables `gallery_albums` and `gallery_items` exactly as in schema.sql; a \"Photo gallery\" tab in the admin website settings (albums: create, edit, delete; several photos uploaded at once; caption, order, show/hide; a confirmation before deleting); jpg/png/webp up to 3 MB each, up to 200 per album; the server re-encodes (EXIF/GPS removed), at most 1600px with a 400px thumbnail, UUID names, public disk; deleting removes the files; a warning not to name students in captions (a warning, not a block). Photos: the institution does not need a parent\'s consent to publish photos; the institution decides what is public and what is private and is responsible for protecting personal data; if a parent objects, accepting or refusing is the institution\'s decision and responsibility, the system never removes a photo by itself, and the admin can hide or delete it. This changes public-website-plus section 1 (the consent checkbox rule) and section 9 (the \"no checkbox = 422\" test): there is no consent checkbox, and GalleryConsentTest becomes GalleryUploadTest (EXIF/GPS removed by re-encoding, UUID names, at most 3 MB, a hidden album not public, a deleted photo\'s file gone, another institution\'s album 404). The glossy home page shows the newest photos of public albums in the sample\'s gallery grid with an \"All photos\" link, and a public /gallery page (album list, keyboard lightbox) is added to the public menu; without gallery photos the glossy page shows the hero and consenting teachers\' pictures as today. Tenant-separated, inside module public_site and admin permission; the website settings guide is updated. Tests: GalleryUploadTest as above; for WEBD.7: sections with data shown, without data hidden, no admission button while closed, another institution and the other designs unchanged. (C, task LOGO.2) The admin website settings get separate logo uploads: the header logo (wide, transparent PNG, the existing institution logo), a square icon (one upload of at least 512px; the server makes the 512, 192 and 180 px PNGs for the phone home screen and the web app) and the browser tab icon (the existing favicon; the server makes a 32 px PNG and favicon.ico); PNG/JPG/WebP, re-encoded on the server, transparency kept, public disk; the square icon path in `settings.public_site` (no new table or column); while one is empty the header logo is used as today. Tests: each upload saved and served, a wrong type or too small 422, another institution unchanged. (D, task CONS.1) The consent form (pdf/consent-form.blade.php and the pdf.consent_form language files, bn and en) drops the tick box for photos; instead one line of information: \"\u09aa\u09cd\u09b0\u09a4\u09bf\u09b7\u09cd\u09a0\u09be\u09a8 \u09a4\u09be\u09b0 \u09a8\u09bf\u09af\u09bc\u09ae \u0985\u09a8\u09c1\u09af\u09be\u09af\u09bc\u09c0 \u09b6\u09bf\u0995\u09cd\u09b7\u09be\u09ae\u09c2\u09b2\u0995 \u0995\u09be\u099c, \u0985\u09a8\u09c1\u09b7\u09cd\u09a0\u09be\u09a8 \u0993 \u0985\u09b0\u09cd\u099c\u09a8\u09c7\u09b0 \u099b\u09ac\u09bf \u0993\u09af\u09bc\u09c7\u09ac\u09b8\u09be\u0987\u099f \u0993 \u09aa\u09cd\u09b0\u099a\u09be\u09b0\u09c7 \u09aa\u09cd\u09b0\u0995\u09be\u09b6 \u0995\u09b0\u09a4\u09c7 \u09aa\u09be\u09b0\u09c7\u0964\" (en: \"The institution may publish photos of educational work, events and achievements on its website and in its publicity, under its own rules.\"); the draft / lawyer review note at the bottom is removed (no lawyer review is needed). The other consents (data, SMS, health) and how to withdraw them stay unchanged. docs/legal/privacy-and-consent.md section 3 (photos) and the site\'s /privacy page, where it speaks of photo consent, are aligned with this. Existing `consents` rows of type photo are not deleted. Student profile and document photos stay private as before; the ID card rules are unchanged. |\n'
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
            "R21_APPROVED.update({'WEBD.7': ('D364', ['WEBD.5']), 'GAL.1': ('D364', ['WEBD.7']), 'LOGO.2': ('D364', ['GAL.1']), 'CONS.1': ('D364', ['GAL.1'])})\n") + s[j:]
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
git commit -m "decision: D364 the glossy home page as the sample, the photo gallery and logo uploads and the consent form (WEBD.7, GAL.1, LOGO.2, CONS.1)" -m "Change-Request: D364"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D364 WEBD.7, GAL.1, LOGO.2 and CONS.1" -m "Change-Request: D364"
git push origin claude/r216-omr-d127
git log --oneline -3
