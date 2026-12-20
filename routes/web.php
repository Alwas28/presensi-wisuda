<?php

use App\Http\Controllers\Api\V1\CheckInController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\ScannerController;
use App\Http\Controllers\SpreadsheetController;
use App\Livewire\Admin\AuditLogs;
use App\Livewire\Admin\EventTypes;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Users;
use App\Livewire\Dashboard;
use App\Livewire\Events\EventDashboard;
use App\Livewire\Events\EventForm;
use App\Livewire\Events\EventIndex;
use App\Livewire\Events\EventSettings;
use App\Livewire\Guests\GuestImport;
use App\Livewire\Guests\GuestIndex;
use App\Livewire\Invitations\InvitationShow;
use App\Livewire\Reports\AttendanceReport;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::get('/i/{token}', [InvitationController::class, 'public'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:public-invitation')
    ->name('invitations.public');
Route::get('/i/{token}/pdf', [InvitationController::class, 'publicPdf'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:public-invitation')
    ->name('invitations.public.pdf');

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

    Route::livewire('/', Dashboard::class)->name('dashboard');

    Route::livewire('/events', EventIndex::class)->name('events.index');
    Route::livewire('/events/create', EventForm::class)->name('events.create');
    Route::livewire('/events/{event}', EventDashboard::class)->name('events.show');
    Route::livewire('/events/{event}/edit', EventForm::class)->name('events.edit');
    Route::livewire('/events/{event}/settings', EventSettings::class)->name('events.settings');
    Route::livewire('/events/{event}/guests', GuestIndex::class)->name('events.guests');
    Route::livewire('/events/{event}/guests/import', GuestImport::class)->name('events.guests.import');
    Route::get('/events/{event}/guests/template', [SpreadsheetController::class, 'guestTemplate'])->name('events.guests.template');
    Route::get('/events/{event}/invitations/print', [InvitationController::class, 'print'])->name('events.invitations.print');
    Route::get('/events/{event}/invitations/labels', [InvitationController::class, 'labels'])->name('events.invitations.labels');
    Route::livewire('/events/{event}/invitations/{invitation}', InvitationShow::class)->name('events.invitations.show');
    Route::get('/events/{event}/invitations/{invitation}/qr.{format}', [InvitationController::class, 'qr'])
        ->whereIn('format', ['png', 'svg'])
        ->name('events.invitations.qr');
    Route::livewire('/events/{event}/reports', AttendanceReport::class)->name('events.reports');
    Route::get('/events/{event}/reports/export', [SpreadsheetController::class, 'attendanceReport'])->name('events.reports.export');

    Route::get('/stiker-qr', [InvitationController::class, 'labelsIndex'])->name('labels.index');

    Route::get('/scanner', [ScannerController::class, 'index'])->name('scanner.index');
    Route::get('/scanner/{event}', [ScannerController::class, 'show'])->name('scanner.show');

    Route::prefix('api/v1')->name('api.')->group(function (): void {
        Route::post('/check-ins/scan', [CheckInController::class, 'scan'])->middleware('throttle:scan')->name('check-ins.scan');
        Route::get('/events/{event}/invitations/search', [CheckInController::class, 'search'])->middleware('throttle:scan')->name('invitations.search');
        Route::get('/events/{event}/scans/recent', [CheckInController::class, 'recent'])->name('scans.recent');
    });

    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::livewire('/users', Users::class)->name('users');
        Route::livewire('/event-types', EventTypes::class)->name('event-types');
        Route::livewire('/settings', Settings::class)->name('settings');
        Route::livewire('/audit-logs', AuditLogs::class)->name('audit-logs');
    });
});
