<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Services\Academic\YearService;

// D300 (1) AY.1: academic years for the class / section screens (everyone who sees sections); the principal adds the next year.
class YearController extends Controller
{
    public function __construct(private YearService $years) {}

    /** GET /academic/years */
    public function index()
    {
        return response()->json(['success' => true, 'data' => $this->years->list()]);
    }

    /** POST /academic/years/next */
    public function next()
    {
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->years->row($this->years->createNext())], 201);
    }
}
