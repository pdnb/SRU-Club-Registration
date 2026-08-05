<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Services\Clubs\ClubQrCodeService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClubPrintQrController extends Controller
{
    public function __invoke(Request $request, Club $club, ClubQrCodeService $qr): View
    {
        abort_if($club->trashed(), 404);

        $user = $request->user();
        abort_unless($user && $user->canPrintClubQr($club), 403);

        $club->load(['media', 'round']);

        $deepLink = route('clubs.show', $club, absolute: true);
        // $logo = $club->media->firstWhere('type', 'image') ?? $club->media->first();
        $logo = null;

        return view('clubs.print-qr', [
            'club' => $club,
            'deepLink' => $deepLink,
            'qrSvg' => $qr->svg($deepLink),
            'logo' => $logo,
        ]);
    }
}
