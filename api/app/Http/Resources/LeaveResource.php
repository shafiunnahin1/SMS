<?php
namespace App\Http\Resources;
use Illuminate\Http\Resources\Json\JsonResource;
class LeaveResource extends JsonResource
{
    public function toArray($request): array
    {
        return $this->resource->only(['id','user_id','staff_id','leave_type_id','from_date','to_date','total_days','reason','leave_address','status','approved_by'])
            + ['name'=>$this->staff?->name ?? $this->user?->name,'leave_type'=>$this->type?->name] + ($this->printable === null ? [] : ['printable'=>$this->printable]);
    }
}
