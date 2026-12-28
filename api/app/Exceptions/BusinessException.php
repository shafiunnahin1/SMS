<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\{Lang, Log};

// A business rule refused the request (holiday date, student not enrolled, SMS credit exhausted ...).
// Rendered in the standard error envelope with a stable code (docs/API-ERRORS.md).
class BusinessException extends \RuntimeException
{
    /** $message is the developer's fallback; the user sees __("errors.{code}", $params) in the request's language */
    public function __construct(string $message, public readonly string $errorCode, public readonly int $status = 422, public readonly array $params = [])
    {
        parent::__construct($message);
    }

    /**
     * A refusal of what the user asked (4xx) is no error of the server: one INFO line with the code and the place, never the message (G9).
     * A 5xx (a gateway that is not set up, a file that was not kept) goes on to the normal ERROR (false = Laravel's own report).
     */
    public function report(): bool
    {
        if ($this->status >= 500) return false;
        Log::info('business rule refused the request', ['code' => $this->errorCode, 'status' => $this->status, 'where' => basename($this->getFile()) . ':' . $this->getLine()]);
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'error' => $this->errorCode, 'message' => Lang::has("errors.{$this->errorCode}") ? __("errors.{$this->errorCode}", $this->params) : $this->getMessage()], $this->status);
    }
}
