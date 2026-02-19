<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('hostname')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('type'); // ServerType enum
            $table->string('api_key')->unique(); // SHA-256 hash
            $table->string('agent_version')->nullable();
            $table->json('modules')->nullable();
            $table->unsignedInteger('report_frequency')->default(5); // minutes
            $table->string('status')->default('offline'); // ServerStatus enum
            $table->timestamp('last_report_at')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('servers');
    }
};
