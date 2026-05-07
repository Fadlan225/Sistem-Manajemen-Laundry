<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable()->after('operator_id');
            $table->decimal('distance_metres', 10, 2)->nullable()->after('branch_id');
            $table->integer('ongkir')->default(0)->after('distance_metres');
            $table->decimal('pickup_lat', 10, 7)->nullable()->after('ongkir');
            $table->decimal('pickup_lng', 10, 7)->nullable()->after('pickup_lat');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['branch_id', 'distance_metres', 'ongkir', 'pickup_lat', 'pickup_lng']);
        });
    }
};
