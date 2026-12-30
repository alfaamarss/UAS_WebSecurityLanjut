<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->unsignedTinyInteger('credits')->default(3);
            $table->foreignId('lecturer_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('lecturer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
