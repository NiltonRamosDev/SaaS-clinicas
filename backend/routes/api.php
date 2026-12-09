<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AsaasWebhookController;
use App\Http\Controllers\Api\FinancialAccountController;
use App\Http\Controllers\Api\FinancialReportController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\ManagementReportController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\MedicalRecordAttachmentController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\PaymentMethodController;
use App\Http\Controllers\Api\PlatformSaasController;
use App\Http\Controllers\Api\ProfessionalController;
use App\Http\Controllers\Api\PublicOnboardingController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SpecialtyController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\UnitController;
use App\Http\Controllers\Api\UserController;
use App\Support\TenantUserPayload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Healthcheck público para monitoramento/load balancer (não expõe segredos)
Route::get('/health', HealthController::class);

// Catálogo público de planos para a Landing Page e Auto-cadastro
Route::get('/public/plans', [PublicOnboardingController::class, 'plans']);

// Webhook Asaas (autenticado pelo header asaas-access-token)
Route::post('/webhooks/asaas', AsaasWebhookController::class);

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/user', function (Request $request) {
        return response()->json(TenantUserPayload::build($request->user()));
    });

    // Assinatura da organização (acessível mesmo quando suspensa para consulta e pagamento de regularização)
    Route::get('/subscription', [SubscriptionController::class, 'showCurrent'])
        ->middleware('permission:subscription.view|organization.view');
    Route::post('/subscription/checkout', [SubscriptionController::class, 'checkout'])
        ->middleware('permission:subscription.view|organization.view');

    // Rotas operacionais exigem assinatura não suspensa/cancelada
    Route::middleware(['subscription.active'])->group(function () {
        // Organização (auto-gestão do tenant e administração controlada)
    Route::get('/organization', [OrganizationController::class, 'showCurrent'])
        ->middleware('permission:organization.view');
    Route::put('/organization', [OrganizationController::class, 'updateCurrent'])
        ->middleware('permission:organization.update');

    Route::get('/organizations', [OrganizationController::class, 'index'])
        ->middleware('permission:organization.view');
    Route::post('/organizations', [OrganizationController::class, 'store']);
    Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])
        ->middleware('permission:organization.view');
    Route::put('/organizations/{organization}', [OrganizationController::class, 'update'])
        ->middleware('permission:organization.update');

    // Unidades
    Route::get('/units', [UnitController::class, 'index'])
        ->middleware('permission:units.view|users.view|users.create|users.update|users.manage_units');
    Route::post('/units', [UnitController::class, 'store'])
        ->middleware('permission:units.create');
    Route::get('/units/{unit}', [UnitController::class, 'show'])
        ->middleware('permission:units.view');
    Route::put('/units/{unit}', [UnitController::class, 'update'])
        ->middleware('permission:units.update');

    // Perfis e permissões
    Route::get('/permissions', [RoleController::class, 'permissions'])
        ->middleware('permission:roles.view|roles.create|roles.update');
    Route::get('/roles', [RoleController::class, 'index'])
        ->middleware('permission:roles.view|users.view|users.create|users.update');
    Route::post('/roles', [RoleController::class, 'store'])
        ->middleware('permission:roles.create');
    Route::get('/roles/{role}', [RoleController::class, 'show'])
        ->middleware('permission:roles.view');
    Route::put('/roles/{role}', [RoleController::class, 'update'])
        ->middleware('permission:roles.update');

    // Usuários e vínculos com unidades
    Route::get('/users', [UserController::class, 'index'])
        ->middleware('permission:users.view|units.create|units.update');
    Route::post('/users', [UserController::class, 'store'])
        ->middleware('permission:users.create');
    Route::get('/users/{user}', [UserController::class, 'show'])
        ->middleware('permission:users.view');
    Route::put('/users/{user}', [UserController::class, 'update'])
        ->middleware('permission:users.update');
    Route::put('/users/{user}/units', [UserController::class, 'syncUnits'])
        ->middleware('permission:users.manage_units|users.update');

    // Pacientes (exige unidade vinculada ativa + permissão específica)
    Route::middleware(['unit.access'])->group(function () {
        Route::get('/patients', [PatientController::class, 'index'])
            ->middleware('permission:patients.view');
        Route::post('/patients', [PatientController::class, 'store'])
            ->middleware('permission:patients.create');
        Route::get('/patients/{patient}', [PatientController::class, 'show'])
            ->middleware('permission:patients.view');
        Route::put('/patients/{patient}', [PatientController::class, 'update'])
            ->middleware('permission:patients.update');

        // Salas por unidade
        Route::get('/rooms', [RoomController::class, 'index'])
            ->middleware('permission:rooms.view|appointments.view|appointments.create|appointments.update');
        Route::post('/rooms', [RoomController::class, 'store'])
            ->middleware('permission:rooms.create');
        Route::get('/rooms/{room}', [RoomController::class, 'show'])
            ->middleware('permission:rooms.view');
        Route::put('/rooms/{room}', [RoomController::class, 'update'])
            ->middleware('permission:rooms.update');

        // Agenda e agendamentos
        Route::get('/appointments', [AppointmentController::class, 'index'])
            ->middleware('permission:appointments.view');
        Route::get('/appointments/availability', [AppointmentController::class, 'availability'])
            ->middleware('permission:appointments.view|appointments.create|appointments.update');
        Route::post('/appointments', [AppointmentController::class, 'store'])
            ->middleware('permission:appointments.create');
        Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])
            ->middleware('permission:appointments.view');
        Route::put('/appointments/{appointment}', [AppointmentController::class, 'update'])
            ->middleware('permission:appointments.update');
        Route::post('/appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])
            ->middleware('permission:appointments.update');
        Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])
            ->middleware('permission:appointments.update');
        Route::post('/appointments/{appointment}/check-in', [AppointmentController::class, 'checkIn'])
            ->middleware('permission:appointments.update');
        Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
            ->middleware('permission:appointments.update');
        Route::post('/appointments/{appointment}/no-show', [AppointmentController::class, 'noShow'])
            ->middleware('permission:appointments.update');
        Route::post('/appointments/{appointment}/start-attendance', [AppointmentController::class, 'startAttendance'])
            ->middleware('permission:appointments.attend');
        Route::post('/appointments/{appointment}/complete', [AppointmentController::class, 'complete'])
            ->middleware('permission:appointments.attend');

        // Atendimento e prontuário eletrônico (sigilo reforçado e auditoria LGPD)
        Route::get('/patients/{patient}/medical-records', [MedicalRecordController::class, 'patientHistory'])
            ->middleware('permission:medical_records.view');
        Route::get('/patients/{patient}/medical-record-audits', [MedicalRecordController::class, 'patientAudits'])
            ->middleware('permission:medical_records.audit');

        Route::post('/medical-records', [MedicalRecordController::class, 'store'])
            ->middleware('permission:medical_records.create');
        Route::get('/medical-records/{medicalRecord}', [MedicalRecordController::class, 'show'])
            ->middleware('permission:medical_records.view');
        Route::put('/medical-records/{medicalRecord}', [MedicalRecordController::class, 'update'])
            ->middleware('permission:medical_records.update');
        Route::post('/medical-records/{medicalRecord}/finalize', [MedicalRecordController::class, 'finalize'])
            ->middleware('permission:medical_records.finalize');
        Route::get('/medical-records/{medicalRecord}/audits', [MedicalRecordController::class, 'audits'])
            ->middleware('permission:medical_records.audit');

        // Anexos clínicos privados
        Route::post('/medical-records/{medicalRecord}/attachments', [MedicalRecordAttachmentController::class, 'store'])
            ->middleware('permission:medical_records.attachments');
        Route::get('/medical-records/{medicalRecord}/attachments/{attachment}/download', [MedicalRecordAttachmentController::class, 'download'])
            ->middleware('permission:medical_records.attachments');
        Route::delete('/medical-records/{medicalRecord}/attachments/{attachment}', [MedicalRecordAttachmentController::class, 'destroy'])
            ->middleware('permission:medical_records.attachments');
    });

    // Especialidades
    Route::get('/specialties', [SpecialtyController::class, 'index'])
        ->middleware('permission:specialties.view|professionals.view|professionals.create|professionals.update|services.view|services.create|services.update');
    Route::post('/specialties', [SpecialtyController::class, 'store'])
        ->middleware('permission:specialties.create');
    Route::get('/specialties/{specialty}', [SpecialtyController::class, 'show'])
        ->middleware('permission:specialties.view');
    Route::put('/specialties/{specialty}', [SpecialtyController::class, 'update'])
        ->middleware('permission:specialties.update');

    // Serviços e procedimentos
    Route::get('/services', [ServiceController::class, 'index'])
        ->middleware('permission:services.view|professionals.view|professionals.create|professionals.update|appointments.view|appointments.create|appointments.update');
    Route::post('/services', [ServiceController::class, 'store'])
        ->middleware('permission:services.create');
    Route::get('/services/{service}', [ServiceController::class, 'show'])
        ->middleware('permission:services.view');
    Route::put('/services/{service}', [ServiceController::class, 'update'])
        ->middleware('permission:services.update');

    // Profissionais e grade de horários
    Route::get('/professionals', [ProfessionalController::class, 'index'])
        ->middleware('permission:professionals.view|appointments.view|appointments.create|appointments.update|services.create|services.update');
    Route::post('/professionals', [ProfessionalController::class, 'store'])
        ->middleware('permission:professionals.create');
    Route::get('/professionals/{professional}', [ProfessionalController::class, 'show'])
        ->middleware('permission:professionals.view');
    Route::put('/professionals/{professional}', [ProfessionalController::class, 'update'])
        ->middleware('permission:professionals.update');
    Route::get('/professionals/{professional}/schedules', [ProfessionalController::class, 'schedules'])
        ->middleware('permission:professionals.view|appointments.view|appointments.create');
    Route::put('/professionals/{professional}/schedules', [ProfessionalController::class, 'syncSchedules'])
        ->middleware('permission:professionals.update');

    // Formas de pagamento
    Route::get('/payment-methods', [PaymentMethodController::class, 'index'])
        ->middleware('permission:finance.view|finance.create|finance.settle');
    Route::post('/payment-methods', [PaymentMethodController::class, 'store'])
        ->middleware('permission:finance.update');
    Route::put('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])
        ->middleware('permission:finance.update');

    // Notificações (histórico de envios e reenvio)
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->middleware('permission:notifications.view|notifications.manage');
    Route::post('/notifications/{notification}/retry', [NotificationController::class, 'retry'])
        ->middleware('permission:notifications.manage');

    // Contas financeiras (a receber / a pagar)
    Route::middleware(['unit.access'])->group(function () {
        Route::get('/financial-accounts', [FinancialAccountController::class, 'index'])
            ->middleware('permission:finance.view');
        Route::post('/financial-accounts', [FinancialAccountController::class, 'store'])
            ->middleware('permission:finance.create');
        Route::get('/financial-accounts/{financialAccount}', [FinancialAccountController::class, 'show'])
            ->middleware('permission:finance.view');
        Route::put('/financial-accounts/{financialAccount}', [FinancialAccountController::class, 'update'])
            ->middleware('permission:finance.update');
        Route::post('/financial-accounts/{financialAccount}/cancel', [FinancialAccountController::class, 'cancel'])
            ->middleware('permission:finance.update');
        Route::post('/financial-accounts/{financialAccount}/settle', [FinancialAccountController::class, 'settle'])
            ->middleware('permission:finance.settle');

        // Relatórios financeiros
        Route::get('/financial-reports/summary', [FinancialReportController::class, 'summary'])
            ->middleware('permission:finance.reports|finance.view');
        Route::get('/financial-reports/transactions', [FinancialReportController::class, 'transactions'])
            ->middleware('permission:finance.reports|finance.view');

        // Relatórios e indicadores gerenciais
        Route::get('/reports/overview', [ManagementReportController::class, 'overview'])
            ->middleware('permission:reports.view|dashboard.view');
        Route::get('/reports/occupancy', [ManagementReportController::class, 'occupancy'])
            ->middleware('permission:reports.view');
        Route::get('/reports/units', [ManagementReportController::class, 'units'])
            ->middleware('permission:reports.view');
    });
    }); // fim subscription.active
});

// Painel Administrativo do Fornecedor SaaS (exclusivo super_admin)
Route::middleware(['auth:sanctum', 'super.admin'])->prefix('platform')->group(function () {
    Route::get('/overview', [PlatformSaasController::class, 'overview']);

    Route::get('/plans', [PlatformSaasController::class, 'listPlans']);
    Route::post('/plans', [PlatformSaasController::class, 'storePlan']);
    Route::put('/plans/{plan}', [PlatformSaasController::class, 'updatePlan']);

    Route::get('/subscriptions', [PlatformSaasController::class, 'listSubscriptions']);
    Route::put('/subscriptions/{subscription}/plan', [PlatformSaasController::class, 'changePlan']);
    Route::post('/subscriptions/{subscription}/suspend', [PlatformSaasController::class, 'suspendSubscription']);
    Route::post('/subscriptions/{subscription}/reactivate', [PlatformSaasController::class, 'reactivateSubscription']);
    Route::post('/subscriptions/{subscription}/invoices', [PlatformSaasController::class, 'storeInvoice']);

    Route::post('/invoices/{invoice}/pay', [PlatformSaasController::class, 'payInvoice']);
    Route::post('/invoices/{invoice}/asaas-charge', [PlatformSaasController::class, 'generateAsaasCharge']);
    Route::post('/billing/process-overdue', [PlatformSaasController::class, 'processOverdue']);
});
