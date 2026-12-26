<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;

// D281 CDM.3: 422 domain_not_available with the machine reason (docs/API-ERRORS.md), so the screen can say why
class DomainNotAvailable extends BusinessException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('domain not available', 'domain_not_available', 422, ['reason' => __("domains.reason.{$reason}")]);
    }

    public function render(): JsonResponse
    {
        $r = parent::render();
        return $r->setData($r->getData(true) + ['reason' => $this->reason]);
    }
}
