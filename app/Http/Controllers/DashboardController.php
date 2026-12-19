<?php

namespace App\Http\Controllers;

use App\Models\Check;
use App\Models\Incident;
use App\Services\StatusSummary;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(StatusSummary $summary): View
    {
        return view('dashboard', [
            'summary' => $summary->make(),
            'incidents' => Incident::query()
                ->with('monitor')
                ->orderByDesc('started_at')
                ->limit(12)
                ->get(),
            'recentChecks' => Check::query()
                ->with('monitor')
                ->orderByDesc('checked_at')
                ->limit(20)
                ->get(),
        ]);
    }
}
