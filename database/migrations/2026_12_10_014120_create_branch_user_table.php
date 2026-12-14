<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_user', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('user_id');

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(['branch_id', 'user_id']);

            $table->foreign(['company_id', 'user_id'])
                ->references(['company_id', 'user_id'])
                ->on('company_user')
                ->cascadeOnDelete();

            $table->foreign(['company_id', 'branch_id'])
                ->references(['company_id', 'id'])
                ->on('branches')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user');
    }
};
