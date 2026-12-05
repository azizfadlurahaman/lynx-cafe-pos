<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('cafe_name')->default('LYNX.id Cafe');
            $table->string('tagline')->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('logo_path')->nullable();
            $table->decimal('tax_rate', 5, 2)->default(10.00);
            $table->decimal('service_charge_rate', 5, 2)->default(0.00);
            $table->string('currency', 10)->default('IDR');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->text('receipt_header')->nullable();
            $table->text('receipt_footer')->nullable();
            $table->boolean('kitchen_require_paid_qris')->default(true);
            $table->boolean('auto_deduct_inventory')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->string('group', 50)->default('general')->index();
            $table->timestamps();
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('device_uuid')->unique();
            $table->string('name', 120);
            $table->enum('platform', ['android_tablet', 'ipad', 'web', 'other'])->default('android_tablet');
            $table->string('device_model', 120)->nullable();
            $table->string('app_version', 40)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_sync_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tables', function (Blueprint $table) {
            $table->id();
            $table->string('table_number', 30)->unique();
            $table->string('name', 100);
            $table->unsignedInteger('capacity')->default(4);
            $table->string('zone', 60)->nullable();
            $table->enum('status', ['available', 'occupied', 'ordering'])->default('available')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('table_qr_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('table_id')->constrained('tables')->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('generated_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('table_qr_tokens');
        Schema::dropIfExists('tables');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('business_settings');
    }
};
