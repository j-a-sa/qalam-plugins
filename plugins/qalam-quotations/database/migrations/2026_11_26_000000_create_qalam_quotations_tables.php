<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_quotation_products', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 200);
            $table->string('name_en', 200)->nullable();
            $table->string('sku', 80)->nullable()->index();
            $table->string('unit_ar', 40)->nullable();
            $table->string('unit_en', 40)->nullable();
            $table->decimal('price', 14, 2)->default(0);
            $table->boolean('taxable')->default(true);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('store_product_id')->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_quotations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->date('issue_date');
            $table->date('valid_until')->nullable();
            $table->string('subject_ar', 200)->nullable();
            $table->string('subject_en', 200)->nullable();
            $table->string('customer_name', 160);
            $table->string('customer_company', 200)->nullable();
            $table->string('customer_vat', 20)->nullable();
            $table->string('customer_cr', 20)->nullable();
            $table->string('customer_phone', 25)->nullable();
            $table->string('customer_email', 160)->nullable();
            $table->string('customer_address', 300)->nullable();
            $table->boolean('prices_include_vat')->default(false);
            $table->decimal('vat_rate', 5, 2)->default(15);
            $table->unsignedBigInteger('gross')->default(0);
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->text('notes_ar')->nullable();
            $table->text('notes_en')->nullable();
            $table->text('terms_ar')->nullable();
            $table->text('terms_en')->nullable();
            $table->json('display')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained('qalam_quotations')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->string('name_ar', 200)->nullable();
            $table->string('name_en', 200)->nullable();
            $table->text('description')->nullable();
            $table->string('sku', 80)->nullable();
            $table->string('unit_ar', 40)->nullable();
            $table->string('unit_en', 40)->nullable();
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->boolean('taxable')->default(true);
            $table->unsignedBigInteger('line_discount')->default(0);
            $table->unsignedBigInteger('line_vat')->default(0);
            $table->unsignedBigInteger('line_total')->default(0);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_quotation_items');
        Schema::dropIfExists('qalam_quotations');
        Schema::dropIfExists('qalam_quotation_products');
    }
};
