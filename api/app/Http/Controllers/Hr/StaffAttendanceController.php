<?php
namespace App\Http\Controllers\Hr;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\{HrQueryRequest,StaffAttendanceRequest};
use App\Http\Resources\StaffAttendanceResource;
use App\Models\StaffAttendance;
use App\Services\Hr\{AttendanceSummary,StaffAttendanceService};

class StaffAttendanceController extends Controller
{
    public function index(HrQueryRequest $request,AttendanceSummary $summary)
    {
        $data=$request->validated();
        if(isset($data['id'],$data['month'])) return response()->json(['success'=>true,'data'=>$summary->forPayee('staff',(int)$data['id'],$data['month'])]);
        $query=StaffAttendance::query();
        if(isset($data['date'])) $query->where('date',$data['date']);
        if(isset($data['id'])) $query->where('staff_id',$data['id']);
        if(isset($data['month'])) {
            $start=\Carbon\CarbonImmutable::createFromFormat('!Y-m',$data['month']);
            $query->whereBetween('date',[$start->toDateString(),$start->endOfMonth()->toDateString()]);
        }
        return StaffAttendanceResource::collection($query->orderByDesc('date')->orderBy('id')->paginate($data['per_page']??25))->additional(['success'=>true]);
    }
    public function store(StaffAttendanceRequest $request,StaffAttendanceService $service)
    {
        return response()->json(['success'=>true,'data'=>['saved'=>$service->save('staff',$request->validated())]]);
    }
    /** D383 (12) WIFI.6: a wrong entry is cancelled; no router or device fills the day again */
    public function cancel(\Illuminate\Http\Request $request,\App\Services\Hr\AttendanceRequestService $service)
    {
        $f=$request->validate(['staff_id'=>'required|integer|min:1','date'=>'required|date_format:Y-m-d','note'=>'nullable|string|max:255']);
        $service->cancelEntry($request->user(),'staff',(int)$f['staff_id'],$f['date'],$f['note']??null);
        return response()->json(['success'=>true,'message'=>__('messages.saved')]);
    }
}
