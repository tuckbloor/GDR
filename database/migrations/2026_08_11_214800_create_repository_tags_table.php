<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repository_tags', function (Blueprint $table) {
            $table->id();

            $table
                ->foreignId('repository_id')
                ->constrained()
                ->cascadeOnDelete();

            $table
                ->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('name', 200);
            $table->string('commit_hash', 64);

            $table->timestamps();

            $table->unique([
                'repository_id',
                'name',
            ]);

            $table->index([
                'repository_id',
                'commit_hash',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repository_tags');
    }
};