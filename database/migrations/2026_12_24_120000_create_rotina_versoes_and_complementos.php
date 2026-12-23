<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fase 3: versão anterior de cada dia (T32) e pedidos de complemento à família (página 8, T6)
class CreateRotinaVersoesAndComplementos extends Migration
{
    public function up()
    {
        Schema::create('rotina_versoes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('rotina_id')->index();
            $table->unsignedBigInteger('challenge_id')->index();
            $table->string('day', 10);
            // Valores do dia ANTES da alteração, como estavam gravados
            $table->longText('dados');
            // diario (reenvio pela família) ou complemento
            $table->string('origem', 20);
            $table->unsignedBigInteger('complemento_id')->nullable();
            $table->timestamps();
        });

        Schema::create('complementos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('challenge_id')->index();
            // Revisor que pediu
            $table->unsignedBigInteger('user_id')->nullable();
            $table->longText('itens');
            $table->longText('respostas')->nullable();
            // aberto, respondido ou cancelado
            $table->string('status', 20)->default('aberto');
            $table->timestamp('respondido_em')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('complementos');
        Schema::dropIfExists('rotina_versoes');
    }
}
