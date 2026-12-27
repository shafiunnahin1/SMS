<?php

namespace App\Services\Wallet;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, Institution, PlatformSetting, SmsCreditTransaction, User, WalletRechargeRequest};
use App\Notifications\GeneralNotification;
use App\Support\{Money, Tenancy};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// D218 WAL.1 (the central wallet, manual top-up): the wallet's owner files what they sent and where, with the receipt; a Super
// Admin approves - the wallet is credited ONCE (ledger row `purchase`, reference `manual:{id}`) - or rejects with a reason.
// The same method + transaction reference cannot be claimed twice anywhere on the platform while pending or approved.
class WalletRechargeService
{
    public const MIN = '1.00';
    public const MAX = '500000.00';

    /** $forUser: null = the institution's wallet; a user id = that student's wallet (D218 (5), WAL.3).
     *  D263: a Bangla QR request may leave out the amount and the reference when the receipt is attached (the controller checks
     *  which of the two forms was given); every other request carries amount, reference and receipt as before. */
    public function file(User $by, array $d, ?UploadedFile $receipt, ?int $forUser = null): WalletRechargeRequest
    {
        $amount = ($d['amount'] ?? null) === null || $d['amount'] === '' ? null : Money::toPaisa((string) $d['amount']);
        if ($amount !== null) $this->checkRange($amount);
        $ref = ($d['trx_reference'] ?? null) === null || $d['trx_reference'] === '' ? null : $this->normalRef($d['trx_reference']);
        return DB::transaction(function () use ($by, $d, $amount, $ref, $receipt, $forUser) {
            Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->first();
            if ($ref !== null && $this->claimed($d['method'], $ref)) throw new BusinessException('this reference is already filed', 'wallet_reference_used', 422);
            $r = WalletRechargeRequest::create(['user_id' => $forUser, 'amount' => $amount === null ? null : Money::format($amount), 'method' => $d['method'], 'trx_reference' => $ref,
                'payer_account' => ($d['payer_account'] ?? null) ?: null, 'note' => $d['note'] ?? null, 'status' => 'pending', 'requested_by' => $by->id]);
            if ($receipt) {
                $path = $receipt->storeAs('institutions/' . Tenancy::current()->id . '/wallet-receipts', $r->id . '-' . Str::uuid() . '.' . $receipt->extension(), 'private');
                if (!$path) throw new BusinessException('the file could not be saved', 'upload_failed', 422);
                $r->update(['receipt_path' => $path]);
            }
            AuditLog::record('wallet.recharge_requested', $r, ['method' => $r->method]);
            \App\Jobs\SendWalletRequestSmsJob::dispatch((int) $r->institution_id, (int) $r->id)->afterCommit();   // D380 (5)
            return $r;
        });
    }

    private function checkRange(int $paisa): void
    {
        if ($paisa < Money::toPaisa(self::MIN) || $paisa > Money::toPaisa(self::MAX)) throw new BusinessException('amount out of range', 'wallet_amount_range', 422, ['min' => self::MIN, 'max' => self::MAX]);
    }

    /** an uppercase reference without spaces, so "abc 123" and "ABC123" are the same claim */
    public function normalRef(string $ref): string
    {
        return strtoupper(preg_replace('/\s+/', '', $ref));
    }

    /** across every institution: a transaction reference belongs to one payment only */
    public function claimed(string $method, string $ref): bool
    {
        return Tenancy::withoutTenancy(fn () => WalletRechargeRequest::where('method', $method)->where('trx_reference', $ref)->whereIn('status', ['pending', 'approved'])->exists());   // a reference is unique platform-wide
    }

    /** Super Admin (central host): inside the request's own institution */
    /** D263: $amount is the Super Admin's amount for a request filed without one (required then, refused otherwise) */
    public function decide(int $id, User $superAdmin, bool $approve, ?string $note, ?string $amount = null): WalletRechargeRequest
    {
        $institutionId = Tenancy::withoutTenancy(fn () => WalletRechargeRequest::whereKey($id)->value('institution_id')) ?? abort(404);   // which institution the request belongs to
        return Tenancy::as(Institution::findOrFail($institutionId), fn (Institution $i) => DB::transaction(function () use ($id, $superAdmin, $approve, $note, $i, $amount) {
            $locked = Institution::whereKey($i->id)->lockForUpdate()->first();
            $r = WalletRechargeRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($r->status !== 'pending') throw new BusinessException('already decided', 'wallet_request_decided', 422);
            if ($approve && $amount !== null && $r->amount !== null) throw new BusinessException('the request already has an amount', 'wallet_amount_set', 422);
            if ($approve && $amount === null && $r->amount === null) throw new BusinessException('enter the amount from the receipt', 'wallet_amount_required', 422);
            if ($approve && $amount !== null) {
                $this->checkRange(Money::toPaisa($amount));
                $r->update(['amount' => Money::format(Money::toPaisa($amount))]);
            }
            $r->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $superAdmin->id, 'decided_at' => now(), 'decision_note' => $note]);
            if ($approve && $r->user_id !== null) {   // D218 WAL.3: a student's wallet
                app(StudentWalletService::class)->move(User::findOrFail($r->user_id), 'recharge', Money::toPaisa($r->amount), 'manual:' . $r->id, $superAdmin->id);
            } elseif ($approve) {
                $balance = Money::toPaisa((string) $locked->sms_balance) + Money::toPaisa($r->amount);
                $locked->forceFill(['sms_balance' => Money::format($balance)])->save();
                SmsCreditTransaction::create(['type' => 'purchase', 'amount' => $r->amount, 'balance_after' => Money::format($balance), 'reference' => 'manual:' . $r->id, 'created_by' => $superAdmin->id]);
                app(\App\Services\ExpenseService::class)->recordWalletRecharge($r->method, (string) $r->amount, 'manual:' . $r->id, $r->requested_by);   // D380
            }
            AuditLog::create(['institution_id' => $i->id, 'user_id' => $superAdmin->id, 'action' => $approve ? 'wallet.recharge_approved' : 'wallet.recharge_rejected',
                'model' => 'WalletRechargeRequest', 'model_id' => $r->id, 'new_data' => ['method' => $r->method], 'ip_address' => request()->ip()]);
            $to = User::whereKey($r->requested_by)->first();
            $to?->notify(new GeneralNotification(__($approve ? 'wallet.approved_title' : 'wallet.rejected_title'),
                __($approve ? 'wallet.approved_body' : 'wallet.rejected_body', ['amount' => $r->amount ?? '-', 'reason' => $note ?? '-']), 'wallet_recharge', ['request_id' => $r->id]));
            return $r->refresh();
        }));
    }

    /** D263 WQR.1: platform setting holding the Super Admin's Bangla QR image (private disk; null = none) */
    public const QR_KEY = 'wallet_bangla_qr_path';

    /** D263 WQR.1: PNG / JPEG / WebP only, decoded and re-encoded as PNG so no metadata or appended payload is kept; the old file is removed */
    public function storeQr(UploadedFile $file, User $by): void
    {
        $path = $this->savePng($file, 'platform/wallet/bangla-qr-');
        $old = PlatformSetting::read(self::QR_KEY);
        PlatformSetting::write(self::QR_KEY, $path, $by->id);
        if ($old) Storage::disk('private')->delete($old);
        AuditLog::create(['institution_id' => null, 'user_id' => $by->id, 'action' => 'wallet.bangla_qr_set', 'model' => 'PlatformSetting', 'model_id' => null, 'new_data' => ['set' => true], 'ip_address' => request()->ip()]);
    }

    /** the pixels decoded and re-encoded as PNG (no metadata, no appended payload), saved under a server UUID name on the private disk */
    private function savePng(UploadedFile $file, string $prefix): string
    {
        $image = @imagecreatefromstring($file->get());
        if (!$image) throw ValidationException::withMessages(['qr' => __('validation.image', ['attribute' => 'qr'])]);
        imagealphablending($image, false); imagesavealpha($image, true);
        ob_start();
        try { $ok = imagepng($image, null, 6); $bytes = ob_get_contents(); } finally { ob_end_clean(); imagedestroy($image); }
        if (!$ok || !is_string($bytes)) throw ValidationException::withMessages(['qr' => __('validation.image', ['attribute' => 'qr'])]);
        $path = $prefix . Str::uuid() . '.png';
        if (!Storage::disk('private')->put($path, $bytes)) throw new \RuntimeException('QR storage unavailable');
        return $path;
    }

    /** D264 WQR.3: platform setting with each method's account, label and QR path (JSON keyed by method); bangla_qr's QR stays under QR_KEY */
    public const CHANNELS_KEY = 'wallet_payment_channels';

    /** an unknown method is not a resource (404), checked after the route's role check */
    private function knownMethod(string $method): void
    {
        abort_unless(in_array($method, WalletRechargeRequest::INSTITUTION_METHODS, true), 404);
    }

    private function channelData(): array
    {
        $c = PlatformSetting::read(self::CHANNELS_KEY, []);
        return is_array($c) ? $c : [];
    }

    private function channelQrPath(string $method): ?string
    {
        return $method === WalletRechargeRequest::BANGLA_QR ? PlatformSetting::read(self::QR_KEY) : ($this->channelData()[$method]['qr_path'] ?? null);
    }

    public function hasChannelQr(string $method): bool
    {
        $this->knownMethod($method);
        $path = $this->channelQrPath($method);
        return $path && Storage::disk('private')->exists($path);
    }

    /** every institution method (Super Admin), or only those with a number or a QR (the institution's wallet page) */
    public function channels(bool $configuredOnly): array
    {
        $data = $this->channelData();
        $out = [];
        foreach (WalletRechargeRequest::INSTITUTION_METHODS as $m) {
            $row = ['method' => $m, 'account' => $data[$m]['account'] ?? null, 'label' => $data[$m]['label'] ?? null, 'has_qr' => $this->hasChannelQr($m)];
            if (!$configuredOnly || $row['account'] || $row['has_qr']) $out[] = $row;
        }
        return $out;
    }

    public function setChannel(string $method, ?string $account, ?string $label, User $by): void
    {
        $this->knownMethod($method);
        $data = $this->channelData();
        $data[$method] = ['account' => $account ?: null, 'label' => $label ?: null, 'qr_path' => $data[$method]['qr_path'] ?? null];
        PlatformSetting::write(self::CHANNELS_KEY, $data, $by->id);
        AuditLog::create(['institution_id' => null, 'user_id' => $by->id, 'action' => 'wallet.channel_set', 'model' => 'PlatformSetting', 'model_id' => null, 'new_data' => ['method' => $method], 'ip_address' => request()->ip()]);
    }

    public function storeChannelQr(string $method, UploadedFile $file, User $by): void
    {
        $this->knownMethod($method);
        if ($method === WalletRechargeRequest::BANGLA_QR) { $this->storeQr($file, $by); return; }
        $path = $this->savePng($file, 'platform/wallet/' . $method . '-qr-');
        $data = $this->channelData();
        $old = $data[$method]['qr_path'] ?? null;
        $data[$method] = ['account' => $data[$method]['account'] ?? null, 'label' => $data[$method]['label'] ?? null, 'qr_path' => $path];
        PlatformSetting::write(self::CHANNELS_KEY, $data, $by->id);
        if ($old) Storage::disk('private')->delete($old);
        AuditLog::create(['institution_id' => null, 'user_id' => $by->id, 'action' => 'wallet.channel_qr_set', 'model' => 'PlatformSetting', 'model_id' => null, 'new_data' => ['method' => $method, 'set' => true], 'ip_address' => request()->ip()]);
    }

    public function deleteChannelQr(string $method, User $by): void
    {
        $this->knownMethod($method);
        if ($method === WalletRechargeRequest::BANGLA_QR) { $this->deleteQr($by); return; }
        $data = $this->channelData();
        $old = $data[$method]['qr_path'] ?? null;
        if (isset($data[$method])) $data[$method]['qr_path'] = null;
        PlatformSetting::write(self::CHANNELS_KEY, $data, $by->id);
        if ($old) Storage::disk('private')->delete($old);
        AuditLog::create(['institution_id' => null, 'user_id' => $by->id, 'action' => 'wallet.channel_qr_set', 'model' => 'PlatformSetting', 'model_id' => null, 'new_data' => ['method' => $method, 'set' => false], 'ip_address' => request()->ip()]);
    }

    public function channelQr(string $method)
    {
        abort_unless($this->hasChannelQr($method), 404);
        return Storage::disk('private')->response($this->channelQrPath($method), $method . '-qr.png', ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function deleteQr(User $by): void
    {
        $old = PlatformSetting::read(self::QR_KEY);
        PlatformSetting::write(self::QR_KEY, null, $by->id);
        if ($old) Storage::disk('private')->delete($old);
        AuditLog::create(['institution_id' => null, 'user_id' => $by->id, 'action' => 'wallet.bangla_qr_set', 'model' => 'PlatformSetting', 'model_id' => null, 'new_data' => ['set' => false], 'ip_address' => request()->ip()]);
    }

    public function hasQr(): bool
    {
        $path = PlatformSetting::read(self::QR_KEY);
        return $path && Storage::disk('private')->exists($path);
    }

    public function qr()
    {
        abort_unless($this->hasQr(), 404);
        return Storage::disk('private')->response(PlatformSetting::read(self::QR_KEY), 'bangla-qr.png', ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function receipt(WalletRechargeRequest $r)
    {
        abort_unless($r->receipt_path && Storage::disk('private')->exists($r->receipt_path), 404);
        return Storage::disk('private')->response($r->receipt_path, 'receipt-' . $r->id . '.' . pathinfo($r->receipt_path, PATHINFO_EXTENSION));
    }
}
