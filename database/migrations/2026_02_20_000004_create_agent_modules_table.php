<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_modules', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('version');
            $table->text('script_content');
            $table->string('checksum'); // SHA-256
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_modules');
    }
};
