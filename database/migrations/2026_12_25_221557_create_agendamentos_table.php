<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agendamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('titulo', 120);
            $table->text('descricao')->nullable();
            $table->dateTime('inicio');
            $table->dateTime('fim');
            $table->timestamps();

            // A listagem e a checagem de sobreposição sempre filtram por dono e período.
            $table->index(['user_id', 'inicio', 'fim']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agendamentos');
    }
};
