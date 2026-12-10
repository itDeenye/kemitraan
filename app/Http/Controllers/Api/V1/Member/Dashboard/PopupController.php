<?php

namespace App\Http\Controllers\Api\V1\Member\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\MemberAccount;
use App\Services\Dashboard\DashboardPopupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PopupController extends Controller
{
    public function __invoke(Request $request, DashboardPopupService $service): JsonResponse
    {
        $account = $request->user();
        abort_unless($account instanceof MemberAccount, 401);

        return response()->json([
            'success' => true, 'message' => 'Popup beranda mitra berhasil dimuat.',
            'data' => $service->forMember((int) $account->member_account_member_id, (int) $account->getKey()),
        ])->header('Cache-Control', 'private, no-store');
    }
}
