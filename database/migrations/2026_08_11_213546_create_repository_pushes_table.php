<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repository_pushes', function (Blueprint $table) {
            $table->id();

            $table
                ->foreignId('repository_id')
                ->constrained()
                ->cascadeOnDelete();

            $table
                ->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('branch', 200);
            $table->string('commit_hash', 64);
            $table->string('previous_hash', 64)->nullable();

            $table->timestamps();

            $table->index([
                'repository_id',
                'branch',
            ]);

            $table->index([
                'repository_id',
                'commit_hash',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repository_pushes');
    }
};