# Owner-run only: the agent must not execute this script.
# D255: (1) the decision row after D254, (2) a queue worker in the CI e2e job. Two commits; no push.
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D255-e2e-queue-worker.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D255 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D254 \|' -or $content -match '(?m)^\| D255 \|') { throw 'Run approve-D254.ps1 first (D254 row missing) or D255 already present.' }
$serve = 'PHP_CLI_SERVER_WORKERS=4 nohup php artisan serve'
$tail = 'run: tail -n 100 /tmp/api.log /tmp/vite.log'
if ($y.Contains('queue:work') -or ([regex]::Matches($y, [regex]::Escape($serve))).Count -ne 1 -or ([regex]::Matches($y, [regex]::Escape($tail))).Count -ne 1) { throw 'ci.yml validation failed.' }
$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D254 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D255 CI browser smoke runs a queue worker" -m "Change-Request: D255"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
$ynl = if ($y.Contains("`r`n")) { "`r`n" } else { "`n" }
$y = [regex]::Replace($y, "(?m)^(\s*)(PHP_CLI_SERVER_WORKERS=4 nohup php artisan serve[^\r\n]*)", ('$1$2' + $ynl + '$1nohup php artisan queue:work --sleep=1 --tries=3 > /tmp/queue.log 2>&1 &   # D255: queued work (question-bank import) must run'))
$y = $y.Replace($tail, 'run: tail -n 100 /tmp/api.log /tmp/vite.log /tmp/queue.log')
[IO.File]::WriteAllText($ci, $y, $utf8)
git add -- .github/workflows/ci.yml
git commit -m "ci: queue worker in the browser smoke (D255)" -m "Change-Request: D255"
if ($LASTEXITCODE -ne 0) { throw 'Workflow commit did not complete; inspect git status.' }
Write-Host 'D255 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
