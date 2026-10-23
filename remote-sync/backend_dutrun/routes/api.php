<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CorsPreflightController;
use App\Http\Controllers\Api\InvoicePdfController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OperationsController;
use App\Http\Controllers\Api\PublicHandFanOrderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RemoteWorkerController;
use App\Http\Controllers\Api\SiteAnalyticsController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WebmailAccountController;
use App\Http\Controllers\Api\WebPushController;
use Illuminate\Support\Facades\Route;

Route::middleware('api.cors')->group(function () {
    Route::options('/{any}', CorsPreflightController::class)->where('any', '.*');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:'.(app()->environment('local') ? 60 : 5).',1');
    Route::post('/remote-clock-ins', [RemoteWorkerController::class, 'clockIn'])->middleware('throttle:5,1');
    Route::post('/public/hand-fan-orders', [PublicHandFanOrderController::class, 'store'])->middleware('throttle:10,1');
    Route::post('/public/analytics/visits', [SiteAnalyticsController::class, 'storeVisit'])->middleware('throttle:120,1');
    Route::post('/public/analytics/events', [SiteAnalyticsController::class, 'storeEvents'])->middleware('throttle:120,1');
    Route::get('/public/web-push/vapid-key', [WebPushController::class, 'vapidPublicKey'])->middleware('throttle:60,1');
    Route::post('/public/web-push/subscribe', [WebPushController::class, 'subscribe'])->middleware('throttle:30,1');
    Route::post('/public/web-push/unsubscribe', [WebPushController::class, 'unsubscribe'])->middleware('throttle:30,1');
    Route::get('/client/tracking/{token}', [OperationsController::class, 'clientTracking'])->middleware('throttle:30,1');
    Route::get('/client/tracking/{token}/files/{artworkFile}/preview', [OperationsController::class, 'clientPreviewJobFile'])->middleware('throttle:30,1');
    Route::post('/client/tracking/{token}/approval', [OperationsController::class, 'clientApproval'])->middleware('throttle:10,1');
    Route::post('/client/tracking/{token}/confirm', [OperationsController::class, 'clientConfirm'])->middleware('throttle:10,1');
    Route::post('/client/tracking/{token}/feedback', [OperationsController::class, 'clientFeedback'])->middleware('throttle:10,1');
});

Route::middleware(['api.cors', 'auth.api_token'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/webmail/accounts', [WebmailAccountController::class, 'index']);
    Route::patch('/webmail/accounts/{webmailAccount}/password', [WebmailAccountController::class, 'updatePassword']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::get('/staff', [UserController::class, 'assignable'])
        ->middleware('role:superadmin,operations_manager,admin');

    Route::middleware('role:superadmin,operations_manager,admin')->group(function () {
        Route::get('/remote-workers', [RemoteWorkerController::class, 'index']);
        Route::get('/remote-workers/{remoteWorker}/clock-ins', [RemoteWorkerController::class, 'history']);
        Route::post('/remote-workers', [RemoteWorkerController::class, 'store']);
        Route::patch('/remote-workers/{remoteWorker}', [RemoteWorkerController::class, 'update']);
        Route::get('/remote-workers/{remoteWorker}/clock-in-code', [RemoteWorkerController::class, 'viewClockInCode']);
        Route::delete('/remote-workers/{remoteWorker}', [RemoteWorkerController::class, 'destroy']);
    });

    Route::get('/dashboard', [OperationsController::class, 'dashboard'])
        ->middleware('role:superadmin,operations_manager,admin,accountant,sales_rep');
    Route::get('/analytics/site-visits', [SiteAnalyticsController::class, 'siteVisits'])
        ->middleware('role:superadmin,operations_manager,admin');
    Route::get('/web-push/subscribers', [WebPushController::class, 'subscribers'])
        ->middleware('role:superadmin,operations_manager,admin');
    Route::post('/web-push/send', [WebPushController::class, 'sendBroadcast'])
        ->middleware('role:superadmin,operations_manager,admin');
    Route::get('/departments', [OperationsController::class, 'departments']);
    Route::get('/machines', [OperationsController::class, 'machines'])
        ->middleware('role:superadmin,operations_manager,print_operator,branding_staff');
    Route::get('/machine-schedules', [OperationsController::class, 'machineSchedules'])
        ->middleware('role:superadmin,operations_manager,print_operator,branding_staff');
    Route::get('/material-stocks', [OperationsController::class, 'materialStocks'])
        ->middleware('role:superadmin,operations_manager,print_operator,branding_staff,accountant');
    Route::get('/reorder-suggestions', [OperationsController::class, 'reorderSuggestions'])
        ->middleware('role:superadmin,operations_manager,accountant');
    Route::get('/purchase-orders', [OperationsController::class, 'purchaseOrders'])
        ->middleware('role:superadmin,operations_manager,accountant');

    Route::middleware('role:superadmin')->group(function () {
        Route::get('/roles', [UserController::class, 'roles']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::patch('/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}/roles', [UserController::class, 'updateRoles']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword']);
        Route::post('/departments', [OperationsController::class, 'storeDepartment']);
        Route::patch('/departments/{department}', [OperationsController::class, 'updateDepartment']);
    });

    Route::middleware('role:superadmin,admin')->group(function () {
        Route::post('/users/{user}/salary-adjustments', [UserController::class, 'adjustSalary']);
        Route::post('/webmail/accounts', [WebmailAccountController::class, 'store']);
        Route::patch('/webmail/accounts/{webmailAccount}', [WebmailAccountController::class, 'update']);
        Route::delete('/webmail/accounts/{webmailAccount}', [WebmailAccountController::class, 'destroy']);
    });

    Route::middleware('role:superadmin,operations_manager')->group(function () {
        Route::post('/machines', [OperationsController::class, 'storeMachine']);
        Route::patch('/machines/{machine}', [OperationsController::class, 'updateMachine']);
        Route::post('/machine-schedules', [OperationsController::class, 'storeMachineSchedule']);
        Route::patch('/machine-schedules/{machineSchedule}', [OperationsController::class, 'updateMachineSchedule']);
        Route::post('/material-stocks', [OperationsController::class, 'storeMaterialStock']);
        Route::patch('/material-stocks/{materialStock}', [OperationsController::class, 'updateMaterialStock']);
        Route::post('/purchase-orders', [OperationsController::class, 'storePurchaseOrder']);
        Route::patch('/purchase-orders/{materialPurchaseOrder}', [OperationsController::class, 'updatePurchaseOrder']);
        Route::post('/purchase-orders/{materialPurchaseOrder}/receive', [OperationsController::class, 'receivePurchaseOrder']);
        Route::get('/audit-logs', [OperationsController::class, 'auditLogs']);
    });

    Route::middleware('role:superadmin,operations_manager,admin,sales_rep')->group(function () {
        Route::get('/customers', [OperationsController::class, 'customers']);
        Route::post('/customers', [OperationsController::class, 'storeCustomer']);
        Route::get('/customers/{customer}', [OperationsController::class, 'showCustomer']);
        Route::patch('/customers/{customer}', [OperationsController::class, 'updateCustomer']);
        Route::get('/sales-pipeline', [OperationsController::class, 'salesPipeline']);
        Route::patch('/customers/{customer}/sales-stage', [OperationsController::class, 'moveCustomerPipelineStage']);
    });

    Route::middleware('role:superadmin,admin,accountant,sales_rep')->group(function () {
        Route::get('/invoices', [OperationsController::class, 'invoices']);
        Route::post('/invoices', [OperationsController::class, 'storeInvoice']);
        Route::get('/invoices/{invoice}', [OperationsController::class, 'showInvoice']);
        Route::patch('/invoices/{invoice}', [OperationsController::class, 'updateInvoice']);
        Route::get('/invoices/{invoice}/pdf', [InvoicePdfController::class, 'invoice']);
        Route::get('/invoices/{invoice}/delivery-note-pdf', [InvoicePdfController::class, 'deliveryNote']);
    });

    Route::middleware('role:superadmin,admin,accountant')->group(function () {
        Route::post('/invoices/{invoice}/payments', [OperationsController::class, 'recordPayment']);
        Route::post('/invoices/{invoice}/status', [OperationsController::class, 'setInvoiceStatus']);
    });

    Route::middleware('role:superadmin,operations_manager,admin,designer,print_operator,branding_staff,delivery_staff,accountant')->group(function () {
        Route::get('/jobs', [OperationsController::class, 'jobs']);
        Route::get('/jobs/{jobTicket}', [OperationsController::class, 'showJob']);
        Route::get('/files/{artworkFile}/preview', [OperationsController::class, 'previewJobFile']);
        Route::get('/files/{artworkFile}/download', [OperationsController::class, 'downloadJobFile']);
        Route::post('/jobs/{jobTicket}/status', [OperationsController::class, 'setJobStatus']);
        Route::post('/jobs/{jobTicket}/files', [OperationsController::class, 'uploadJobFile']);
        Route::post('/jobs/{jobTicket}/messages', [OperationsController::class, 'storeMessage']);
    });

    Route::middleware('role:superadmin,operations_manager,admin')->group(function () {
        Route::post('/feedback/{feedback}/review', [OperationsController::class, 'reviewFeedback']);
    });

    Route::middleware('role:superadmin,operations_manager,accountant,sales_rep')->group(function () {
        Route::get('/reports/production-daily', [ReportController::class, 'productionDaily']);
        Route::get('/reports/revenue', [ReportController::class, 'revenue']);
        Route::get('/reports/staff-productivity', [ReportController::class, 'staffProductivity']);
        Route::get('/reports/delayed-jobs', [ReportController::class, 'delayedJobs']);
        Route::get('/reports/customer-feedback', [ReportController::class, 'customerFeedback']);
        Route::get('/reports/material-usage', [ReportController::class, 'materialUsage']);
        Route::get('/reports/remote-worker-clockings', [ReportController::class, 'remoteWorkerClockings']);
    });

    Route::middleware('role:superadmin,operations_manager,admin,sales_rep')->group(function () {
        Route::get('/sales-activities', [OperationsController::class, 'salesActivities']);
        Route::post('/sales-activities', [OperationsController::class, 'storeSalesActivity']);
        Route::patch('/sales-activities/{salesActivity}', [OperationsController::class, 'updateSalesActivity']);
    });

    Route::middleware('role:superadmin,admin,sales_rep')->group(function () {
        Route::post('/jobs', [OperationsController::class, 'storeJob']);
        Route::patch('/jobs/{jobTicket}', [OperationsController::class, 'updateJob']);
    });

    Route::middleware('role:superadmin,operations_manager,admin')->group(function () {
        Route::post('/jobs/{jobTicket}/assign', [OperationsController::class, 'assignJob']);
    });

    Route::middleware('role:superadmin,operations_manager,admin,delivery_staff')->group(function () {
        Route::post('/jobs/{jobTicket}/dispatch', [OperationsController::class, 'dispatchJob']);
        Route::post('/jobs/{jobTicket}/deliver', [OperationsController::class, 'deliverJob']);
    });

    Route::middleware('role:superadmin,operations_manager,print_operator,branding_staff')->group(function () {
        Route::get('/production/queue', [OperationsController::class, 'productionQueue']);
    });

    Route::middleware('role:superadmin,operations_manager,print_operator,branding_staff')->group(function () {
        Route::post('/production-runs', [OperationsController::class, 'storeProductionRun']);
        Route::patch('/production-runs/{productionRun}', [OperationsController::class, 'updateProductionRun']);
        Route::post('/material-usages', [OperationsController::class, 'storeMaterialUsage']);
    });
});
