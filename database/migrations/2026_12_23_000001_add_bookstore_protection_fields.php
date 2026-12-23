<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique()->after('email');
            $table->boolean('is_active')->default(true)->after('is_admin');
        });

        Schema::table('books', function (Blueprint $table) {
            $table->string('private_file')->nullable()->after('bk_link');
            $table->string('nigerian_price_currency')->default('NGN')->after('bk_amount');
            $table->string('international_price_currency')->default('USD')->after('nigerian_price_currency');
            $table->decimal('international_price', 10, 2)->nullable()->after('international_price_currency');
            $table->boolean('regional_licensing_enabled')->default(true)->after('international_price');
            $table->unsignedInteger('max_devices')->default(3)->after('regional_licensing_enabled');
            $table->unsignedInteger('max_simultaneous_sessions')->default(2)->after('max_devices');
        });

        Schema::table('book_orders', function (Blueprint $table) {
            $table->string('purchase_country')->nullable()->after('location');
            $table->string('transaction_currency', 3)->default('NGN')->after('purchase_country');
            $table->string('license_region')->default('nigerian')->after('transaction_currency');
            $table->string('order_reference')->nullable()->unique()->after('paystack_reference');
            $table->timestamp('revoked_at')->nullable()->after('order_reference');
        });

        Schema::create('book_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event');
            $table->string('ip_address', 45)->nullable();
            $table->string('country')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('session_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('book_reading_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('country')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('last_activity_at');
            $table->timestamp('terminated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_reading_sessions');
        Schema::dropIfExists('book_access_logs');
        Schema::table('book_orders', function (Blueprint $table) {
            $table->dropUnique(['order_reference']);
            $table->dropColumn(['purchase_country', 'transaction_currency', 'license_region', 'order_reference', 'revoked_at']);
        });
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn(['private_file', 'nigerian_price_currency', 'international_price_currency', 'international_price', 'regional_licensing_enabled', 'max_devices', 'max_simultaneous_sessions']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'is_active']);
        });
    }
};
