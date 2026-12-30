<?php
namespace App\Http\Controllers\Hr;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\{HrQueryRequest,LeaveRequest};
use App\Http\Resources\LeaveResource;
use App\Models\{LeaveApplication,LeaveType};
use App\Services\Hr\LeaveService;

class LeaveController extends Controller
{
    public function index(HrQueryRequest $request)
    {
        $data=$request->validated(); $query=LeaveApplication::forReviewers()->with(['user:id,name','staff:id,name','type:id,name']);
        foreach(['status','leave_type_id'] as $field) if(isset($data[$field])) $query->where($field,$data[$field]);
        if(isset($data['type'],$data['id'])) $query->where($data['type']==='teacher'?'user_id':'staff_id',$data['id']);
        if(isset($data['month'])) {
            $start=\Carbon\CarbonImmutable::createFromFormat('!Y-m',$data['month']);
            $query->where('from_date','<=',$start->endOfMonth()->toDateString())->where('to_date','>=',$start->toDateString());
        }
        return LeaveResource::collection($query->orderByDesc('id')->paginate($data['per_page']??25))->additional(['success'=>true]);
    }
    public function mine(HrQueryRequest $request)
    {
        return LeaveResource::collection(LeaveApplication::with(['user:id,name','staff:id,name','type:id,name'])->where('user_id',$request->user()->id)->orderByDesc('id')->paginate($request->integer('per_page',25)))
            ->additional(['success'=>true,'types'=>\App\Http\Resources\LeaveTypeResource::collection(LeaveType::orderBy('id')->get())]);   // the teacher's own page asks for one of these
    }
    public function store(LeaveRequest $request,LeaveService $service)
    {
        $data=$request->validated();
        if(!$request->boolean('approve')) return (new LeaveResource($service->create($data,$request->user())))->additional(['success'=>true])->response()->setStatusCode(201);
        $cover=app(\App\Services\Substitution\LeaveCoverService::class); $cover->gaps=[];
        $row=$service->enter($data,$request->user());   // D366 (8) LCR.2
        return (new LeaveResource($row))->additional(['success'=>true]+($cover->gaps?['cover_gaps'=>$cover->gaps]:[]))->response()->setStatusCode(201);
    }
    /** GET /hr/leaves/cover-plan - D366 (8) LCR.2: the periods a teacher's leave would leave open */
    public function coverPlan(\Illuminate\Http\Request $request,LeaveService $service,\App\Services\Hr\HrCalendar $calendar,\App\Services\Substitution\SlotReadService $reads)
    {
        $data=$request->validate(['user_id'=>'required|integer|min:1','from_date'=>'required|date_format:Y-m-d','to_date'=>'required|date_format:Y-m-d|after_or_equal:from_date']);
        if(\Carbon\Carbon::parse($data['from_date'])->diffInDays(\Carbon\Carbon::parse($data['to_date']))>92) throw \Illuminate\Validation\ValidationException::withMessages(['to_date'=>__('hr.invalid')]);
        return response()->json(['success'=>true,'data'=>['periods'=>$reads->plan($service->payee((int)$data['user_id'],null),$calendar->dates($data['from_date'],$data['to_date']))]]);
    }
    /** GET /hr/leaves/cover-plan/candidates - who is free for one of those periods */
    public function coverPlanCandidates(\Illuminate\Http\Request $request,LeaveService $service,\App\Services\Substitution\SlotReadService $reads)
    {
        $data=$request->validate(['user_id'=>'required|integer|min:1','routine_id'=>'required|integer|min:1','occurrence_date'=>'required|date_format:Y-m-d']);
        return response()->json(['success'=>true,'data'=>$reads->planCandidates($service->payee((int)$data['user_id'],null),(int)$data['routine_id'],$data['occurrence_date'])]);
    }
    public function apply(LeaveRequest $request,LeaveService $service)
    {
        $data=$request->validated();
        if(isset($data['staff_id']) || (isset($data['user_id']) && (int)$data['user_id']!==$request->user()->id)) abort(403);
        $data['user_id']=$request->user()->id;
        return (new LeaveResource($service->create($data,$request->user())))->additional(['success'=>true])->response()->setStatusCode(201);
    }
    /** PATCH /teacher/leave/{id}/submit - D366 (4) LCR.1: the applicant hands their own draft in */
    public function submit(\Illuminate\Http\Request $request,int $id,LeaveService $service)
    {
        return (new LeaveResource($service->submit($id,$request->user())))->additional(['success'=>true]);
    }
    public function transition(LeaveRequest $request,int $id,string $action,LeaveService $service)
    {
        app(\App\Services\Substitution\LeaveCoverService::class)->gaps=[];
        $row=$service->transition($id,$action,$request->validated(),$request->user());
        // D200 SUBL.3: an approval says which periods stayed without a substitute and why
        $gaps=app(\App\Services\Substitution\LeaveCoverService::class)->gaps;
        return (new LeaveResource($row))->additional(['success'=>true]+($action==='approve'&&$gaps?['cover_gaps'=>$gaps]:[]));
    }
    public function balance(HrQueryRequest $request,LeaveService $service)
    {
        $data=$request->validated();
        if(!isset($data['type'],$data['id'])) abort(422);
        $teacher=$data['type']==='teacher';
        $service->payee($teacher?(int)$data['id']:null,$teacher?null:(int)$data['id']);
        $year=(int)($data['year']??now()->year);
        return response()->json(['success'=>true,'data'=>LeaveType::orderBy('id')->get()->map(function($type) use($service,$data,$teacher,$year) {
            $used=$service->consumed($teacher?(int)$data['id']:null,$teacher?null:(int)$data['id'],$type->id,$year);
            return ['leave_type_id'=>$type->id,'year'=>$year,'allowed'=>$type->max_days_per_year,'used'=>$used,'remaining'=>max(0,$type->max_days_per_year-$used)];
        })]);
    }
}
