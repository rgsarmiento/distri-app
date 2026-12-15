<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->string('delivery_status', 24);
            $table->string('payment_status', 24)->nullable();
            $table->decimal('amount_received', 12, 2)->nullable();
            $table->text('observation')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'delivery_status']);
        });

        Schema::create('order_delivery_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_delivery_id')->constrained('order_deliveries')->cascadeOnDelete();
            $table->string('delivery_status', 24);
            $table->string('payment_status', 24)->nullable();
            $table->decimal('amount_received', 12, 2)->nullable();
            $table->text('observation')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_delivery_events');
        Schema::dropIfExists('order_deliveries');
    }
};
