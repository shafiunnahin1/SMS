<?php

namespace App\Services\Push;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\{ConnectionException, Response};
use Illuminate\Support\Facades\{Cache, Http};

// D273 RM.5 (docs/modules/notifications.md P.2): one message to one phone or browser through FCM HTTP v1. The Google service account is a file on the
// server only (services.fcm.credentials, G17); its short-lived access token is kept in the cache until it runs out. Nothing here
// writes a log line: the caller logs the kind of event, the phone's row id and the result, never the push token or the text (D38, G9).
class FcmClient
{
    public const SENT = 'sent';
    public const GONE = 'gone';       // this phone's push token is dead: forget it
    public const RETRY = 'retry';     // Google is busy or not reachable: worth another try later
    public const FAILED = 'failed';   // refused for another reason: trying again changes nothing

    /** for a phone before Android 8, which has no channels; from Android 8 on the channel decides */
    private const LOUD = ['sound' => 'default', 'default_vibrate_timings' => true, 'notification_priority' => 'PRIORITY_HIGH'];

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** false until the owner has put the project id and the service-account file on the server: then nobody gets a push */
    public function configured(): bool
    {
        return filled(config('services.fcm.project_id')) && is_file((string) config('services.fcm.credentials'));
    }

    /** what a browser needs to ask Google for its push token (D378 WPUSH.2), all of it public; null = not set on this server */
    public function web(): ?array
    {
        $web = ['project_id' => config('services.fcm.project_id')] + (array) config('services.fcm.web');
        return $this->configured() && !in_array(false, array_map(filled(...), $web), true) ? $web : null;
    }

    /**
     * @param  array<string,string>  $data
     * @param  bool  $dataOnly  the app itself shows it (D383 (4)): Android hands it over at once, and adds no message of its own
     * @param  string|null  $link  only for a browser (D378 WPUSH.1): the full https address its message opens; null = a phone
     * @param  bool  $alerts  the app has the channel with sound and vibration (D386 (3)); an older one gets its message as before
     */
    public function send(string $pushToken, string $title, string $body, array $data, ?string $link = null, bool $dataOnly = false, bool $alerts = false): string
    {
        $tag = (string) ($data['notification_id'] ?? '');
        return $this->deliver([
            'token' => $pushToken,
            'data' => array_map('strval', $data),
        ] + ($dataOnly ? [] : ['notification' => ['title' => $title, 'body' => $body]]) + ($dataOnly ? ['android' => ['priority' => 'HIGH']] : ($link === null
            ? ['android' => ['notification' => ['channel_id' => $alerts ? 'ips_alerts' : 'ips_general', 'tag' => $tag] + ($alerts ? self::LOUD : [])]]
            : ['webpush' => ['notification' => ['tag' => $tag], 'fcm_options' => ['link' => $link]]])));
    }

    /** D386 (4) WAKE.1: data for the app itself, nothing is shown and nothing sounds; of several waiting ones the phone gets only the last */
    public function silent(string $pushToken, array $data, string $collapse): string
    {
        return $this->deliver(['token' => $pushToken, 'data' => array_map('strval', $data), 'android' => ['priority' => 'NORMAL', 'collapse_key' => $collapse]]);
    }

    private function deliver(array $message): string
    {
        try {
            $access = $this->accessToken();
            if (!is_string($access)) return $access === null ? self::RETRY : self::FAILED;
            $res = Http::withToken($access)->acceptJson()->timeout((int) config('services.fcm.timeout'))
                ->post('https://fcm.googleapis.com/v1/projects/' . config('services.fcm.project_id') . '/messages:send', ['message' => $message]);
        } catch (ConnectionException) {
            return self::RETRY;
        }
        if ($res->successful()) return self::SENT;
        if ($res->status() === 401) {
            Cache::forget($this->cacheKey());
            return self::RETRY;
        }
        $code = $this->errorCode($res);
        if ($code === 'UNREGISTERED' || ($code === 'INVALID_ARGUMENT' && $this->aboutTheToken($res))) return self::GONE;
        return $res->status() === 429 || $res->serverError() || in_array($code, ['UNAVAILABLE', 'INTERNAL', 'QUOTA_EXCEEDED'], true) ? self::RETRY : self::FAILED;
    }

    private function errorCode(Response $res): string
    {
        $fcm = collect((array) $res->json('error.details'))->pluck('errorCode')->filter()->first();
        return (string) ($fcm ?? $res->json('error.status'));
    }

    /** INVALID_ARGUMENT also means a mistake in the message itself; a healthy phone is not forgotten for that */
    private function aboutTheToken(Response $res): bool
    {
        $fields = collect((array) $res->json('error.details'))->pluck('fieldViolations')->filter()->collapse()->pluck('field')->filter();
        return $fields->isEmpty() || $fields->contains('message.token');
    }

    private function cacheKey(): string
    {
        return 'fcm:access:' . sha1((string) config('services.fcm.credentials'));
    }

    /** does Google accept the service account? null = no answer now; the kept token is not used, so a changed key is really asked about */
    public function signsIn(): ?bool
    {
        Cache::forget($this->cacheKey());
        try {
            $access = $this->accessToken();
        } catch (ConnectionException) {
            return null;
        }
        return $access === null ? null : is_string($access);
    }

    /** the OAuth access token; null = Google did not answer now, false = the service account is unusable */
    private function accessToken(): string|false|null
    {
        if ($kept = Cache::get($this->cacheKey())) return $kept;
        $account = json_decode((string) @file_get_contents((string) config('services.fcm.credentials')), true);
        if (empty($account['client_email']) || empty($account['private_key'])) return false;
        $now = time();
        try {
            $signed = JWT::encode(['iss' => $account['client_email'], 'scope' => self::SCOPE, 'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600],
                $account['private_key'], 'RS256');
        } catch (\Throwable) {
            return false;
        }
        $res = Http::asForm()->acceptJson()->timeout((int) config('services.fcm.timeout'))
            ->post(self::TOKEN_URL, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $signed]);
        $token = $res->json('access_token');
        if (!$res->successful() || !is_string($token)) return $res->serverError() || $res->status() === 429 ? null : false;
        $seconds = (int) $res->json('expires_in') - 120;
        if ($seconds > 0) Cache::put($this->cacheKey(), $token, $seconds);
        return $token;
    }
}
