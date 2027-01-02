<?php

namespace App\Services\Tenancy;

// D270: the custom-hostname provider (Cloudflare for SaaS). One method per API call; every answer is normalised to
// ['id' => string, 'status' => string, 'ssl_status' => string, 'errors' => list<string>]. Failures throw
// CustomHostnameUnavailable; the caller never sees the provider's credentials.
interface CustomHostnames
{
    public function create(string $hostname): array;

    public function get(string $id): array;

    /** Removing an id the provider no longer has is not an error */
    public function delete(string $id): void;
}
