# Owner-run only: the agent must not execute this script.
# D256: (1) the decision row after D255, (2) API_RATE_LIMIT 5000 in the CI e2e job only. Two commits; no push.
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D256-e2e-api-rate-limit.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D256 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D255 \|' -or $content -match '(?m)^\| D256 \|') { throw 'Run approve-D255.ps1 first (D255 row missing) or D256 already present.' }
$anchor = '      CENTRAL_DOMAINS: lvh.me,admin.lvh.me'
if ($y.Contains('API_RATE_LIMIT') -or ([regex]::Matches($y, [regex]::Escape($anchor))).Count -ne 1) { throw 'ci.yml validation failed.' }
$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D255 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D256 CI browser smoke API rate limit" -m "Change-Request: D256"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
$ynl = if ($y.Contains("`r`n")) { "`r`n" } else { "`n" }
$y = $y.Replace($anchor, $anchor + $ynl + '      API_RATE_LIMIT: 5000   # D256: every browser test runs from one machine; production keeps 300/min')
[IO.File]::WriteAllText($ci, $y, $utf8)
git add -- .github/workflows/ci.yml
git commit -m "ci: higher API rate limit in the browser smoke only (D256)" -m "Change-Request: D256"
if ($LASTEXITCODE -ne 0) { throw 'Workflow commit did not complete; inspect git status.' }
Write-Host 'D256 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
