<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRascunhoAndVersoesToChallenges extends Migration
{
    // A versão entregue à mãe (resposta_*) só muda quando um rascunho é aprovado
    public function up()
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->longText('rascunho_texto')->nullable();
            $table->string('rascunho_arquivo')->nullable();
            $table->string('rascunho_arquivo_nome')->nullable();
            $table->unsignedInteger('rascunho_por')->nullable();
            $table->dateTime('rascunho_em')->nullable();
            $table->unsignedInteger('resposta_aprovada_por')->nullable();
        });

        Schema::create('analise_versoes', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('challenge_id')->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('acao', 20);
            $table->longText('texto')->nullable();
            $table->string('arquivo')->nullable();
            $table->string('arquivo_nome')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('analise_versoes');

        Schema::table('challenges', function (Blueprint $table) {
            $table->dropColumn(['rascunho_texto', 'rascunho_arquivo', 'rascunho_arquivo_nome', 'rascunho_por', 'rascunho_em', 'resposta_aprovada_por']);
        });
    }
}
