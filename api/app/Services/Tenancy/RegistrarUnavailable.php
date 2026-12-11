<?php

namespace App\Services\Tenancy;

// D281: Cloudflare Registrar not configured, unreachable or refusing; the message never carries the token
class RegistrarUnavailable extends \RuntimeException {}
