<?php

use App\Http\Controllers\AgreedRateController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\CustomerMoneyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\ReconciliationController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SupplierBillController;
use App\Http\Controllers\WhatsAppInboxController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

Route::get('/whatsapp/webhook', [WhatsAppWebhookController::class, 'verify']);
Route::post('/whatsapp/webhook', [WhatsAppWebhookController::class, 'receive'])
    ->middleware('throttle:60,1');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/dashboard', [DashboardController::class, 'show']);
    Route::get('/search', SearchController::class);

    Route::get('/ping-owner', function () {
        return ['ok' => true];
    })->middleware('role:mc');

    Route::get('/materials/masters', [DeliveryController::class, 'masters']);
    Route::get('/deliveries', [DeliveryController::class, 'index']);
    Route::post('/deliveries', [DeliveryController::class, 'store']);
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show']);

    Route::get('/agreed-rates', [AgreedRateController::class, 'index']);
    Route::post('/agreed-rates', [AgreedRateController::class, 'store']);

    Route::get('/supplier-bills', [SupplierBillController::class, 'index']);
    Route::post('/supplier-bills', [SupplierBillController::class, 'store']);
    Route::get('/supplier-bills/{bill}', [SupplierBillController::class, 'show']);
    Route::post('/supplier-bills/{bill}/approve-at-agreed', [SupplierBillController::class, 'approveAtAgreed']);
    Route::post('/supplier-bills/{bill}/send-back', [SupplierBillController::class, 'sendBack']);

    Route::get('/reconciliation', [ReconciliationController::class, 'index']);
    Route::get('/reconciliation/export-tally', [ReconciliationController::class, 'exportTally']);
    Route::post('/reconciliation/mark-posted', [ReconciliationController::class, 'markPosted']);
    Route::post('/reconciliation/import-tally', [ReconciliationController::class, 'importTally']);

    Route::get('/enquiries', [EnquiryController::class, 'index']);
    Route::post('/enquiries', [EnquiryController::class, 'store']);
    Route::get('/enquiries/{enquiry}', [EnquiryController::class, 'show']);
    Route::post('/enquiries/{enquiry}/status', [EnquiryController::class, 'updateStatus']);
    Route::post('/enquiries/{enquiry}/notes', [EnquiryController::class, 'addNote']);
    Route::post('/enquiries/{enquiry}/follow-up-done', [EnquiryController::class, 'markFollowUpDone']);

    Route::get('/bookings', [BookingController::class, 'index']);
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings/follow-ups', [BookingController::class, 'followUps']);
    Route::get('/bookings/{booking}', [BookingController::class, 'show']);
    Route::post('/bookings/{booking}/stage', [BookingController::class, 'updateStage']);
    Route::post('/bookings/{booking}/notes', [BookingController::class, 'addNote']);
    Route::post('/bookings/{booking}/follow-up-done', [BookingController::class, 'markFollowUpDone']);
    Route::post('/bookings/{booking}/approve', [BookingController::class, 'approve']);
    Route::post('/bookings/{booking}/reject', [BookingController::class, 'reject']);
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);
    Route::post('/bookings/{booking}/payments', [BookingController::class, 'addPayment']);
    Route::post('/bookings/{booking}/payments/{payment}/approve', [BookingController::class, 'approvePayment']);
    Route::post('/bookings/{booking}/payments/{payment}/reject', [BookingController::class, 'rejectPayment']);
    Route::post('/bookings/{booking}/refunds', [BookingController::class, 'addRefund']);
    Route::post('/bookings/{booking}/refunds/{refund}/approve', [BookingController::class, 'approveRefund']);
    Route::post('/bookings/{booking}/refunds/{refund}/reject', [BookingController::class, 'rejectRefund']);
    Route::get('/payment-modes', [BookingController::class, 'paymentModes']);
    Route::get('/customer-money', [CustomerMoneyController::class, 'overview']);
    Route::get('/flats', [BookingController::class, 'flats']);

    Route::get('/complaints/masters', [ComplaintController::class, 'masters']);
    Route::get('/complaints', [ComplaintController::class, 'index']);
    Route::post('/complaints', [ComplaintController::class, 'store']);
    Route::get('/complaints/{complaint}', [ComplaintController::class, 'show']);
    Route::post('/complaints/{complaint}/assign-labour', [ComplaintController::class, 'assignLabour']);
    Route::post('/complaints/{complaint}/resolve', [ComplaintController::class, 'markResolved']);
    Route::post('/complaints/{complaint}/close', [ComplaintController::class, 'close']);
    Route::post('/complaints/{complaint}/reopen', [ComplaintController::class, 'reopen']);

    Route::get('/whatsapp/unmatched', [WhatsAppInboxController::class, 'unmatched']);
    Route::post('/whatsapp/messages/{message}/link', [WhatsAppInboxController::class, 'link']);
    Route::get('/whatsapp/logs', [WhatsAppInboxController::class, 'logs']);
    Route::post('/bookings/{booking}/send-follow-up-reminder', [BookingController::class, 'sendFollowUpReminder']);

    Route::get('/settings/overview', [SettingsController::class, 'overview']);
    Route::get('/settings/projects', [SettingsController::class, 'projects']);
    Route::post('/settings/projects', [SettingsController::class, 'storeProject']);
    Route::patch('/settings/projects/{project}', [SettingsController::class, 'updateProject']);

    Route::get('/settings/users', [SettingsController::class, 'users']);
    Route::post('/settings/users', [SettingsController::class, 'storeUser']);
    Route::patch('/settings/users/{target}', [SettingsController::class, 'updateUser']);

    Route::get('/settings/suppliers', [SettingsController::class, 'suppliers']);
    Route::post('/settings/suppliers', [SettingsController::class, 'storeSupplier']);
    Route::patch('/settings/suppliers/{supplier}', [SettingsController::class, 'updateSupplier']);

    Route::get('/settings/materials', [SettingsController::class, 'materials']);
    Route::post('/settings/materials', [SettingsController::class, 'storeMaterial']);
    Route::patch('/settings/materials/{material}', [SettingsController::class, 'updateMaterial']);

    Route::get('/settings/material-plans', [SettingsController::class, 'materialPlans']);
    Route::post('/settings/material-plans', [SettingsController::class, 'storeMaterialPlan']);
    Route::delete('/settings/material-plans/{plan}', [SettingsController::class, 'deleteMaterialPlan']);

    Route::get('/settings/unload-locations', [SettingsController::class, 'unloadLocations']);
    Route::post('/settings/unload-locations', [SettingsController::class, 'storeUnloadLocation']);
    Route::patch('/settings/unload-locations/{location}', [SettingsController::class, 'updateUnloadLocation']);

    Route::get('/settings/flats', [SettingsController::class, 'flats']);
    Route::post('/settings/flats', [SettingsController::class, 'storeFlat']);
    Route::post('/settings/flats/bulk', [SettingsController::class, 'bulkStoreFlats']);
    Route::patch('/settings/flats/{flat}', [SettingsController::class, 'updateFlat']);

    Route::get('/settings/labour', [SettingsController::class, 'labour']);
    Route::post('/settings/labour', [SettingsController::class, 'storeLabour']);
    Route::patch('/settings/labour/{labour}', [SettingsController::class, 'updateLabour']);

    Route::get('/settings/complaint-types', [SettingsController::class, 'complaintTypes']);
    Route::post('/settings/complaint-types', [SettingsController::class, 'storeComplaintType']);
    Route::patch('/settings/complaint-types/{type}', [SettingsController::class, 'updateComplaintType']);

    Route::get('/settings/payment-modes', [SettingsController::class, 'paymentModes']);
    Route::post('/settings/payment-modes', [SettingsController::class, 'storePaymentMode']);
    Route::patch('/settings/payment-modes/{paymentMode}', [SettingsController::class, 'updatePaymentMode']);
});
