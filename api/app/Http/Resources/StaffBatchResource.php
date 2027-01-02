<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $mark = \App\Support\Examinees::mark($this->resource);   // D397: sent only for a section of an earlier year
        return ['id' => $this->id, 'name' => $this->name, ...($mark ? ['mark' => $mark] : []), 'status' => $this->status,
            'program' => $this->program ? ['id' => $this->program->id, 'name' => $this->program->name] : null];
    }
}
