# Owner-run only: the agent must not execute this script.
# D270 guard change: CDM.1 (custom domains backend) was approved with its /admin/domains endpoints (D270 (9)), but the
# guard map lists only its table, so C4 refuses the route to DomainController (tagged R2 in docs/release/r1-scope.json).
# One line lets CDM.1 name that one controller, the same way R21_CONTROLLERS does for the other approved tasks.
# One commit; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- infra/guard/agent_guard.py
if ($LASTEXITCODE -ne 0) { throw 'agent_guard.py has local changes; review them first.' }
if ((Get-Content -Raw -Encoding UTF8 docs/LOCKED-DECISIONS.md) -notmatch '(?m)^\| D270 \|') { throw 'D270 is not in docs/LOCKED-DECISIONS.md.' }

$path = Join-Path $repo 'infra\guard\agent_guard.py'
$text = [IO.File]::ReadAllText($path)
if ($text.Contains("'CDM.1': {'DomainController': 'D270'}")) { throw 'Already applied.' }
$nl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
$anchor = "R21_CONTROLLERS = {"
$lines = $text -split "`r?`n"
$hits = @($lines | Where-Object { $_.StartsWith($anchor) }).Count
if ($hits -ne 1) { throw "Anchor found $hits times (expected 1)" }
$i = [Array]::FindIndex($lines, [Predicate[string]]{ param($l) $l.StartsWith($anchor) })
$new = @($lines[0..$i]) + @("R21_CONTROLLERS.update({'CDM.1': {'DomainController': 'D270'}})   # D270: CDM.1's /admin/domains endpoints") + @($lines[($i + 1)..($lines.Length - 1)])
$text = $new -join $nl
[IO.File]::WriteAllText($path, $text, [Text.UTF8Encoding]::new($false))
python -B -c "import ast,sys; ast.parse(open(sys.argv[1], encoding='utf-8').read())" $path
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'agent_guard.py no longer parses; change reverted.' }
git add -- infra/guard/agent_guard.py
git commit -m "owner: D270 guard map - CDM.1 may route to DomainController (C4)" -m "Change-Request: D270"
if ($LASTEXITCODE -ne 0) { throw 'Commit did not complete; inspect git status.' }
Write-Host 'D270 guard change committed locally. Push it (git push), then tell Claude.'
