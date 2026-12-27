<?php
namespace App\Services\Hr;

use App\Models\{AuditLog, LeaveApplication, StaffAttendance, StaffMember, Teacher, TeacherAttendance};
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffAttendanceService
{
    public function save(string $type, array $data): int
    {
        return DB::transaction(function () use ($type,$data) {
            Tenancy::current()->newQuery()->whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $parent=$type==='teacher'?Teacher::class:StaffMember::class;
            $model=$type==='teacher'?TeacherAttendance::class:StaffAttendance::class;
            foreach($data['records'] as $input) {
                if (empty($input[$type.'_id']) || isset($input[($type==='teacher'?'staff':'teacher').'_id'])) throw ValidationException::withMessages(['records'=>__('hr.invalid')]);
                $payee=$parent::findOrFail($input[$type.'_id']);
                $date=$data['date'];
                if ($payee->status==='inactive' || ($payee->joining_date && $date<$payee->joining_date->toDateString()) ||
                    ($payee->leaving_date && $date>$payee->leaving_date->toDateString())) throw ValidationException::withMessages(['date'=>__('hr.invalid')]);
                if ($input['status']==='leave') {
                    $allowed=false;
                    foreach(LeaveApplication::where('status','approved')->where($type==='teacher'?'user_id':'staff_id',$type==='teacher'?$payee->user_id:$payee->id)
                        ->where('from_date','<=',$date)->where('to_date','>=',$date)->get() as $leave) {
                        if(in_array($date,app(LeaveService::class)->snapshot($leave)['dates'],true)) $allowed=true;
                    }
                    if(!$allowed) throw ValidationException::withMessages(['records'=>__('hr.invalid')]);
                }
                $key=[$type.'_id'=>$payee->id,'date'=>$date];
                $row=$model::firstOrNew($key);
                $new=array_intersect_key($input,array_flip(['status','check_in','check_out','note']));
                $changed=!$row->exists;
                foreach(['status','check_in','check_out'] as $k) {
                    $was=$row->getRawOriginal($k); $now=$new[$k]??null;
                    if(array_key_exists($k,$new) && ($k==='status'?$was!==$now:substr((string)$was,0,5)!==substr((string)$now,0,5))) $changed=true;
                }
                if(($new['note']??null) && $new['note']!==$row->getRawOriginal('note')) $changed=true;
                // D383 WIFI.1: a whole list saved again does not take over a row the router or a device wrote and nobody touched
                if(!$changed && $row->marked_by===null) continue;
                if($changed && app(PayrollFreeze::class)->holds($type,$payee->id,$date)) throw ValidationException::withMessages(['date'=>__('errors.presence_payroll_closed')]);
                $row->fill($new+['marked_by'=>auth()->id()])->save();
                AuditLog::record('attendance.marked',$row);
                if($changed) app(\App\Services\Notifications\PresenceAnnouncer::class)->edited($payee,$date);
            }
            return count($data['records']);
        });
    }
}
