<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChallanController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealActivityController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\EngineerController;
use App\Http\Controllers\EngineerHoldController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResourceController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SellerController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

// The client's review of an install, from the link sent after it. No sign in; the token is the key.
Route::get('review/{token}', [ReviewController::class, 'show'])->name('reviews.show')->where('token', '[A-Za-z0-9]{20,60}')->middleware('throttle:30,1');
Route::post('review/{token}', [ReviewController::class, 'store'])->name('reviews.store')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1');

Route::middleware(['auth', 'active', 'push', 'view-only', 'throttle:writes'])->group(function () {
    Route::get('notifications-required', [PushController::class, 'gate'])->name('push.gate');
    Route::post('push/subscribe', [PushController::class, 'subscribe'])->name('push.subscribe')->middleware('throttle:30,1');
    Route::post('push/unsupported', [PushController::class, 'unsupported'])->name('push.unsupported')->middleware('throttle:30,1');
    Route::post('push/forget', [PushController::class, 'forget'])->name('push.forget')->middleware('throttle:30,1');
    Route::get('push/latest', [PushController::class, 'latest'])->name('push.latest')->middleware('throttle:120,1');

    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('impersonate/stop', [ImpersonationController::class, 'stop'])->name('impersonate.stop');
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::post('deals/parse', [DealController::class, 'parse'])->name('deals.parse')->middleware('throttle:30,1');
    Route::resource('deals', DealController::class);
    Route::put('deals/{deal}/status', [DealActivityController::class, 'status'])->name('deals.status');
    Route::get('deals/{deal}/invoice', [DealController::class, 'invoice'])->name('deals.invoice');
    Route::put('deals/{deal}/assignment', [AssignmentController::class, 'respond'])->name('deals.assignment')->middleware('throttle:30,1');
    Route::post('deals/{deal}/follow-ups', [DealActivityController::class, 'followUp'])->name('deals.follow-ups')->middleware('throttle:60,1');
    Route::post('deals/{deal}/payments', [DealActivityController::class, 'payment'])->name('deals.payments')->middleware('throttle:30,1');
    Route::delete('payments/{payment}', [DealActivityController::class, 'destroyPayment'])->name('payments.destroy');

    Route::get('deals/{deal}/review-status', [ReviewController::class, 'status'])->name('deals.review-status')->middleware('throttle:30,1');

    Route::get('feedback', [FeedbackController::class, 'index'])->name('feedback.index');
    Route::get('feedback/{deal}', [FeedbackController::class, 'show'])->name('feedback.show')->whereNumber('deal');

    Route::get('installations', [QueueController::class, 'installations'])->name('installations');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/lookup', [CustomerController::class, 'lookup'])->name('customers.lookup')->middleware('throttle:60,1');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
    Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::get('customers/{customer}/files/{kind}', [CustomerController::class, 'file'])->name('customers.file')->whereIn('kind', ['logo', 'card']);

    Route::get('my-work', [EngineerController::class, 'me'])->name('engineers.me');
    Route::get('my-sales', [SellerController::class, 'me'])->name('sellers.me');
    Route::get('sales-team/{user}', [SellerController::class, 'show'])->name('sellers.show')->whereNumber('user');
    Route::get('engineers/{user}', [EngineerController::class, 'show'])->name('engineers.show')->whereNumber('user');
    Route::post('engineers/{user}/holds', [EngineerHoldController::class, 'store'])->name('holds.store')->whereNumber('user')->middleware('throttle:30,1');
    Route::delete('holds/{hold}', [EngineerHoldController::class, 'destroy'])->name('holds.destroy');
    Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store')->middleware('throttle:20,1');
    Route::put('expenses/{claim}/review', [ExpenseController::class, 'review'])->name('expenses.review');
    Route::delete('expenses/{claim}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    Route::get('expenses/{claim}/receipts/{index}', [ExpenseController::class, 'receipt'])->name('expenses.receipt')->whereNumber('index');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read')->middleware('throttle:30,1');
    Route::get('notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open')->whereUuid('id');

    Route::get('profile', [UserController::class, 'profile'])->name('profile');
    Route::put('profile', [UserController::class, 'updateProfile'])->name('profile.update');

    Route::middleware('can:suppliers')->group(function () {
        Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show')->whereNumber('supplier');
        Route::resource('purchases', PurchaseController::class);
        Route::post('purchases/{purchase}/payments', [PurchaseController::class, 'pay'])->name('purchases.pay')->middleware('throttle:30,1');
        Route::delete('supplier-payments/{payment}', [PurchaseController::class, 'destroyPayment'])->name('purchases.payments.destroy');
        Route::get('challans', [ChallanController::class, 'index'])->name('challans.index');
        Route::post('challans/{deal}', [ChallanController::class, 'store'])->name('challans.store')->middleware('throttle:60,1');
        Route::get('challans/{deal}/print', [ChallanController::class, 'print'])->name('challans.print');
        Route::post('challans/{deal}/status', [ChallanController::class, 'status'])->name('challans.status')->middleware('throttle:60,1');
    });

    Route::middleware('can:sales-pages')->group(function () {
        Route::get('payments', [FinanceController::class, 'payments'])->name('payments.index');
        Route::get('reports', ReportController::class)->name('reports');
        Route::get('sales-team', [SellerController::class, 'index'])->name('sellers.index');
    });

    Route::middleware('can:manage')->group(function () {
        Route::get('engineers', [EngineerController::class, 'index'])->name('engineers.index');
        Route::get('engineers/suggest', [EngineerController::class, 'suggest'])->name('engineers.suggest')->middleware('throttle:120,1');

        Route::get('r/{resource}', [ResourceController::class, 'index'])->name('resource.index');
        Route::get('r/{resource}/create', [ResourceController::class, 'create'])->name('resource.create');
        Route::post('r/{resource}', [ResourceController::class, 'store'])->name('resource.store');
        Route::get('r/{resource}/{id}/edit', [ResourceController::class, 'edit'])->name('resource.edit');
        Route::put('r/{resource}/{id}', [ResourceController::class, 'update'])->name('resource.update');
        Route::delete('r/{resource}/{id}', [ResourceController::class, 'destroy'])->name('resource.destroy');
        Route::post('r/{resource}/{id}/toggle', [ResourceController::class, 'toggle'])->name('resource.toggle');
    });

    Route::resource('users', UserController::class)->except('show')->middleware('can:people');
    Route::post('sellers/quick', [UserController::class, 'quickSeller'])->name('sellers.quick')->middleware(['can:people', 'throttle:20,1']);
    Route::post('users/{user}/handover', [UserController::class, 'handover'])->name('users.handover')->middleware(['can:people', 'throttle:20,1']);
    Route::post('users/{user}/impersonate', [ImpersonationController::class, 'start'])->name('users.impersonate')->middleware(['can:impersonate,user', 'throttle:20,1']);
    Route::get('activity', [ActivityController::class, 'index'])->name('activity.index')->middleware('can:activity');
    Route::middleware('can:settings')->group(function () {
        Route::get('settings/{group?}', [SettingController::class, 'edit'])->name('settings');
        Route::put('settings/{group}', [SettingController::class, 'update'])->name('settings.update');
    });
    Route::middleware('can:superadmin')->group(function () {
        Route::post('users/{user}/active', [UserController::class, 'toggleActive'])->name('users.active')->middleware('throttle:60,1');
        Route::get('permissions', [PermissionController::class, 'edit'])->name('permissions.edit');
        Route::put('permissions', [PermissionController::class, 'update'])->name('permissions.update');
    });
});
