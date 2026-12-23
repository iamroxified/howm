<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('book_orders', function (Blueprint $table) {
            $table->string('payment_provider')->default('paystack')->after('status');
            $table->string('provider_reference')->nullable()->after('paystack_reference');
        });
    }

    public function down(): void
    {
        Schema::table('book_orders', function (Blueprint $table) {
            $table->dropColumn(['payment_provider', 'provider_reference']);
        });
    }
};
