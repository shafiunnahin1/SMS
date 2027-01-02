<?php

namespace App\Services\Tenancy;

// D270: the custom-hostname provider could not be reached or refused the call (no token on the server, network, 5xx, 4xx).
// The message is safe to log: it never carries the token.
class CustomHostnameUnavailable extends \RuntimeException {}
