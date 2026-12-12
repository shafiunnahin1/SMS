# Owner-run only: the agent must not execute this script.
# D258: the decision row after D257. One commit; no push.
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D258-landing-3d-threejs.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D258 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D257 \|' -or $content -match '(?m)^\| D258 \|') { throw 'D257 row missing or D258 already present.' }
$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D257 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D258 landing page 3D hero with Three.js" -m "Change-Request: D258"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
Write-Host 'D258 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
