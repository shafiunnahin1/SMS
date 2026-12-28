<?php

namespace App\Services\Presence;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, Institution, MobileDevice, PresenceNetwork, User};
use App\Services\Auth\LastingLogin;
use App\Services\Notifications\PresenceAnnouncer;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// D383 (1), (3) WIFI.1: one attendance phone per person - the first is approved by itself, another one by the admin - and one phone never
// serves two people. An approved phone holds an attendance key that can do nothing but send that phone's events; only its hash is kept here.
class PresencePhones
{
    public function __construct(private PresencePeople $people, private PresenceAnnouncer $news, private PresenceSettings $settings) {}

    /** @return array{status: string, key?: string} the key is given only once and only to an approved phone */
    public function enroll(User $u, string $uuid, string $version, bool $agreed): array
    {
        if ($u->headOfficeId !== null || !$this->people->of($u)) throw new BusinessException('no teacher or staff record', 'presence_not_staff', 403);
        return DB::transaction(function () use ($u, $uuid, $version, $agreed) {
            User::inTenant()->whereKey($u->id)->lockForUpdate()->firstOrFail();   // two calls at once: only one phone is the first
            $phone = MobileDevice::firstOrCreate(['user_id' => $u->id, 'device_uuid' => $uuid], ['platform' => 'android', 'app_version' => $version, 'last_seen_at' => now()]);
            if ($phone->isRevoked()) throw new BusinessException('revoked', 'device_revoked', 409);
            if ($phone->platform !== 'android') throw new BusinessException('not an android phone', 'presence_phone_only', 422);
            if ($this->someoneElse($phone)) throw new BusinessException('the phone of another person', 'presence_phone_taken', 409);
            if ($phone->attendance_status === null) {
                if (!$agreed) throw new BusinessException('the person has not agreed', 'presence_consent_needed', 422);
                $first = !MobileDevice::where('user_id', $u->id)->whereNotNull('attendance_status')->exists();
                $phone->forceFill(['attendance_status' => $first ? 'approved' : 'pending', 'attendance_status_at' => now()]);
                AuditLog::record('consent.presence.acknowledged', $phone);
                AuditLog::record('presence.phone_registered', $phone, ['status' => $phone->attendance_status]);
                if (!$first) $this->news->phoneWaiting($phone, $u);
            }
            $key = null;
            if ($phone->attendance_status === 'approved') {
                $key = Str::random(64);
                $phone->forceFill(['attendance_key_hash' => self::hash($key), 'attendance_salt' => bin2hex(random_bytes(16)), 'attendance_seen_at' => now()]);
            }
            $phone->forceFill(['app_version' => $version])->save();
            return ['status' => $phone->attendance_status] + ($key ? ['key' => $key, 'salt' => $phone->attendance_salt, 'away_minutes' => (int) $this->settings->all()['away_minutes'], 'routers' => $this->routers($phone)] : []);
        });
    }

    /** the admin's word on a phone; an approved one takes the place of the person's earlier phone */
    public function decide(MobileDevice $phone, string $decision): MobileDevice
    {
        return DB::transaction(function () use ($phone, $decision) {
            User::inTenant()->whereKey($phone->user_id)->lockForUpdate()->first();
            $phone = MobileDevice::whereKey($phone->id)->lockForUpdate()->firstOrFail();
            $from = ['approve' => ['pending', 'refused', 'revoked', 'replaced'], 'refuse' => ['pending'], 'revoke' => ['approved']][$decision];
            if (!in_array($phone->attendance_status, $from, true)) throw new BusinessException('already decided', 'presence_already_decided', 409);
            $state = ['approve' => 'approved', 'refuse' => 'refused', 'revoke' => 'revoked'][$decision];
            if ($decision === 'approve') {
                if ($phone->isRevoked()) throw new BusinessException('revoked', 'device_revoked', 409);
                if ($this->someoneElse($phone)) throw new BusinessException('the phone of another person', 'presence_phone_taken', 409);
                $others = MobileDevice::where('user_id', $phone->user_id)->where('id', '!=', $phone->id)->where('attendance_status', 'approved');
                (clone $others)->where('platform', MobileDevice::WEB)->with('user')->get()->each(fn ($b) => LastingLogin::drop($b));   // D383 (7) WIFI.4: only the approved browser stays signed in
                (clone $others)->phones()->update(self::noKey());
                $others->update(['attendance_status' => 'replaced', 'attendance_status_at' => now(), 'attendance_decided_by' => auth()->id()]);
            }
            $phone->forceFill(['attendance_status' => $state, 'attendance_status_at' => now(), 'attendance_decided_by' => auth()->id()] + ($phone->isBrowser() ? [] : self::noKey()))->save();   // WIFI.3: a browser keeps its secret, which is worth nothing without the approval and the login
            if ($state === 'revoked') LastingLogin::drop($phone);
            match ($state) {
                'approved' => AuditLog::record('presence.phone_approved', $phone),
                'refused' => AuditLog::record('presence.phone_refused', $phone),
                'revoked' => AuditLog::record('presence.phone_revoked', $phone),
            };
            $this->news->phoneDecided($phone, $state);
            return $phone;
        });
    }

    /** the app gives its key back (somebody else signs in on the phone); the approval stays */
    public function forget(User $u, string $uuid): void
    {
        MobileDevice::where('user_id', $u->id)->phones()->where('device_uuid', $uuid)->update(self::noKey());
    }

    /** a changed password, role or a closed account; also from the central host, so the person's institution is bound here */
    public function voidKeys(User $u): void
    {
        $i = $u->institution_id ? Institution::find($u->institution_id) : null;
        if ($i) Tenancy::as($i, fn () => MobileDevice::where('user_id', $u->id)->phones()->whereNotNull('attendance_key_hash')->update(self::noKey()));
    }

    /** the phone behind an attendance key and its person, or null: the key is void for good */
    public function byKey(?string $key): ?array
    {
        $phone = $key ? MobileDevice::phones()->where('attendance_key_hash', self::hash($key))->first() : null;
        if (!$phone || $phone->isRevoked() || $phone->attendance_status !== 'approved') return null;
        $u = User::inTenant()->find($phone->user_id);
        return $u && $this->people->of($u) ? [$phone, $u] : null;
    }

    /** the saved routers as this phone may know them: a number and a hash only this phone can compare */
    public function routers(MobileDevice $phone): array
    {
        return PresenceNetwork::active()->orderBy('id')->get(['id', 'bssid'])->map(fn ($n) => ['id' => $n->id, 'hash' => hash_hmac('sha256', $n->bssid, (string) $phone->attendance_salt)])->all();
    }

    private function someoneElse(MobileDevice $phone): bool
    {
        return MobileDevice::anyInstitution()->where('device_uuid', $phone->device_uuid)->where('user_id', '!=', $phone->user_id)->where('attendance_status', 'approved')->whereNull('revoked_at')->exists();
    }

    public static function hash(string $key): string { return hash('sha256', $key); }

    private static function noKey(): array { return ['attendance_key_hash' => null, 'attendance_salt' => null]; }
}
