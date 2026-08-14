<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('repositories',function(Blueprint $table){$table->id();$table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();$table->string('name',100);$table->string('slug',100);$table->string('description',500)->nullable();$table->string('visibility',10)->default('private');$table->string('default_branch',100)->default('main');$table->timestamps();$table->unique(['owner_id','slug']);}); } public function down(): void {Schema::dropIfExists('repositories');} };
