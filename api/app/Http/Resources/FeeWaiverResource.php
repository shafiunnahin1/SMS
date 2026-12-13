<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\FeeWaiver - D275 ADF.3 */
class FeeWaiverResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'student' => $this->whenLoaded('student', fn () => $this->student ? ['id' => $this->student->id, 'student_id' => $this->student->student_id, 'name' => $this->student->user?->name] : null),
            'fee_category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name, 'frequency' => $this->category->frequency] : null),
            'basis' => $this->waiver_percentage !== null ? 'percent' : 'amount',
            'value' => $this->waiver_percentage ?? $this->waiver_amount,
            'waiver_type' => $this->waiver_type,
            'period' => $this->period,
            'valid_from' => $this->valid_from?->toDateString(),
            'valid_until' => $this->valid_until?->toDateString(),
            'status' => $this->status,
            'running' => $this->status === 'approved' && $this->closed_at === null,
            'reason' => $this->reason,
            'rejection_reason' => $this->rejection_reason,
            'requested_by' => $this->requested_by,
            'approved_by' => $this->approved_by,
            'given_by' => $this->whenLoaded('giver', fn () => $this->giver ? ['id' => $this->giver->id, 'name' => $this->giver->name] : null),   // D317 (H)
            'approved_at' => $this->approved_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
