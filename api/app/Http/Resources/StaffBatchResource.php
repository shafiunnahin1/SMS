<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $mark = \App\Support\Examinees::mark($this->resource);   // D397: sent only for a section of an earlier year
        if (!($mark['exam'] ?? null)) $mark = null;   // D401: the name below ends with its session already; the staff read only, so `name` is the one to show
        return ['id' => $this->id, 'name' => \App\Support\SectionName::short($this->resource) ?? $this->name, ...($mark ? ['mark' => $mark] : []), 'status' => $this->status,
            'program' => $this->program ? ['id' => $this->program->id, 'name' => $this->program->name] : null];
    }
}
