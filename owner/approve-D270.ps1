# Owner-run only: the agent must not execute this script.
# D270: the decision row after D269 (custom domains through Cloudflare for SaaS instead of Caddy). Task ids CDM.1 and CDM.2 still need the guard's task map (owner's tooling).
# One commit; no push.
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D270-custom-domain-cloudflare-saas.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D270 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D269 \|' -or $content -match '(?m)^\| D270 \|') { throw 'D270 packet or registry validation failed.' }

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D269 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D270 custom domains through Cloudflare for SaaS" -m "Change-Request: D270"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
Write-Host 'D270 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
