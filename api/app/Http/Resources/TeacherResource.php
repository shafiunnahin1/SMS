<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

// Salary and allowances are payroll data (D33) - never in this resource
class TeacherResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id, 'user_id' => $this->user_id, 'name' => $this->user?->name, 'name_alt' => $this->user?->name_alt, 'phone' => $this->user?->phone, 'email' => $this->user?->email,
            'employee_id' => $this->employee_id, 'designation' => $this->designation, 'department' => $this->department,
            'joining_date' => $this->joining_date?->toDateString(), 'qualification' => $this->qualification, 'status' => $this->status,
            'show_public' => (bool) $this->show_public, 'public_bio' => $this->public_bio, 'gender' => $this->gender,   // D286 WEB.1
        ];
    }
}
