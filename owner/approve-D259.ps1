# Owner-run only: the agent must not execute this script.
# D259: the decision row after D258. One commit; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE -ne 0) { throw 'Registry has local changes; review them first.' }
$utf8 = [Text.UTF8Encoding]::new($false)
$registry = Join-Path $repo 'docs\LOCKED-DECISIONS.md'
$content = [IO.File]::ReadAllText($registry)
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D259-landing-3d-billboards.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D259 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D258 \|' -or $content -match '(?m)^\| D259 \|') { throw 'D258 row missing or D259 already present.' }
$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D258 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D259 3D landing campus billboards and road-crossing start" -m "Change-Request: D259"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
Write-Host 'D259 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
