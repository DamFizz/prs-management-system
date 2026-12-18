<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Attendance\IncidentController;
use App\Http\Controllers\Attendance\LocationController;
use App\Http\Controllers\Attendance\MonitorController;
use App\Http\Controllers\Attendance\PunchCardController;
use App\Http\Controllers\Attendance\SessionController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasskeySetupController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Finance\CategoryController;
use App\Http\Controllers\Finance\FinanceController;
use App\Http\Controllers\Finance\RosterController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RegistrationCheckController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TelegramController;
use App\Http\Controllers\TentativeController;
use App\Http\Controllers\WebAuthn\WebAuthnLoginController;
use App\Http\Controllers\WebAuthn\WebAuthnRegisterController;
use App\Http\Controllers\WhatsAppController;
use App\Models\AttendanceRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

// ---- Public / machine endpoints -------------------------------------------------------------
Route::post('/telegram/webhook', [TelegramController::class, 'webhook'])->middleware('throttle:120,1')->name('telegram.webhook');
Route::post('/billplz/callback', [PaymentController::class, 'billplzCallback'])->middleware('throttle:120,1')->name('payments.billplz.callback');
Route::post('/toyyibpay/callback', [PaymentController::class, 'toyyibpayCallback'])->middleware('throttle:120,1')->name('payments.toyyibpay.callback');
// /cron/tick and /ping live in bootstrap/app.php (no cookies, tiny replies for cron-job.org).

// ---- Fingerprint / Face ID login (WebAuthn passkeys) ----------------------------------------
Route::middleware('throttle:30,1')->group(function () {
    Route::post('/webauthn/login/options', [WebAuthnLoginController::class, 'options'])->name('webauthn.login.options');
    Route::post('/webauthn/login', [WebAuthnLoginController::class, 'login'])->name('webauthn.login');
});

// ---- Guests ---------------------------------------------------------------------------------
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.store');
});

// ---- Signed in ------------------------------------------------------------------------------
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/account/pending', [RegisterController::class, 'pending'])->name('account.pending');
    Route::get('/password/change', [ChangePasswordController::class, 'edit'])->name('password.change');
    Route::put('/password/change', [ChangePasswordController::class, 'update'])->name('password.change.update');

    Route::get('/passkeys/setup', [PasskeySetupController::class, 'show'])->name('passkeys.setup');
    Route::post('/passkeys/skip', [PasskeySetupController::class, 'skip'])->name('passkeys.skip');
    Route::delete('/passkeys/{credential}', [WebAuthnRegisterController::class, 'destroy'])->name('passkeys.destroy');
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/webauthn/register/options', [WebAuthnRegisterController::class, 'options'])->name('webauthn.register.options');
        Route::post('/webauthn/register', [WebAuthnRegisterController::class, 'register'])->name('webauthn.register');
    });

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/live', [NotificationController::class, 'live'])->middleware('throttle:120,1')->name('notifications.live');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:20,1')->name('push.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');

    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::middleware('permission:announcements.manage')->group(function () {
        Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    });

    // ---- Attendance -------------------------------------------------------------------------
    Route::prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [PunchCardController::class, 'index'])->name('index');

        Route::get('/records/{record}/selfie', function (Request $request, AttendanceRecord $record) {
            abort_unless($record->user_id === $request->user()->id || $request->user()->can('attendance.map') || $request->user()->can('attendance.monitor'), 403);
            abort_unless($record->selfie, 404);

            return $record->selfie->response(false, 'selfie.jpg');
        })->name('records.selfie');

        Route::middleware('permission:attendance.punch')->group(function () {
            Route::get('/status', [PunchCardController::class, 'status'])->middleware('throttle:60,1')->name('status');
            Route::get('/history', [PunchCardController::class, 'history'])->name('history');
            Route::middleware('throttle:30,1')->group(function () {
                Route::post('/begin', [PunchCardController::class, 'begin'])->name('begin');
                Route::post('/clock-in', [PunchCardController::class, 'clockIn'])->name('clock-in');
                Route::post('/clock-out', [PunchCardController::class, 'clockOut'])->name('clock-out');
            });
            Route::post('/ping', [PunchCardController::class, 'ping'])->middleware('throttle:40,1')->name('ping');
        });

        Route::middleware('permission:attendance.monitor')->group(function () {
            Route::get('/monitor', [MonitorController::class, 'index'])->name('monitor');
            Route::get('/monitor/data', [MonitorController::class, 'data'])->middleware('throttle:120,1')->name('monitor.data');
            Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
            Route::get('/sessions/{session}', [SessionController::class, 'show'])->name('sessions.show');
            Route::get('/sessions/{session}/export', [SessionController::class, 'export'])->name('sessions.export');
            Route::get('/records/{record}', [SessionController::class, 'record'])->name('records.show');
            Route::get('/incidents', [IncidentController::class, 'index'])->name('incidents.index');
        });

        Route::middleware('permission:attendance.toggle')->group(function () {
            Route::post('/sessions', [MonitorController::class, 'start'])->name('sessions.start');
            Route::post('/sessions/{session}/end', [MonitorController::class, 'end'])->name('sessions.end');
            Route::post('/sessions/{session}/roll-call', [MonitorController::class, 'rollCall'])->name('sessions.roll-call');
            Route::put('/sessions/{session}/duty', [MonitorController::class, 'duty'])->name('sessions.duty');
        });

        Route::post('/incidents/{incident}/review', [IncidentController::class, 'review'])
            ->middleware('permission:attendance.incidents.review')->name('incidents.review');
        Route::post('/incidents/clear', [IncidentController::class, 'clearAll'])
            ->middleware('permission:attendance.incidents.review')->name('incidents.clear-all');
        Route::post('/incidents/{incident}/clear', [IncidentController::class, 'clear'])
            ->middleware('permission:attendance.incidents.review')->name('incidents.clear');

        Route::middleware('permission:attendance.locations.manage')->group(function () {
            Route::get('/locations', [LocationController::class, 'index'])->name('locations.index');
            Route::post('/locations', [LocationController::class, 'store'])->name('locations.store');
            Route::put('/locations/{location}', [LocationController::class, 'update'])->name('locations.update');
            Route::delete('/locations/{location}', [LocationController::class, 'destroy'])->name('locations.destroy');
        });
    });

    // ---- Orientation tentative ---------------------------------------------------------------
    Route::prefix('tentative')->name('tentative.')->group(function () {
        Route::middleware('permission:tentative.manage')->group(function () {
            Route::get('/create', [TentativeController::class, 'create'])->name('create');
            Route::post('/', [TentativeController::class, 'store'])->name('store');
            Route::get('/{program}/edit', [TentativeController::class, 'edit'])->name('edit');
            Route::put('/{program}', [TentativeController::class, 'update'])->name('update');
            Route::delete('/{program}', [TentativeController::class, 'destroy'])->name('destroy');
            Route::post('/{program}/activities', [TentativeController::class, 'storeActivity'])->name('activities.store');
            Route::put('/{program}/activities/{activity}', [TentativeController::class, 'updateActivity'])->name('activities.update');
            Route::delete('/{program}/activities/{activity}', [TentativeController::class, 'destroyActivity'])->name('activities.destroy');
            Route::post('/{program}/reorder', [TentativeController::class, 'reorder'])->name('reorder');
        });

        Route::middleware('permission:tentative.view|tentative.manage')->group(function () {
            Route::get('/', [TentativeController::class, 'index'])->name('index');
            Route::get('/{program}', [TentativeController::class, 'show'])->name('show');
        });
    });

    // ---- Payments (facilitators) -------------------------------------------------------------
    Route::get('/payments/categories/{category}/qr', [PaymentController::class, 'qr'])->name('payments.qr');
    Route::get('/payments/submissions/{submission}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
    Route::get('/payments/billplz/return', [PaymentController::class, 'billplzReturn'])->name('payments.billplz.return');
    Route::get('/payments/toyyibpay/return', [PaymentController::class, 'toyyibpayReturn'])->name('payments.toyyibpay.return');
    Route::middleware('permission:payments.submit')->group(function () {
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/{category}', [PaymentController::class, 'show'])->name('payments.show');
        Route::post('/payments/{category}', [PaymentController::class, 'submit'])->middleware('throttle:10,1')->name('payments.submit');
        Route::post('/payments/{category}/online', [PaymentController::class, 'payOnline'])->middleware('throttle:10,1')->name('payments.online');
    });

    // ---- Finance (verification & management) ------------------------------------------------
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::middleware('permission:payments.manage')->group(function () {
            Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::get('/categories/create', [CategoryController::class, 'create'])->name('categories.create');
            Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
            Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::get('/categories/{category}/orders', [CategoryController::class, 'orders'])->name('categories.orders');
            Route::get('/import', [RosterController::class, 'create'])->name('roster.import');
            Route::post('/import/preview', [RosterController::class, 'preview'])->name('roster.preview');
            Route::post('/import', [RosterController::class, 'store'])->name('roster.store');
            Route::get('/categories/{category}/list', [RosterController::class, 'index'])->name('roster.index');
            Route::post('/categories/{category}/list', [RosterController::class, 'add'])->name('roster.add');
            Route::put('/list/{entry}', [RosterController::class, 'update'])->name('roster.update');
            Route::put('/list/{entry}/account', [RosterController::class, 'link'])->name('roster.link');
            Route::delete('/list/{entry}', [RosterController::class, 'destroy'])->name('roster.destroy');
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
            Route::delete('/submissions/{submission}', [FinanceController::class, 'destroy'])->name('submissions.destroy');
            Route::get('/export', [FinanceController::class, 'export'])->name('export');
        });

        Route::middleware('permission:payments.view')->group(function () {
            Route::get('/', [FinanceController::class, 'index'])->name('index');
            Route::get('/submissions/{submission}', [FinanceController::class, 'show'])->name('submissions.show');
        });

        Route::middleware('permission:payments.verify')->group(function () {
            Route::post('/submissions/{submission}/review', [FinanceController::class, 'review'])->name('submissions.review');
            Route::post('/submissions/{submission}/remarks', [FinanceController::class, 'remarks'])->name('submissions.remarks');
        });

        Route::post('/remind', [FinanceController::class, 'remind'])->middleware(['permission:payments.remind', 'throttle:6,1'])->name('remind');
    });

    // ---- Telegram ----------------------------------------------------------------------------
    Route::middleware('permission:telegram.link')->group(function () {
        Route::get('/telegram', [TelegramController::class, 'show'])->name('telegram.show');
        Route::post('/telegram/code', [TelegramController::class, 'code'])->middleware('throttle:10,1')->name('telegram.code');
        Route::delete('/telegram', [TelegramController::class, 'unlink'])->name('telegram.unlink');
        Route::put('/telegram/topics', [TelegramController::class, 'topics'])->name('telegram.topics');
        Route::get('/whatsapp', [WhatsAppController::class, 'show'])->name('whatsapp.show');
        Route::post('/whatsapp', [WhatsAppController::class, 'store'])->middleware('throttle:6,1')->name('whatsapp.store');
        Route::put('/whatsapp/topics', [WhatsAppController::class, 'topics'])->name('whatsapp.topics');
        Route::delete('/whatsapp', [WhatsAppController::class, 'destroy'])->name('whatsapp.destroy');
    });

    // ---- Members & administration -----------------------------------------------------------
    Route::middleware('permission:users.manage')->group(function () {
        Route::get('/members/create', [MemberController::class, 'create'])->name('members.create');
        Route::get('/members/duplicates', [MemberController::class, 'duplicates'])->name('members.duplicates');
        Route::post('/members/bulk-delete', [MemberController::class, 'bulkDestroy'])->name('members.bulk-destroy');
        Route::post('/members', [MemberController::class, 'store'])->name('members.store');
        Route::get('/members/{member}/edit', [MemberController::class, 'edit'])->name('members.edit');
        Route::put('/members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::post('/members/{member}/status', [MemberController::class, 'status'])->name('members.status');
        Route::post('/members/{member}/reset-password', [MemberController::class, 'resetPassword'])->name('members.reset-password');
        Route::delete('/members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
    });
    Route::middleware('permission:users.view|users.manage')->group(function () {
        Route::get('/members/check', [RegistrationCheckController::class, 'create'])->name('members.check');
        Route::post('/members/check', [RegistrationCheckController::class, 'check'])->name('members.check.run');
        Route::get('/members', [MemberController::class, 'index'])->name('members.index');
        Route::get('/members/{member}', [MemberController::class, 'show'])->name('members.show');
    });

    Route::get('/reports', [ReportController::class, 'index'])->middleware('permission:reports.attendance|reports.finance')->name('reports.index');
    Route::get('/reports/attendance.csv', [ReportController::class, 'attendanceCsv'])->middleware('permission:reports.attendance')->name('reports.attendance-csv');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('permission:roles.manage')->group(function () {
            Route::get('/roles', [RolePermissionController::class, 'index'])->name('roles.index');
            Route::put('/roles', [RolePermissionController::class, 'update'])->name('roles.update');
            Route::post('/roles', [RolePermissionController::class, 'store'])->name('roles.store');
            Route::delete('/roles/{role}', [RolePermissionController::class, 'destroy'])->name('roles.destroy');
        });
        Route::middleware('permission:settings.manage')->group(function () {
            Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::put('/settings/notifications', [SettingsController::class, 'notifications'])->name('settings.notifications');
            Route::put('/settings/toyyibpay', [SettingsController::class, 'toyyibpay'])->middleware('throttle:10,1')->name('settings.toyyibpay');
            Route::delete('/settings/toyyibpay', [SettingsController::class, 'toyyibpayOff'])->name('settings.toyyibpay-off');
            Route::put('/settings/billplz', [SettingsController::class, 'billplz'])->middleware('throttle:10,1')->name('settings.billplz');
            Route::delete('/settings/billplz', [SettingsController::class, 'billplzOff'])->name('settings.billplz-off');
            Route::put('/settings/telegram', [SettingsController::class, 'telegram'])->middleware('throttle:10,1')->name('settings.telegram');
            Route::delete('/settings/telegram', [SettingsController::class, 'telegramOff'])->name('settings.telegram-off');
            Route::post('/settings/telegram/webhook', [SettingsController::class, 'telegramReconnect'])->name('settings.telegram-webhook');
            Route::post('/settings/telegram/test', [SettingsController::class, 'telegramTest'])->name('settings.telegram-test');
            Route::put('/settings/mail', [SettingsController::class, 'mail'])->middleware('throttle:5,1')->name('settings.mail');
            Route::delete('/settings/mail', [SettingsController::class, 'mailOff'])->name('settings.mail-off');
            Route::post('/settings/push', [SettingsController::class, 'push'])->name('settings.push');
            Route::post('/settings/cron', [SettingsController::class, 'cronReset'])->name('settings.cron');
            Route::put('/settings/maintenance/{area}', [SettingsController::class, 'maintenance'])->name('settings.maintenance');
        });
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.view')->name('audit-logs.index');
    });
});
