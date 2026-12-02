<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'active_route_id')) {
                $table->foreignId('active_route_id')
                    ->nullable()
                    ->after('company_id')
                    ->constrained('routes')
                    ->nullOnDelete();
            }
        });

        Schema::table('customer_details', function (Blueprint $table) {
            if (!Schema::hasColumn('customer_details', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('route_id');
            }
            if (!Schema::hasColumn('customer_details', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('customer_details', 'visit_order')) {
                $table->integer('visit_order')->nullable()->after('longitude');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'active_route_id')) {
                $table->dropForeign(['active_route_id']);
                $table->dropColumn('active_route_id');
            }
        });

        Schema::table('customer_details', function (Blueprint $table) {
            $columns = ['latitude', 'longitude', 'visit_order'];
            foreach ($columns as $column) {
                if (Schema::hasColumn('customer_details', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
