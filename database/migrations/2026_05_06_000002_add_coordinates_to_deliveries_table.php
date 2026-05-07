<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // current_lat and current_lng are already in the Delivery model fillable
        // but may not be in the table — add them if they don't exist
        if (!Schema::hasColumn('deliveries', 'current_lat')) {
            Schema::table('deliveries', function (Blueprint $table) {
                $table->decimal('current_lat', 10, 7)->nullable()->after('proof_image');
                $table->decimal('current_lng', 10, 7)->nullable()->after('current_lat');
            });
        }
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            if (Schema::hasColumn('deliveries', 'current_lat')) {
                $table->dropColumn(['current_lat', 'current_lng']);
            }
        });
    }
};
