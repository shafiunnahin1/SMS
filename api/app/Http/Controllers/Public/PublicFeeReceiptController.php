<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Fees\FeeController;
use App\Services\{FeeReceiptLinkService, PdfService};

// D324 FEE.4: GET /public/fee-receipts/{code} - the receipt behind a QR code, view only, without login, never indexed. An unknown code,
// another institution's code or a switched-off page is a 404 (nothing about the receipt is said).
class PublicFeeReceiptController extends Controller
{
    public function show(string $code, FeeReceiptLinkService $links, PdfService $pdf)
    {
        $no = $links->receiptNoFor($code);
        abort_if($no === null, 404);
        $fees = app(FeeController::class);
        $receipt = collect($fees->receiptData($no))->except(['id', 'collector'])->all();
        $receipt['student'] = collect($receipt['student'])->except('id')->all();
        return response()->json(['success' => true, 'data' => $receipt + ['institution' => $fees->receiptInstitution($pdf, $receipt)]])
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }
}
