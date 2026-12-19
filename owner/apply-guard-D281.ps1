# Owner-run only: the agent must not execute this script.
# D281 guard change: registers the two approved tasks of D281 (6) - CDM.3 (buying a domain: backend) after CDM.2 and
# CDM.4 (the buying part of the Domain page) after CDM.3 - with CDM.3's new table `domain_purchases`, the new
# `sms_credit_transactions.type` value `domain`, and its two controllers, the same way D270 registered CDM.1/CDM.2.
# One commit; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- infra/guard/agent_guard.py
if ($LASTEXITCODE -ne 0) { throw 'agent_guard.py has local changes; review them first.' }
if ((Get-Content -Raw -Encoding UTF8 docs/LOCKED-DECISIONS.md) -notmatch '(?m)^\| D281 \|') { throw 'D281 is not in docs/LOCKED-DECISIONS.md.' }

$path = Join-Path $repo 'infra\guard\agent_guard.py'
$text = [IO.File]::ReadAllText($path)
if ($text.Contains("'CDM.3': ('D281'")) { throw 'Already applied.' }
$nl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
$anchor = "R21_CONTROLLERS.update({'CDM.1': {'DomainController': 'D270'}})"
$lines = $text -split "`r?`n"
$hits = @($lines | Where-Object { $_.StartsWith($anchor) }).Count
if ($hits -ne 1) { throw "Anchor found $hits times (expected 1)" }
$i = [Array]::FindIndex($lines, [Predicate[string]]{ param($l) $l.StartsWith($anchor) })
$new = @($lines[0..$i]) + @("# D281: buying a domain from the Domain page through Cloudflare Registrar, paid from the wallet (CDM.3 backend, CDM.4 screen)", "R21_APPROVED.update({'CDM.3': ('D281', ['CDM.2']), 'CDM.4': ('D281', ['CDM.3'])})", "R21_TABLES.update({'CDM.3': {'domain_purchases': 'D281', 'sms_credit_transactions': 'D281'}})", "R21_CONTROLLERS.update({'CDM.3': {'DomainPurchaseController': 'D281', 'SuperDomainPurchaseController': 'D281'}, 'CDM.4': {'DomainPurchaseController': 'D281'}})") + @($lines[($i + 1)..($lines.Length - 1)])
$text = $new -join $nl
[IO.File]::WriteAllText($path, $text, [Text.UTF8Encoding]::new($false))
python -B -c "import ast,sys; ast.parse(open(sys.argv[1], encoding='utf-8').read())" $path
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'agent_guard.py no longer parses; change reverted.' }
git add -- infra/guard/agent_guard.py
git commit -m "owner: D281 guard map - CDM.3 and CDM.4 (buying a domain)" -m "Change-Request: D281"
if ($LASTEXITCODE -ne 0) { throw 'Commit did not complete; inspect git status.' }
Write-Host 'D281 guard change committed locally. Push it (git push), then tell Claude.'
