<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_invoice_egs', function (Blueprint $table) {
            $table->id();
            $table->string('environment', 20)->unique();
            $table->uuid('serial');
            $table->string('invoice_types', 4)->default('1100');
            $table->text('private_key')->nullable();
            $table->text('csr')->nullable();
            $table->text('compliance_token')->nullable();
            $table->text('compliance_secret')->nullable();
            $table->string('compliance_request_id', 64)->nullable();
            $table->text('production_token')->nullable();
            $table->text('production_secret')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('onboarded_at')->nullable();
            $table->unsignedBigInteger('icv')->default(0);
            $table->string('last_hash', 100)->nullable();
            $table->json('checks')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('last')->default(0);
            $table->unique(['kind', 'year']);
        });

        Schema::create('qalam_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique();
            $table->string('kind', 10)->default('invoice')->index();
            $table->string('scope', 12)->default('standard');
            $table->string('mode', 10)->nullable();
            $table->string('status', 12)->default('draft')->index();
            $table->string('zatca_status', 12)->nullable()->index();
            $table->date('issue_date')->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->date('supply_date')->nullable();
            $table->date('supply_end_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('payment_means', 4)->default('10');
            $table->foreignId('original_id')->nullable()->index();
            $table->string('original_number', 60)->nullable();
            $table->date('original_date')->nullable();
            $table->string('reason', 1000)->nullable();
            $table->string('customer_name', 200)->nullable();
            $table->string('customer_vat', 20)->nullable();
            $table->string('customer_id_scheme', 4)->nullable();
            $table->string('customer_id_number', 40)->nullable();
            $table->string('customer_street', 120)->nullable();
            $table->string('customer_building', 10)->nullable();
            $table->string('customer_additional', 10)->nullable();
            $table->string('customer_district', 120)->nullable();
            $table->string('customer_city', 80)->nullable();
            $table->string('customer_postal', 10)->nullable();
            $table->string('customer_country', 2)->default('SA');
            $table->string('customer_phone', 25)->nullable();
            $table->string('customer_email', 160)->nullable();
            $table->boolean('prices_include_vat')->default(false);
            $table->decimal('vat_rate', 5, 2)->default(15);
            $table->unsignedBigInteger('gross')->default(0);
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->bigInteger('rounding')->default(0);
            $table->text('notes_ar')->nullable();
            $table->text('notes_en')->nullable();
            $table->text('terms_ar')->nullable();
            $table->text('terms_en')->nullable();
            $table->json('display')->nullable();
            $table->json('seller')->nullable();
            $table->uuid('uuid')->nullable()->unique();
            $table->unsignedBigInteger('icv')->nullable();
            $table->string('pih', 100)->nullable();
            $table->string('hash', 100)->nullable();
            $table->text('qr')->nullable();
            $table->longText('xml')->nullable();
            $table->foreignId('egs_id')->nullable()->index();
            $table->string('environment', 20)->nullable();
            $table->json('zatca_messages')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedBigInteger('quotation_id')->nullable()->index();
            $table->unsignedBigInteger('store_order_id')->nullable()->index();
            $table->string('reference', 60)->nullable();
            $table->string('public_token', 48)->nullable()->unique();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->foreignId('issued_by')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('qalam_invoices')->cascadeOnDelete();
            $table->string('name_ar', 200)->nullable();
            $table->string('name_en', 200)->nullable();
            $table->text('description')->nullable();
            $table->string('sku', 80)->nullable();
            $table->string('unit_ar', 40)->nullable();
            $table->string('unit_en', 40)->nullable();
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->string('tax_category', 1)->default('S');
            $table->string('exemption_code', 20)->nullable();
            $table->string('exemption_reason', 300)->nullable();
            $table->decimal('price_net', 18, 6)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->unsignedBigInteger('line_gross')->default(0);
            $table->unsignedBigInteger('line_discount')->default(0);
            $table->unsignedBigInteger('line_net')->default(0);
            $table->unsignedBigInteger('line_vat')->default(0);
            $table->unsignedBigInteger('line_total')->default(0);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_invoice_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->nullable()->index();
            $table->foreignId('egs_id')->nullable()->index();
            $table->string('action', 20);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('result', 30)->nullable();
            $table->json('response')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('qalam_invoices') && \Illuminate\Support\Facades\DB::table('qalam_invoices')->where('status', 'issued')->exists()) {
            return;
        }

        Schema::dropIfExists('qalam_invoice_submissions');
        Schema::dropIfExists('qalam_invoice_items');
        Schema::dropIfExists('qalam_invoices');
        Schema::dropIfExists('qalam_invoice_sequences');
        Schema::dropIfExists('qalam_invoice_egs');
    }
};
