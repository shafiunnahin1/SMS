<?php

namespace App\Services;

use App\Exceptions\{BusinessException, DomainNotAvailable};
use App\Models\{AuditLog, DomainPurchase, Institution, InstitutionDomain, PlatformSetting, SmsCreditTransaction, User};
use App\Notifications\GeneralNotification;
use App\Services\Tenancy\{DomainRegistrar, RegistrarUnavailable};
use App\Support\{Money, Tenancy};
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Validation\ValidationException;

// D281 CDM.3 (docs/modules/custom-domain.md Part H): an institution buys a non-.bd domain here through Cloudflare Registrar
// (the platform account, the owner's card) and pays from its wallet; the renewal is paid from the wallet before Cloudflare
// may charge the card, and auto-renew is on only between that payment and Cloudflare's renewal. Money is paisa integers
// (Money), never float; no money row is ever deleted or changed (D32): a refund is a new ledger row.
class DomainPurchaseService
{
    public const SETTING = 'domain_purchase';
    public const NOTICE_DAYS = 60;
    public const PAY_DAYS = 45;
    public const LAST_PAY_DAYS = 35;
    public const REMOVED = 'removed';   // failure_reason key: the admin removed the bought domain (no re-attach, no renewal)

    public function __construct(private DomainRegistrar $registrar, private DomainService $domains) {}

    /** {enabled, usd_rate, fee} as the Super Admin set them */
    public static function settings(): array
    {
        $v = PlatformSetting::read(self::SETTING, []) ?? [];
        $rate = isset($v['usd_rate']) && preg_match('/^\d{1,6}(\.\d{1,4})?$/', (string) $v['usd_rate']) && self::rate4((string) $v['usd_rate']) > 0 ? (string) $v['usd_rate'] : null;
        return ['enabled' => (bool) ($v['enabled'] ?? false), 'usd_rate' => $rate, 'fee' => Money::format(Money::toPaisa((string) ($v['fee'] ?? '0')))];
    }

    public static function open(): bool
    {
        $s = self::settings();
        return $s['enabled'] && $s['usd_rate'] !== null;
    }

    /** taka paisa = ceil(usd x rate) taka + fee (never less than Cloudflare's price, D281 (2)) */
    public static function price(string $usd, string $rate, string $fee): int
    {
        $micro = self::cents($usd) * self::rate4($rate);          // 1e-2 dollar x 1e-4 taka/dollar = 1e-6 taka
        return intdiv($micro + 999999, 1000000) * 100 + Money::toPaisa($fee);
    }

    /** POST /admin/domain-purchases/check: may this domain be bought, and for how much */
    public function quote(Institution $institution, string $input): array
    {
        if (!self::open()) throw new BusinessException('domain buying is off', 'domain_purchase_off', 422);
        $domain = $this->domains->assertAddable($institution, $input);
        $no = fn (string $reason) => ['domain' => $domain, 'available' => false, 'reason' => $reason, 'amount' => null, 'years' => 1];
        if (str_ends_with($domain, '.bd')) return $no('extension_not_supported');
        if ($this->taken($domain)) return $no('domain_unavailable');
        try {
            $c = $this->registrar->check($domain);
        } catch (RegistrarUnavailable $e) {
            report($e);
            throw new BusinessException('domain provider unavailable', 'domain_provider_unavailable', 503);
        }
        if (!$c['registrable']) return $no((string) ($c['reason'] ?? 'domain_unavailable'));
        if (($c['tier'] ?? 'standard') === 'premium') return $no('domain_premium');
        if ($c['currency'] !== 'USD' || !self::isUsd($c['registration_cost']) || !self::isUsd($c['renewal_cost'])) return $no('price_unavailable');
        $s = self::settings();
        return ['domain' => $domain, 'available' => true, 'reason' => null, 'years' => 1,
            'amount' => Money::format(self::price($c['registration_cost'], $s['usd_rate'], $s['fee'])),
            '_usd' => $c['registration_cost'], '_usd_renewal' => $c['renewal_cost']];
    }

    /** POST /admin/domain-purchases: debit the wallet, then register; any failure gives the whole amount back */
    public function buy(Institution $institution, string $input, string $amount, User $by): DomainPurchase
    {
        $q = $this->quote($institution, $input);
        if (!$q['available']) throw new DomainNotAvailable($q['reason']);
        $paisa = Money::toPaisa($q['amount']);
        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount) || Money::toPaisa($amount) !== $paisa) {
            throw new BusinessException('the price changed', 'domain_price_changed', 409);
        }
        $s = self::settings();
        $p = DB::transaction(function () use ($institution, $q, $paisa, $s, $by) {
            $locked = Institution::whereKey($institution->id)->lockForUpdate()->first();
            if ($this->taken($q['domain'])) throw new DomainNotAvailable('domain_unavailable');
            $balance = Money::toPaisa((string) $locked->sms_balance);
            if ($paisa > $balance) throw new BusinessException('the wallet balance is too low', 'wallet_balance_too_low', 422);
            $p = DomainPurchase::create(['institution_id' => $institution->id, 'domain' => $q['domain'], 'usd_price' => self::usd($q['_usd']),
                'usd_renewal_price' => self::usd($q['_usd_renewal']), 'usd_rate' => $s['usd_rate'], 'fee' => $s['fee'],
                'amount' => Money::format($paisa), 'status' => 'pending', 'created_by' => $by->id]);
            $p->txn_id = $this->move($locked, 'domain', -$paisa, "domain_purchase:{$p->id}", $by->id);
            $p->save();
            AuditLog::record('domain_purchase.paid', $p, ['domain' => $p->domain]);
            return $p;
        });
        try {
            $r = $this->registrar->register($p->domain);
        } catch (RegistrarUnavailable $e) {
            report($e);
            $this->refund($p, 'provider_unavailable');
            throw new BusinessException('domain provider unavailable', 'domain_provider_unavailable', 503);
        }
        $this->follow($p, $r);
        return $p->fresh();
    }

    /** Admin removed the bought domain from the site (DomainController::destroy): it stops serving and is never renewed (no refund, D281 (4)) */
    public function detached(DomainPurchase $p): void
    {
        if ($p->status !== 'registered') return;
        $p->forceFill(['failure_reason' => self::REMOVED, 'renewal_skipped_at' => $p->renewal_skipped_at ?? now()])->save();
        $this->autoRenew($p, false);
        AuditLog::record('domain_purchase.removed', $p, ['domain' => $p->domain]);
    }

    /** domains:purchases (every 10 minutes, as the purchase's institution): pending -> registered / refunded; attach; renewal cycle */
    public function sweep(DomainPurchase $p): void
    {
        if ($p->status === 'pending') {
            try {
                $this->follow($p, $this->registrar->workflow($p->domain));
            } catch (RegistrarUnavailable $e) {
                report($e);
            }
            return;
        }
        if ($p->status !== 'registered') return;
        if ($p->failure_reason !== self::REMOVED) $this->attach($p);
        $this->renewal($p);
    }

    // ---- registration ------------------------------------------------------------------------------------------------

    private function follow(DomainPurchase $p, array $r): void
    {
        if ($r['state'] === 'succeeded') {
            $exp = null;
            try {
                $exp = $this->registrar->get($p->domain)['expires_at'] ?? null;
            } catch (RegistrarUnavailable $e) {
                report($e);
            }
            $p->forceFill(['status' => 'registered', 'expires_at' => $exp ?? now()->addYear(), 'auto_renew' => false])->save();
            AuditLog::record('domain_purchase.registered', $p, ['domain' => $p->domain]);
            $this->attach($p);
        } elseif (in_array($r['state'], ['failed', 'action_required'], true)) {
            $this->refund($p, $r['state']);
        }
    }

    /** the institution_domains row (custom hostname) and the DNS-only CNAME in the new zone; retried by the sweep */
    private function attach(DomainPurchase $p): void
    {
        $institution = Institution::find($p->institution_id);
        try {
            if (!$p->institution_domain_id) {
                $d = InstitutionDomain::forInstitution($p->institution_id)->where('domain', $p->domain)->first()
                    ?? $this->domains->add($institution, $p->domain, (int) $p->created_by);
                $p->forceFill(['institution_domain_id' => $d->id])->save();
            }
            $d = InstitutionDomain::find($p->institution_domain_id);
            if ($d && $d->status === 'pending_dns') $this->registrar->pointTo($p->domain, (string) config('tenancy.cname_target'));
        } catch (RegistrarUnavailable $e) {
            report($e);   // the zone may not exist yet: next sweep
        } catch (BusinessException | ValidationException $e) {
            report($e);   // provider down, or the domain slot is full: the purchase stays registered, next sweep tries again
        }
    }

    private function refund(DomainPurchase $p, string $reason): void
    {
        DB::transaction(function () use ($p, $reason) {
            $row = DomainPurchase::whereKey($p->id)->lockForUpdate()->first();
            if (!in_array($row->status, ['pending'], true)) return;
            $locked = Institution::whereKey($row->institution_id)->lockForUpdate()->first();
            $txn = $this->move($locked, 'refund', Money::toPaisa((string) $row->amount), "domain_purchase:{$row->id}", null);
            $row->forceFill(['status' => 'refunded', 'refund_txn_id' => $txn, 'failure_reason' => $reason])->save();
            AuditLog::record('domain_purchase.refunded', $row, ['domain' => $row->domain, 'reason' => $reason]);
        });
        $p->refresh();
        $this->tellPlatform(__('domains.refunded_title'), __('domains.refunded_body', ['domain' => $p->domain]), $p);
        $this->tellAdmins($p, __('domains.refunded_title'), __('domains.refunded_body', ['domain' => $p->domain]));
    }

    // ---- renewal -----------------------------------------------------------------------------------------------------

    private function renewal(DomainPurchase $p): void
    {
        $this->daily($p);
        $p->refresh();
        if ($p->status !== 'registered' || !$p->expires_at) return;
        $days = now()->diffInDays($p->expires_at, false);
        $removed = $p->failure_reason === self::REMOVED;

        if ($days <= self::NOTICE_DAYS && !$p->renewal_notified_at && !$removed) {
            $p->forceFill(['renewal_notified_at' => now()])->save();
            $this->tellAdmins($p, __('domains.renew_soon_title'), __('domains.renew_soon_body', ['domain' => $p->domain, 'date' => $p->expires_at->format('d/m/Y')]));
        }
        if (now()->greaterThanOrEqualTo($p->expires_at)) {
            $this->expire($p);
            return;
        }
        if ($p->renewal_paid_at || $p->renewal_skipped_at || $days > self::PAY_DAYS) return;
        if ($days < self::LAST_PAY_DAYS) {
            $p->forceFill(['renewal_skipped_at' => now()])->save();
            $this->autoRenew($p, false);
            $this->tellAdmins($p, __('domains.renew_skipped_title'), __('domains.renew_skipped_body', ['domain' => $p->domain, 'date' => $p->expires_at->format('d/m/Y')]));
            return;
        }
        if (Cache::has("domain_purchase:{$p->id}:pay_tried:" . now()->toDateString())) return;   // once a day
        Cache::put("domain_purchase:{$p->id}:pay_tried:" . now()->toDateString(), true, now()->addDay());
        $this->payRenewal($p);
    }

    private function payRenewal(DomainPurchase $p): void
    {
        $institution = Institution::find($p->institution_id);
        if (!self::open() || !$institution || in_array($institution->status, ['suspended', 'inactive'], true)
            || !app(ModuleGate::class)->feature($institution, 'custom_domain')) return;   // cannot be priced or may not keep it: tried again tomorrow
        $s = self::settings();
        $paisa = self::price((string) $p->usd_renewal_price, $s['usd_rate'], $s['fee']);
        $paid = DB::transaction(function () use ($p, $paisa) {
            $row = DomainPurchase::whereKey($p->id)->lockForUpdate()->first();
            if ($row->renewal_paid_at) return false;
            $locked = Institution::whereKey($row->institution_id)->lockForUpdate()->first();
            if ($paisa > Money::toPaisa((string) $locked->sms_balance)) return false;
            $txn = $this->move($locked, 'domain', -$paisa, "domain_renewal:{$row->id}", null);
            $row->forceFill(['renewal_paid_at' => now(), 'renewal_amount' => Money::format($paisa), 'renewal_txn_id' => $txn])->save();
            AuditLog::record('domain_purchase.renewal_paid', $row, ['domain' => $row->domain]);
            return true;
        });
        if (!$paid) return;
        $p->refresh();
        $this->autoRenew($p, true);
        $this->tellAdmins($p, __('domains.renew_paid_title'), __('domains.renew_paid_body', ['domain' => $p->domain]));
    }

    /** once a day: Cloudflare's own view - a renewal done, or a stray auto-renew (on without a wallet payment) */
    private function daily(DomainPurchase $p): void
    {
        $key = "domain_purchase:{$p->id}:read:" . now()->toDateString();
        if (Cache::has($key) && $p->expires_at && now()->lessThan($p->expires_at)) return;
        try {
            $r = $this->registrar->get($p->domain);
        } catch (RegistrarUnavailable $e) {
            report($e);
            return;
        }
        Cache::put($key, true, now()->addDay());
        $cf = $r['expires_at'] ? \Illuminate\Support\Carbon::parse($r['expires_at']) : null;
        if ($cf && $p->expires_at && $cf->greaterThan($p->expires_at->copy()->addDays(30))) {   // renewed by Cloudflare
            $p->forceFill(['expires_at' => $cf, 'renewal_notified_at' => null, 'renewal_paid_at' => null, 'renewal_amount' => null,
                'renewal_txn_id' => null, 'renewal_skipped_at' => $p->failure_reason === self::REMOVED ? now() : null])->save();
            AuditLog::record('domain_purchase.renewed', $p, ['domain' => $p->domain]);
            $this->autoRenew($p, false);
            return;
        }
        if ($r['auto_renew'] && !$p->renewal_paid_at) {
            $this->autoRenew($p, false);
            $this->tellPlatform(__('domains.stray_title'), __('domains.stray_body', ['domain' => $p->domain]), $p);
        } elseif ($p->renewal_paid_at && !$r['auto_renew'] && $p->failure_reason !== self::REMOVED) {
            $this->autoRenew($p, true);   // a paid renewal whose switch did not reach Cloudflare
        }
    }

    private function expire(DomainPurchase $p): void
    {
        DB::transaction(function () use ($p) {
            $row = DomainPurchase::whereKey($p->id)->lockForUpdate()->first();
            if ($row->status !== 'registered') return;
            $update = ['status' => 'expired', 'auto_renew' => false];
            if ($row->renewal_paid_at && $row->renewal_amount) {   // paid but Cloudflare did not renew: the money goes back
                $locked = Institution::whereKey($row->institution_id)->lockForUpdate()->first();
                $update['refund_txn_id'] = $this->move($locked, 'refund', Money::toPaisa((string) $row->renewal_amount), "domain_renewal:{$row->id}", null);
            }
            $row->forceFill($update)->save();
            AuditLog::record('domain_purchase.expired', $row, ['domain' => $row->domain]);
        });
        $p->refresh();
        $d = $p->institution_domain_id ? InstitutionDomain::find($p->institution_domain_id) : null;
        if ($d && $d->status !== 'disabled') $this->domains->deactivate($d, 'disabled', __('domains.expired_reason'));
        $this->tellAdmins($p, __('domains.expired_title'), __('domains.expired_body', ['domain' => $p->domain]));
    }

    private function autoRenew(DomainPurchase $p, bool $on): void
    {
        try {
            $this->registrar->setAutoRenew($p->domain, $on);
            $p->forceFill(['auto_renew' => $on])->save();
        } catch (RegistrarUnavailable $e) {
            report($e);   // the daily read corrects it
        }
    }

    // ---- helpers -----------------------------------------------------------------------------------------------------

    /** a pending or registered purchase of the domain anywhere (the platform account can hold a name once) */
    private function taken(string $domain): bool
    {
        return Tenancy::withoutTenancy(fn () => DomainPurchase::anyInstitution()->where('domain', $domain)->whereIn('status', ['pending', 'registered'])->exists());
    }

    /** one wallet ledger row; the institution row is already locked */
    private function move(Institution $locked, string $type, int $paisa, string $reference, ?int $by): int
    {
        $balance = Money::toPaisa((string) $locked->sms_balance) + $paisa;
        $locked->forceFill(['sms_balance' => Money::format($balance)])->save();
        return SmsCreditTransaction::create(['institution_id' => $locked->id, 'type' => $type, 'amount' => Money::format($paisa),
            'balance_after' => Money::format($balance), 'reference' => $reference, 'created_by' => $by])->id;
    }

    private function tellAdmins(DomainPurchase $p, string $title, string $body): void
    {
        foreach (User::where('institution_id', $p->institution_id)->where('role', 'admin')->where('is_active', true)->get() as $u) {
            $u->notify(new GeneralNotification($title, $body, 'domain_purchase', ['domain_purchase_id' => $p->id]));
        }
    }

    private function tellPlatform(string $title, string $body, DomainPurchase $p): void
    {
        foreach (User::platform()->where('role', 'super_admin')->where('is_active', true)->get() as $u) {
            $u->notify(new GeneralNotification($title, $body, 'domain_purchase', ['domain_purchase_id' => $p->id, 'institution_id' => $p->institution_id]));
        }
    }

    private static function isUsd(?string $v): bool
    {
        return $v !== null && (bool) preg_match('/^\d{1,6}(\.\d+)?$/', $v);
    }

    /** dollars as cents, any third decimal rounded up (never below Cloudflare's price) */
    private static function cents(string $usd): int
    {
        [$whole, $frac] = array_pad(explode('.', $usd, 2), 2, '');
        $c = (int) $whole * 100 + (int) str_pad(substr($frac, 0, 2), 2, '0');
        return $c + (trim(substr($frac, 2), '0') !== '' ? 1 : 0);
    }

    private static function usd(string $usd): string
    {
        $c = self::cents($usd);
        return intdiv($c, 100) . '.' . str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
    }

    /** taka per dollar with four decimals as an integer */
    private static function rate4(string $rate): int
    {
        [$whole, $frac] = array_pad(explode('.', $rate, 2), 2, '');
        return (int) $whole * 10000 + (int) str_pad(substr($frac, 0, 4), 4, '0');
    }
}
