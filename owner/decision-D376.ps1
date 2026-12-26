$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git pull failed: nothing was changed, run the script again" }
$py = @'
import io, sys
def nl(s, j): return '\r\n' if s[j-2:j] == '\r\n' else '\n'
if sys.argv[1] == 'decision':
    p = 'docs/LOCKED-DECISIONS.md'
    s = io.open(p, encoding='utf-8', newline='').read()
    assert '| D376 |' not in s, 'D376 is already used'
    i = s.index('| D375 |'); j = s.index('\n', i) + 1
    new = '| D376 | PHP JIT off in the browser test job of GitHub (owner, 2026-12-26) | Owner approved (2026-12-26). The browser job in `.github/workflows/ci.yml` runs the API on the small PHP development server. With the PHP JIT on, that server drops requests, so browser tests turn red by chance; with JIT off it does not. The job sets `opcache.jit=disable` and `opcache.jit_buffer_size=0`. No test is changed, skipped or removed by this. The live site does not use JIT and is not touched. |'
else:
    p = '.github/workflows/ci.yml'
    s = io.open(p, encoding='utf-8', newline='').read()
    assert 'opcache.jit' not in s, 'already there'
    i = s.index('name: Browser smoke'); i = s.index('extensions:', i); j = s.index('\n', i) + 1
    new = '          ini-values: opcache.jit=disable, opcache.jit_buffer_size=0   # D376: with JIT on the development server drops requests'
io.open(p, 'w', encoding='utf-8', newline='').write(s[:j] + new + nl(s, j) + s[j:])
'@
$f = Join-Path $env:TEMP "d376.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D376 PHP JIT off in the browser test job" -m "Change-Request: D376"; if ($LASTEXITCODE) { throw "git commit failed" }
python $f ci; if ($LASTEXITCODE) { throw "ci" }
git add .github/workflows/ci.yml; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "ci: PHP JIT off in the browser test job" -m "Change-Request: D376"; if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git push failed: the commits are only on this computer, run: git push origin claude/r216-omr-d127" }
git log --oneline -3
