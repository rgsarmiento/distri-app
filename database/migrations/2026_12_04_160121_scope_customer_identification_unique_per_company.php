<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $hasGlobalUnique = !empty(DB::select("SHOW INDEX FROM customer_details WHERE Key_name = 'customer_details_identification_unique'"));
        $hasScopedUnique = !empty(DB::select("SHOW INDEX FROM customer_details WHERE Key_name = 'uniq_cd_company_identification'"));

        Schema::table('customer_details', function (Blueprint $table) use ($hasGlobalUnique, $hasScopedUnique) {
            if ($hasGlobalUnique) {
                $table->dropUnique('customer_details_identification_unique');
            }

            if (!$hasScopedUnique) {
                $table->unique(['company_id', 'identification'], 'uniq_cd_company_identification');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasGlobalUnique = !empty(DB::select("SHOW INDEX FROM customer_details WHERE Key_name = 'customer_details_identification_unique'"));
        $hasScopedUnique = !empty(DB::select("SHOW INDEX FROM customer_details WHERE Key_name = 'uniq_cd_company_identification'"));

        Schema::table('customer_details', function (Blueprint $table) use ($hasGlobalUnique, $hasScopedUnique) {
            if ($hasScopedUnique) {
                $table->dropUnique('uniq_cd_company_identification');
            }

            if (!$hasGlobalUnique) {
                $table->unique('identification', 'customer_details_identification_unique');
            }
        });
    }
};
