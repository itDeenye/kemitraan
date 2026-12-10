<?php

namespace App\Http\Controllers\Api\V1\Admin\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\SiteAdministrator;
use App\Services\Dashboard\DashboardPopupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PopupController extends Controller
{
    public function __invoke(Request $request, DashboardPopupService $service): JsonResponse
    {
        $administrator = $request->user();
        abort_unless($administrator instanceof SiteAdministrator, 401);

        return response()->json([
            'success' => true, 'message' => 'Popup beranda admin berhasil dimuat.',
            'data' => $service->forAdmin((int) $administrator->getKey()),
        ])->header('Cache-Control', 'private, no-store');
    }
}
