<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\SalarySetupRequest;
use App\Services\Hr\SalarySetupService;
use Illuminate\Http\{JsonResponse, Request};

// D400 (1) PRL.1: the first salary of many people on one page
class SalarySetupController extends Controller
{
    public function __construct(private SalarySetupService $setup) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->setup->index($request->user())]);
    }

    public function store(SalarySetupRequest $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->setup->propose($request->user(), $request->validated('rows'))]);
    }

    public function payMethods(SalarySetupRequest $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->setup->payMethods($request->user(), $request->validated('rows'))]);
    }

    public function approve(SalarySetupRequest $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->setup->decide($request->user(), 'approve', $request->validated('ids'))]);
    }

    public function cancel(SalarySetupRequest $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->setup->decide($request->user(), 'cancel', $request->validated('ids'))]);
    }
}
