<?php

use App\Http\Controllers\CustomerPortal\Auth\ForgotPasswordController;
use App\Http\Controllers\CustomerPortal\Auth\LoginController;
use App\Http\Controllers\CustomerPortal\Auth\OtpVerificationController;
use App\Http\Controllers\CustomerPortal\Auth\ResetPasswordController;
use App\Http\Controllers\CustomerPortal\DashboardController;
use App\Http\Controllers\CustomerPortal\NotificationController;
use App\Http\Controllers\CustomerPortal\ProjectController;
use App\Http\Controllers\CustomerPortal\TicketController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Customer Portal Routes
|--------------------------------------------------------------------------
|
| Routes registered in this file are automatically prefixed with "/c-portal",
| named with "customer.", and wrapped in the "customer.web" middleware group
| via bootstrap/app.php.
|
*/

Route::get('/', [LoginController::class, 'entry'])->name('index');

Route::middleware('customer.guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:customer-portal-login')->name('login.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])->middleware('throttle:customer-portal-forgot-password')->name('password.otp.send');

    Route::get('/verify-otp', [OtpVerificationController::class, 'create'])->name('password.otp');
    Route::post('/verify-otp', [OtpVerificationController::class, 'store'])->middleware('throttle:customer-portal-otp-verify')->name('password.otp.verify');
    Route::post('/resend-otp', [OtpVerificationController::class, 'resend'])->middleware('throttle:customer-portal-forgot-password')->name('password.otp.resend');

    Route::middleware('customer.password-reset-verified')->group(function () {
        Route::get('/reset-password', [ResetPasswordController::class, 'create'])->name('password.reset');
        Route::post('/reset-password', [ResetPasswordController::class, 'store'])->middleware('throttle:customer-portal-password-reset')->name('password.update');
    });
});

Route::middleware(['customer.auth', 'customer.access'])->group(function () {
    // Dashboard Routes
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');
    Route::get('/dashboard/projects-count', [DashboardController::class, 'projectsCount'])->name('dashboard.projects-count');
    Route::get('/dashboard/projects-by-status', [DashboardController::class, 'projectsByStatus'])->name('dashboard.projects-by-status');
    Route::get('/dashboard/projects-by-service-type', [DashboardController::class, 'projectsByServiceType'])->name('dashboard.projects-by-service-type');

    // Project Routes
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->whereNumber('project')->name('projects.show');
    Route::get('/projects/{project}/tabs/{tab}', [ProjectController::class, 'tab'])->whereNumber('project')->name('projects.tabs.show');

    // Ticket Routes
    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('/tickets', [TicketController::class, 'store'])->middleware('throttle:customer-portal-ticket-create')->name('tickets.store');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::get('/tickets/{ticket}/edit', [TicketController::class, 'edit'])->whereNumber('ticket')->name('tickets.edit');
    Route::match(['put', 'patch'], '/tickets/{ticket}', [TicketController::class, 'update'])->whereNumber('ticket')->middleware('throttle:customer-portal-ticket-create')->name('tickets.update');
    Route::post('/tickets/{ticket}/reply', [TicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:customer-portal-ticket-create')->name('tickets.reply');
    Route::post('/tickets/{ticket}/confirm-resolution', [TicketController::class, 'confirmResolution'])->whereNumber('ticket')->middleware('throttle:customer-portal-ticket-create')->name('tickets.confirm_resolution');
    Route::post('/tickets/{ticket}/reopen', [TicketController::class, 'reopen'])->whereNumber('ticket')->middleware('throttle:customer-portal-ticket-create')->name('tickets.reopen');
    Route::post('/tickets/{ticket}/cancel', [TicketController::class, 'cancel'])->whereNumber('ticket')->middleware('throttle:customer-portal-ticket-create')->name('tickets.cancel');
    Route::get('/tickets/{ticket}/attachments/{attachment}/download', [TicketController::class, 'downloadAttachment'])->whereNumber(['ticket', 'attachment'])->name('tickets.attachments.download');
    Route::delete('/tickets/{ticket}/attachments/{attachment}', [TicketController::class, 'destroyAttachment'])->whereNumber(['ticket', 'attachment'])->name('tickets.attachments.destroy');
    Route::patch('/tickets/{ticket}/mark-as-read', [TicketController::class, 'markAsRead'])->whereNumber('ticket')->name('tickets.mark_as_read');

    // Notification Routes
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->whereNumber('notification')->name('notifications.mark_read');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark_all_read');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('customer.auth')->name('logout');
