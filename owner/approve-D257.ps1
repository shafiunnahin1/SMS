# Owner-run only: the agent must not execute this script.
# D257: (1) the decision row after D256, (2) fonts-noto-core in the CI Laravel job. Two commits; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- docs/LOCKED-DECISIONS.md .github/workflows/ci.yml
if ($LASTEXITCODE -ne 0) { throw 'Registry or ci.yml has local changes; review them first.' }
$utf8 = [Text.UTF8Encoding]::new($false)
$registry = Join-Path $repo 'docs\LOCKED-DECISIONS.md'
$ci = Join-Path $repo '.github\workflows\ci.yml'
$content = [IO.File]::ReadAllText($registry)
$y = [IO.File]::ReadAllText($ci)
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D257-ci-bengali-font.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D257 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D256 \|' -or $content -match '(?m)^\| D257 \|') { throw 'Run approve-D256.ps1 first (D256 row missing) or D257 already present.' }
$anchor = '      - run: composer install --no-interaction --prefer-dist'
if ($y.Contains('fonts-noto-core') -or ([regex]::Matches($y, '(?m)^' + [regex]::Escape($anchor) + '\r?$')).Count -ne 1) { throw 'ci.yml validation failed.' }
$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D256 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D257 CI Laravel tests install the Bengali font" -m "Change-Request: D257"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
$ynl = if ($y.Contains("`r`n")) { "`r`n" } else { "`n" }
$line = '      - run: sudo apt-get update && sudo apt-get install -y --no-install-recommends fonts-noto-core   # D257: the Bengali font production has (api/Dockerfile.prod)'
$y = [regex]::Replace($y, '(?m)^' + [regex]::Escape($anchor) + '(?=\r?$)', ($line.Replace('$', '$$') + $ynl + $anchor))
[IO.File]::WriteAllText($ci, $y, $utf8)
git add -- .github/workflows/ci.yml
git commit -m "ci: Bengali font for the Laravel tests (D257)" -m "Change-Request: D257"
if ($LASTEXITCODE -ne 0) { throw 'Workflow commit did not complete; inspect git status.' }
Write-Host 'D257 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
