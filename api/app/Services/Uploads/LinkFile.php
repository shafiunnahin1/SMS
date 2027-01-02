<?php

namespace App\Services\Uploads;

use GuzzleHttp\Psr7\{FnStream, Uri, UriResolver, Utils};
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * D394 (3) UPL.3: brings the file a link points to, for the person who pasted it. It is kept in memory only and never stored, and the
 * address is never logged. The address may lead anywhere, so every step (the link and each redirect) must be https on the usual port at a
 * name whose addresses are all public, and the connection goes to exactly the address that was checked.
 */
class LinkFile
{
    public const MAX_MB = 20;
    public const SECONDS = 30;
    private const REDIRECTS = 5;
    /** the types the upload places take; the place itself checks the file again when it is sent there */
    public const TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'heic' => 'image/heic', 'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'zip' => 'application/zip', 'json' => 'application/json',
        'csv' => 'text/csv', 'txt' => 'text/plain', 'toon' => 'text/plain'];

    /** @param  string[]  $types  keys of TYPES
     *  @return array{name: string, type: string, body: string} */
    public function fetch(string $url, array $types, int $maxMb): array
    {
        $max = min($maxMb, self::MAX_MB) * 1024 * 1024;
        $end = microtime(true) + self::SECONDS;
        $url = $this->direct(trim($url));
        for ($step = 0; $step <= self::REDIRECTS; $step++) {
            [$host, $ip] = $this->check($url);
            [$sink, $over] = $this->sink($max);
            $left = $end - microtime(true);
            if ($left <= 0) throw new LinkFileException('link_slow');
            try {
                $res = Http::withHeaders(['Accept' => '*/*', 'Accept-Encoding' => 'identity', 'User-Agent' => 'SN-LMS-file'])
                    ->timeout((int) ceil($left))->connectTimeout((int) min(10, ceil($left)))
                    ->withOptions(['allow_redirects' => false, 'proxy' => '', 'decode_content' => false, 'sink' => $sink, 'curl' => [
                        CURLOPT_RESOLVE => ["{$host}:443:{$ip}"], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_NOSIGNAL => true]])
                    ->get($url);
            } catch (ConnectionException) {                     // its message holds the address: not passed on, not logged
                throw new LinkFileException($over() ? 'link_too_big' : (microtime(true) >= $end - 0.5 ? 'link_slow' : 'link_unreachable'), ['max' => intdiv($max, 1048576)]);
            }
            if ($over() || (int) $res->header('Content-Length') > $max) throw new LinkFileException('link_too_big', ['max' => intdiv($max, 1048576)]);
            if (in_array($res->status(), [301, 302, 303, 307, 308], true) && $res->header('Location') !== '') {
                $url = $this->join($url, $res->header('Location'));
                if (parse_url($url, PHP_URL_HOST) === 'accounts.google.com') throw new LinkFileException('link_login');
                continue;
            }
            if (in_array($res->status(), [401, 403], true)) throw new LinkFileException('link_login');
            if (!$res->successful()) throw new LinkFileException('link_unreachable');
            $body = $res->body();
            if (strlen($body) > $max) throw new LinkFileException('link_too_big', ['max' => intdiv($max, 1048576)]);
            $name = $this->name($res->header('Content-Disposition'), $url);
            $kind = $this->kind($body, $name);
            if ($kind === null) throw new LinkFileException('link_not_file');
            if (!in_array($kind, $types, true)) throw new LinkFileException('link_type', ['types' => strtoupper(implode(', ', $types))]);
            $stem = trim(mb_substr(preg_replace('/[^\p{L}\p{M}\p{N} ._()-]+/u', '_', pathinfo($name, PATHINFO_FILENAME)) ?? '', 0, 80), ' .');
            return ['name' => ($stem === '' ? 'file' : $stem) . '.' . $kind, 'type' => self::TYPES[$kind], 'body' => $body];
        }
        throw new LinkFileException('link_unreachable');
    }

    /** a public Google Drive file: the link people copy opens a page, this one gives the file */
    private function direct(string $url): string
    {
        $p = parse_url($url) ?: [];
        if (!in_array(strtolower($p['host'] ?? ''), ['drive.google.com', 'docs.google.com'], true)) return $url;
        parse_str($p['query'] ?? '', $q);
        $id = preg_match('#^/file/(?:u/\d+/)?d/([\w-]+)#', $p['path'] ?? '', $m) ? $m[1] : (in_array($p['path'] ?? '', ['/open', '/uc'], true) ? ($q['id'] ?? null) : null);
        if (!is_string($id) || !preg_match('/^[\w-]+$/', $id)) return $url;
        return 'https://drive.usercontent.google.com/download?' . http_build_query(['id' => $id, 'export' => 'download', 'confirm' => 't']
            + (is_string($q['resourcekey'] ?? null) ? ['resourcekey' => $q['resourcekey']] : []));
    }

    /** @return array{0: string, 1: string} the host and the one address to connect to */
    private function check(string $url): array
    {
        $p = parse_url($url);
        if (!is_array($p) || strtolower($p['scheme'] ?? '') !== 'https') throw new LinkFileException('link_https');
        $host = strtolower($p['host'] ?? '');
        // a plain name only: no number address in any spelling, no user:password@, no other port
        if (isset($p['user']) || isset($p['pass']) || ($p['port'] ?? 443) !== 443 || strlen($host) > 253 || preg_match('/[\s\\\\\x00-\x1f\x7f]/', $url)
            || !preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]*[a-z0-9_])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $host)) throw new LinkFileException('link_not_allowed');
        $ips = $this->addresses($host);
        if ($ips === []) throw new LinkFileException('link_unreachable');
        foreach ($ips as $ip) if (!self::isPublic($ip)) throw new LinkFileException('link_not_allowed');
        return [$host, $ips[0]];
    }

    /** @return string[] IPv4 only: the connection is pinned to one of these */
    protected function addresses(string $host): array { return gethostbynamel($host . '.') ?: []; }

    public static function isPublic(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE)) return false;
        $n = ip2long($ip);
        // named here too, so it does not hang on what one PHP version counts as reserved
        foreach (['0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24',
            '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3'] as $net) {
            [$from, $bits] = explode('/', $net);
            if (($n >> (32 - $bits)) === (ip2long($from) >> (32 - $bits))) return false;
        }
        return true;
    }

    /** a stream in memory that stops taking bytes over the limit, which ends the transfer */
    private function sink(int $max): array
    {
        $memory = Utils::streamFor(fopen('php://memory', 'w+b'));
        $over = false;
        $sink = FnStream::decorate($memory, ['write' => function ($bytes) use ($memory, $max, &$over) {
            if ($memory->getSize() + strlen($bytes) > $max) { $over = true; return 0; }
            return $memory->write($bytes);
        }]);
        return [$sink, function () use (&$over) { return $over; }];
    }

    private function join(string $base, string $location): string
    {
        try {
            return (string) UriResolver::resolve(new Uri($base), new Uri($location));
        } catch (\InvalidArgumentException) {                    // its message holds the address too
            throw new LinkFileException('link_unreachable');
        }
    }

    private function name(string $disposition, string $url): string
    {
        if (preg_match("/filename\*=UTF-8''([^;]+)/i", $disposition, $m)) $name = rawurldecode($m[1]);
        elseif (preg_match('/filename="?([^";]+)"?/i', $disposition, $m)) $name = $m[1];
        else $name = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
        return mb_check_encoding($name, 'UTF-8') ? basename(str_replace('\\', '/', $name)) : 'file';
    }

    /** what the bytes are, not what the site says; null = a web page or something no place takes */
    private function kind(string $b, string $name): ?string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return match (true) {
            str_starts_with($b, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($b, "\x89PNG\r\n\x1A\n") => 'png',
            str_starts_with($b, 'GIF8') => 'gif',
            str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP' => 'webp',
            substr($b, 4, 4) === 'ftyp' && in_array(substr($b, 8, 4), ['heic', 'heix', 'heim', 'heis', 'hevc', 'mif1', 'msf1'], true) => 'heic',
            str_starts_with($b, '%PDF-') => 'pdf',
            str_starts_with($b, "PK\x03\x04") => str_contains($b, '[Content_Types].xml') && str_contains($b, 'xl/workbook') ? 'xlsx' : 'zip',
            in_array($ext, ['json', 'csv', 'txt', 'toon'], true) && $b !== '' && !str_contains($b, "\0") && mb_check_encoding($b, 'UTF-8') && !preg_match('/^\s*(?:\xEF\xBB\xBF)?\s*</', substr($b, 0, 300)) => $ext,
            default => null,
        };
    }
}
