<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PasswordResetController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/password/forgot', [PasswordResetController::class, 'sendResetLink']);
Route::post('/password/reset', [PasswordResetController::class, 'reset']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    
    // Users routes (for assignment)
    Route::get('/users', [\App\Http\Controllers\Api\UserController::class, 'index']);
    
    // Residents routes
    Route::apiResource('residents', \App\Http\Controllers\Api\ResidentController::class);
    Route::post('/residents/{id}/assign-staff', [\App\Http\Controllers\Api\ResidentController::class, 'assignStaff']);
    
    // Staff routes
    Route::apiResource('staff', \App\Http\Controllers\Api\StaffController::class);
    Route::post('/staff/{id}/assign-residents', [\App\Http\Controllers\Api\StaffController::class, 'assignResidents']);
    Route::get('/staff/{id}/schedule', [\App\Http\Controllers\Api\StaffController::class, 'getSchedule']);
    Route::post('/staff/{id}/schedule', [\App\Http\Controllers\Api\StaffController::class, 'updateSchedule']);
    Route::delete('/staff/schedules/{scheduleId}', [\App\Http\Controllers\Api\StaffController::class, 'deleteSchedule']);
    Route::get('/staff/{id}/certifications', [\App\Http\Controllers\Api\StaffController::class, 'getCertifications']);
    Route::post('/staff/{id}/certifications', [\App\Http\Controllers\Api\StaffController::class, 'updateCertification']);
    Route::get('/staff/{id}/performance', [\App\Http\Controllers\Api\StaffController::class, 'getPerformance']);
    
    // Care Plan Templates routes
    Route::apiResource('care-plan-templates', \App\Http\Controllers\Api\CarePlanTemplateController::class);
    
    // Care Plans routes
    Route::apiResource('care-plans', \App\Http\Controllers\Api\CarePlanController::class);
    
    // Care Plan Reviews routes (nested under care plans)
    Route::get('/care-plans/{carePlan}/reviews', [\App\Http\Controllers\Api\CarePlanReviewController::class, 'index']);
    Route::post('/care-plans/{carePlan}/reviews', [\App\Http\Controllers\Api\CarePlanReviewController::class, 'store']);
    Route::get('/care-plans/{carePlan}/reviews/{review}', [\App\Http\Controllers\Api\CarePlanReviewController::class, 'show']);
    
    // Tasks routes
    Route::apiResource('tasks', \App\Http\Controllers\Api\TaskController::class);
    Route::post('/tasks/{task}/complete', [\App\Http\Controllers\Api\TaskController::class, 'complete']);
    
    // Care Notes routes
    Route::apiResource('care-notes', \App\Http\Controllers\Api\CareNoteController::class);

    // Progress Notes routes
    Route::apiResource('progress-notes', \App\Http\Controllers\Api\ProgressNoteController::class);
    
    // Incidents routes
    Route::apiResource('incidents', \App\Http\Controllers\Api\IncidentController::class);
    Route::post('/incidents/{incident}/reviews', [\App\Http\Controllers\Api\IncidentController::class, 'storeReview']);
    Route::get('/incidents/{incident}/reviews', [\App\Http\Controllers\Api\IncidentController::class, 'getReviews']);
    Route::post('/incidents/{incident}/evidence', [\App\Http\Controllers\Api\IncidentController::class, 'uploadEvidence']);
    Route::post('/incidents/{incident}/generate-tasks', [\App\Http\Controllers\Api\IncidentController::class, 'generateTasks']);
    Route::post('/incidents/{incident}/close', [\App\Http\Controllers\Api\IncidentController::class, 'close']);
    Route::get('/incidents/analytics/overview', [\App\Http\Controllers\Api\IncidentController::class, 'analytics']);
    
    // Visits routes
    Route::apiResource('visits', \App\Http\Controllers\Api\VisitController::class);
    Route::post('/visits/{visit}/assign-staff', [\App\Http\Controllers\Api\VisitController::class, 'assignStaff']);
    Route::post('/visits/{visit}/add-tasks', [\App\Http\Controllers\Api\VisitController::class, 'addTasks']);
    Route::put('/visits/{visit}/tasks/{task}', [\App\Http\Controllers\Api\VisitController::class, 'updateTaskStatus']);
    Route::post('/visits/{visit}/complete', [\App\Http\Controllers\Api\VisitController::class, 'complete']);
    Route::post('/visits/{visit}/upload-evidence', [\App\Http\Controllers\Api\VisitController::class, 'uploadEvidence']);
    
    // Medication routes
    Route::apiResource('medications', \App\Http\Controllers\Api\MedicationController::class);
    
    // Prescription routes
    Route::apiResource('prescriptions', \App\Http\Controllers\Api\PrescriptionController::class);
    Route::post('/prescriptions/{prescription}/pause', [\App\Http\Controllers\Api\PrescriptionController::class, 'pause']);
    Route::post('/prescriptions/{prescription}/resume', [\App\Http\Controllers\Api\PrescriptionController::class, 'resume']);
    
    // Medication Administration (MAR/eMAR) routes
    Route::apiResource('medication-administrations', \App\Http\Controllers\Api\MedicationAdministrationController::class);
    Route::post('/medication-administrations/{medicationAdministration}/evidence', [\App\Http\Controllers\Api\MedicationAdministrationController::class, 'uploadEvidence']);
    Route::get('/visits/{visit}/scheduled-medications', [\App\Http\Controllers\Api\MedicationAdministrationController::class, 'getScheduledForVisit']);
    Route::get('/medication-administrations/scheduled/today', [\App\Http\Controllers\Api\MedicationAdministrationController::class, 'getScheduledForToday']);
    
    // Reports routes
    Route::get('/reports/care', [\App\Http\Controllers\Api\ReportController::class, 'careReports']);
    Route::get('/reports/compliance', [\App\Http\Controllers\Api\ReportController::class, 'complianceReports']);
    Route::get('/reports/analytics', [\App\Http\Controllers\Api\ReportController::class, 'analytics']);
    Route::get('/reports/documentation-summary', [\App\Http\Controllers\Api\ReportController::class, 'documentationSummary']);
    
    // Handover routes
    Route::apiResource('handovers', \App\Http\Controllers\Api\HandoverController::class);
    Route::post('/handovers/{handover}/acknowledge', [\App\Http\Controllers\Api\HandoverController::class, 'acknowledge']);
    Route::get('/handovers/pending/list', [\App\Http\Controllers\Api\HandoverController::class, 'pending']);
    Route::get('/handovers/statistics/overview', [\App\Http\Controllers\Api\HandoverController::class, 'statistics']);
    
    // Risk Register routes
    Route::apiResource('risk-registers', \App\Http\Controllers\Api\RiskRegisterController::class);
    Route::post('/risk-registers/{riskRegister}/review', [\App\Http\Controllers\Api\RiskRegisterController::class, 'review']);
    Route::post('/risk-registers/{riskRegister}/resolve', [\App\Http\Controllers\Api\RiskRegisterController::class, 'resolve']);
    Route::get('/risk-registers/suggestions/generate', [\App\Http\Controllers\Api\RiskRegisterController::class, 'suggestions']);
    Route::get('/risk-registers/statistics/overview', [\App\Http\Controllers\Api\RiskRegisterController::class, 'statistics']);
    
    // Settings routes
    Route::get('/settings', [\App\Http\Controllers\Api\SettingController::class, 'index']);
    Route::put('/settings', [\App\Http\Controllers\Api\SettingController::class, 'update']);
    Route::get('/settings/{key}', [\App\Http\Controllers\Api\SettingController::class, 'show']);
    Route::post('/settings/upload-logo', [\App\Http\Controllers\Api\SettingController::class, 'uploadLogo']);
    Route::post('/settings/upload-favicon', [\App\Http\Controllers\Api\SettingController::class, 'uploadFavicon']);
    
    // Public branding route (logo, favicon, name) - accessible to all authenticated users
    Route::get('/settings/branding', [\App\Http\Controllers\Api\SettingController::class, 'branding']);
    
    // Invoice routes
    Route::apiResource('invoices', \App\Http\Controllers\Api\InvoiceController::class);
    Route::post('/invoices/{invoice}/send', [\App\Http\Controllers\Api\InvoiceController::class, 'send']);
    Route::get('/invoices/statistics/overview', [\App\Http\Controllers\Api\InvoiceController::class, 'statistics']);
    
    // Payment routes
    Route::apiResource('payments', \App\Http\Controllers\Api\PaymentController::class);
    
    // Billable Events routes
    Route::apiResource('billable-events', \App\Http\Controllers\Api\BillableEventController::class);
    Route::post('/billable-events/{billableEvent}/approve', [\App\Http\Controllers\Api\BillableEventController::class, 'approve']);
    Route::post('/billable-events/{billableEvent}/reject', [\App\Http\Controllers\Api\BillableEventController::class, 'reject']);
    Route::post('/billable-events/generate-invoice', [\App\Http\Controllers\Api\BillableEventController::class, 'generateInvoice']);
    Route::post('/billable-events/generate-all-invoices', [\App\Http\Controllers\Api\BillableEventController::class, 'generateAllInvoices']);
    
    // Care Plan Billing Rules routes
    Route::get('/care-plans/{carePlan}/billing-rule', [\App\Http\Controllers\Api\CarePlanBillingRuleController::class, 'show']);
    Route::post('/care-plans/{carePlan}/billing-rule', [\App\Http\Controllers\Api\CarePlanBillingRuleController::class, 'store']);
    Route::delete('/care-plans/{carePlan}/billing-rule', [\App\Http\Controllers\Api\CarePlanBillingRuleController::class, 'destroy']);
    
    // Resident Billing Preferences routes
    Route::get('/residents/{resident}/billing-preferences', [\App\Http\Controllers\Api\ResidentBillingPreferenceController::class, 'show']);
    Route::post('/residents/{resident}/billing-preferences', [\App\Http\Controllers\Api\ResidentBillingPreferenceController::class, 'store']);
    Route::delete('/residents/{resident}/billing-preferences', [\App\Http\Controllers\Api\ResidentBillingPreferenceController::class, 'destroy']);
    
    // Notifications routes
    Route::get('/notifications', [\App\Http\Controllers\Api\NotificationController::class, 'index']);
    Route::get('/notifications/count', [\App\Http\Controllers\Api\NotificationController::class, 'count']);
    Route::put('/notifications/{id}/read', [\App\Http\Controllers\Api\NotificationController::class, 'markAsRead']);
    Route::put('/notifications/read-all', [\App\Http\Controllers\Api\NotificationController::class, 'markAllAsRead']);
    Route::delete('/notifications/{id}', [\App\Http\Controllers\Api\NotificationController::class, 'destroy']);
    
    // Notification Preferences routes
    Route::get('/notification-preferences', [\App\Http\Controllers\Api\NotificationPreferenceController::class, 'index']);
    Route::put('/notification-preferences', [\App\Http\Controllers\Api\NotificationPreferenceController::class, 'update']);
    
    // FAQ routes
    Route::get('/faqs', [\App\Http\Controllers\Api\FaqController::class, 'index']);
    Route::get('/faqs/categories', [\App\Http\Controllers\Api\FaqController::class, 'categories']);
    Route::get('/faqs/admin', [\App\Http\Controllers\Api\FaqController::class, 'adminIndex']); // Admin list (ungrouped)
    Route::post('/faqs', [\App\Http\Controllers\Api\FaqController::class, 'store']);
    Route::put('/faqs/{faq}', [\App\Http\Controllers\Api\FaqController::class, 'update']);
    Route::delete('/faqs/{faq}', [\App\Http\Controllers\Api\FaqController::class, 'destroy']);
    
    // Search routes
    Route::get('/search', [\App\Http\Controllers\Api\SearchController::class, 'search']);
    
    // Dashboard routes
    Route::get('/dashboard/business-admin', [\App\Http\Controllers\Api\DashboardController::class, 'businessAdminStats']);
    Route::get('/dashboard/staff', [\App\Http\Controllers\Api\DashboardController::class, 'staffStats']);
});
