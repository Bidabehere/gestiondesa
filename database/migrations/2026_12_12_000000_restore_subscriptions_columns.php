<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $required = ['company_id', 'plan_id', 'price', 'created_by'];
        foreach ($required as $column) {
            if (! Schema::hasColumn('subscriptions', $column) && DB::table('subscriptions')->exists()) {
                throw new RuntimeException('Cannot restore subscriptions structure while existing rows lack required data.');
            }
        }

        $columns = [
            'company_id' => fn (Blueprint $table) => $table->foreignId('company_id')->constrained()->restrictOnDelete(),
            'plan_id' => fn (Blueprint $table) => $table->foreignId('plan_id')->constrained()->restrictOnDelete(),
            'status' => fn (Blueprint $table) => $table->string('status', 30)->default('pending'),
            'trial_starts_at' => fn (Blueprint $table) => $table->timestamp('trial_starts_at')->nullable(),
            'trial_ends_at' => fn (Blueprint $table) => $table->timestamp('trial_ends_at')->nullable(),
            'current_period_starts_at' => fn (Blueprint $table) => $table->timestamp('current_period_starts_at')->nullable(),
            'current_period_ends_at' => fn (Blueprint $table) => $table->timestamp('current_period_ends_at')->nullable(),
            'canceled_at' => fn (Blueprint $table) => $table->timestamp('canceled_at')->nullable(),
            'price' => fn (Blueprint $table) => $table->decimal('price', 15, 2),
            'currency' => fn (Blueprint $table) => $table->string('currency', 3)->default('ARS'),
            'billing_interval' => fn (Blueprint $table) => $table->string('billing_interval', 20)->default('monthly'),
            'created_by' => fn (Blueprint $table) => $table->foreignId('created_by')->constrained('users')->restrictOnDelete(),
            'notes' => fn (Blueprint $table) => $table->text('notes')->nullable(),
        ];

        foreach ($columns as $name => $addColumn) {
            if (! Schema::hasColumn('subscriptions', $name)) {
                Schema::table('subscriptions', $addColumn);
            }
        }

        foreach ([['company_id', 'status'], ['status', 'trial_ends_at'], ['status', 'current_period_ends_at']] as $columns) {
            if (! Schema::hasIndex('subscriptions', $columns)) {
                Schema::table('subscriptions', fn (Blueprint $table) => $table->index($columns));
            }
        }
    }

    public function down(): void
    {
        // Existing tables may already have these columns.
    }
};
