<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->timestamp('reported_at');
            $table->timestamps();

            $table->index(['server_id', 'reported_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_reports');
    }
};
