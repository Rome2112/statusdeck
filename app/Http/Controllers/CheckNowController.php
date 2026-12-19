<?php

namespace App\Http\Controllers;

use App\Services\StatusSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;

class CheckNowController extends Controller
{
    public function __invoke(StatusSummary $summary): JsonResponse
    {
        Artisan::call('statusdeck:check', ['--all' => true]);

        return response()->json($summary->forApi());
    }
}
