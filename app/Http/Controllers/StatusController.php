<?php

namespace App\Http\Controllers;

use App\Services\StatusSummary;
use Illuminate\Http\JsonResponse;

class StatusController extends Controller
{
    public function __invoke(StatusSummary $summary): JsonResponse
    {
        return response()->json($summary->forApi());
    }
}
