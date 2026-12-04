<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\DashboardResource;
use App\Services\AdminDashboardService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, AdminDashboardService $dashboard): DashboardResource
    {
        $filters = $request->validate([
            'months' => ['sometimes', 'integer', 'min:1', 'max:12'],
        ]);

        return new DashboardResource($dashboard->build((int) ($filters['months'] ?? 6)));
    }
}
