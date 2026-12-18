<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, DashboardService $dashboardService)
    {
        return Inertia::render('Dashboard', $dashboardService->getDashboardData(
            $request->only(['period', 'month_year', 'warehouse_id'])
        ));
    }
}
