<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('asaas_customer_id', 80)->nullable()->index()->after('status');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('asaas_subscription_id', 80)->nullable()->index()->after('notes');
        });

        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->string('gateway', 30)->nullable()->after('notes'); // asaas, manual
            $table->string('gateway_payment_id', 80)->nullable()->unique()->after('gateway');
            $table->string('gateway_status', 40)->nullable()->after('gateway_payment_id');
            $table->string('invoice_url', 500)->nullable()->after('gateway_status');
            $table->string('bank_slip_url', 500)->nullable()->after('invoice_url');
            $table->text('pix_qr_code')->nullable()->after('bank_slip_url');
        });

        Schema::create('billing_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 30);
            $table->string('event_id', 120)->nullable();
            $table->string('event_type', 80);
            $table->string('gateway_payment_id', 80)->nullable()->index();
            $table->json('payload');
            $table->string('status', 20)->default('processed'); // processed, ignored, failed
            $table->text('error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_webhook_events');

        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->dropColumn([
                'gateway',
                'gateway_payment_id',
                'gateway_status',
                'invoice_url',
                'bank_slip_url',
                'pix_qr_code',
            ]);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('asaas_subscription_id');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('asaas_customer_id');
        });
    }
};
