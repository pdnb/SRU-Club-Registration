<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\ClubInviteCode;
use App\Services\Clubs\ClubQrCodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClubInviteCodePrintController extends Controller
{
    public const PER_PAGE = 20;

    public function __invoke(Request $request, Club $club, ClubQrCodeService $qr): Response|RedirectResponse|StreamedResponse
    {
        abort_if($club->trashed(), 404);

        $user = $request->user();
        abort_unless($user && $user->canManageClubInviteCodes($club), 403);

        $club->load(['round']);

        $codes = ClubInviteCode::query()
            ->where('club_id', $club->id)
            ->where('status', ClubInviteCode::STATUS_UNUSED)
            ->orderBy('id')
            ->get();

        if ($codes->isEmpty()) {
            return redirect()
                ->route('staff.club-invite-codes', $club)
                ->with('invite_codes_flash_code', 'EMPTY')
                ->with('invite_codes_flash', 'ยังไม่มีรหัสว่างให้พิมพ์ — สร้างรหัสก่อนแล้วดาวน์โหลดใหม่');
        }

        $deepLink = route('clubs.show', $club, absolute: true);

        $fontCache = storage_path('fonts');
        if (! is_dir($fontCache)) {
            mkdir($fontCache, 0755, true);
        }

        $pdf = Pdf::loadView('clubs.print-invite-codes', [
            'club' => $club,
            'pages' => $codes->chunk(self::PER_PAGE),
            'deepLink' => $deepLink,
            'qrDataUri' => $qr->dataUri($deepLink, 140),
            'fontPath' => resource_path('fonts/NotoSansThai-Regular.ttf'),
        ])
            ->setPaper('a4', 'portrait')
            ->setOption('chroot', base_path())
            ->setOption('fontDir', $fontCache)
            ->setOption('fontCache', $fontCache);

        return $pdf->download('invite-codes-'.$club->slug.'.pdf');
    }
}
