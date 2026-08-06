<?php

use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\ClubInviteCodePrintController;
use App\Http\Controllers\ClubPrintQrController;
use App\Http\Controllers\PresenceHeartbeatController;
use App\Http\Middleware\EnsureStaffConsoleAccess;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\PendingAccess;
use App\Livewire\Clubs\ClubIndex;
use App\Livewire\Clubs\ClubShow;
use App\Livewire\Display\WallDashboard;
use App\Livewire\Registrations\MyRegistration;
use App\Livewire\Rounds\WaitingRoom;
use App\Livewire\Staff\AcademicYears as StaffAcademicYears;
use App\Livewire\Staff\AuditLogs as StaffAuditLogs;
use App\Livewire\Staff\ClubInviteCodes as StaffClubInviteCodes;
use App\Livewire\Staff\ClubInviteCodesIndex as StaffClubInviteCodesIndex;
use App\Livewire\Staff\ClubMembers as StaffClubMembers;
use App\Livewire\Staff\ClubRosterIndex as StaffClubRosterIndex;
use App\Livewire\Staff\Dashboard as StaffDashboard;
use App\Livewire\Staff\Monitor as StaffMonitor;
use App\Livewire\Staff\Rounds as StaffRounds;
use App\Livewire\Staff\StudentDirectorySettings as StaffStudentDirectorySettings;
use App\Livewire\Staff\Students as StaffStudents;
use App\Livewire\Staff\Users as StaffUsers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/clubs');

Route::get('/login', Login::class)->name('login')->middleware('guest');

Route::get('/auth/sso/redirect', [SsoController::class, 'redirect'])
    ->name('auth.sso.redirect')
    ->middleware('guest');

Route::get('/auth/sso/callback', [SsoController::class, 'callback'])
    ->name('auth.sso.callback')
    ->middleware('guest');

Route::get('/auth/pending', PendingAccess::class)
    ->name('auth.pending')
    ->middleware('auth');

Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('clubs.index');
})->name('logout')->middleware('auth');

Route::post('/presence/heartbeat', PresenceHeartbeatController::class)
    ->name('presence.heartbeat');

Route::get('/clubs', ClubIndex::class)->name('clubs.index');
Route::get('/clubs/{club:slug}', ClubShow::class)->name('clubs.show');

Route::get('/clubs/{club:slug}/print-qr', ClubPrintQrController::class)
    ->name('clubs.print-qr')
    ->middleware('auth');

Route::get('/waiting-room', WaitingRoom::class)
    ->name('waiting-room')
    ->middleware('auth');

Route::get('/my-registration', MyRegistration::class)
    ->name('my-registration');

Route::get('/wall', WallDashboard::class)->name('wall.show');

Route::middleware(['auth', EnsureStaffConsoleAccess::class])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/', StaffDashboard::class)->name('dashboard');
    Route::get('/monitor', StaffMonitor::class)->name('monitor');
    Route::get('/rounds', StaffRounds::class)->name('rounds');
    Route::get('/years', StaffAcademicYears::class)->name('years');
    Route::redirect('/metrics', '/staff')->name('metrics');
    Route::get('/roster', StaffClubRosterIndex::class)->name('roster');
    Route::get('/clubs/{club:slug}/members', StaffClubMembers::class)->name('club-members');
    Route::get('/invite-codes', StaffClubInviteCodesIndex::class)->name('invite-codes');
    Route::get('/clubs/{club:slug}/invite-codes', StaffClubInviteCodes::class)->name('club-invite-codes');
    Route::get('/clubs/{club:slug}/invite-codes/print', ClubInviteCodePrintController::class)->name('club-invite-codes.print');
    Route::get('/students', StaffStudents::class)->name('students');
    Route::get('/audit', StaffAuditLogs::class)->name('audit');
    Route::get('/users', StaffUsers::class)->name('users');
    Route::get('/system/student-directory', StaffStudentDirectorySettings::class)->name('system.student-directory');
});
