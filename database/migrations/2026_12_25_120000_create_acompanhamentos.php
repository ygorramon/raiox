<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fase 4: ficha breve de acompanhamento depois da orientação (páginas 14, 15 e 17 do documento D7)
class CreateAcompanhamentos extends Migration
{
    public function up()
    {
        // Uma rodada por versão do plano; a revisora abre, a família preenche
        Schema::create('acompanhamentos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('challenge_id')->index();
            $table->unsignedInteger('rodada');
            $table->string('plano_versao', 120);
            $table->text('ajuste')->nullable();
            // Pergunta D0, com origem, data, versão e marca de relato tardio
            $table->longText('d0')->nullable();
            // aberto | encerrado
            $table->string('status', 20)->default('aberto');
            $table->unsignedBigInteger('aberto_por')->nullable();
            $table->unsignedBigInteger('encerrado_por')->nullable();
            $table->timestamp('encerrado_em')->nullable();
            $table->timestamps();
        });

        // Uma linha por noite (1 a 7): reenviar atualiza a mesma linha; a anterior vai para as versões
        Schema::create('acompanhamento_noites', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('acompanhamento_id')->index();
            $table->unsignedTinyInteger('noite');
            $table->date('data');
            $table->longText('dados');
            $table->timestamps();
            $table->unique(['acompanhamento_id', 'noite']);
        });

        // Retornos dos dias 4 e 7: descanso (família) e decisão (painel)
        Schema::create('acompanhamento_retornos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('acompanhamento_id')->index();
            $table->unsignedTinyInteger('dia');
            $table->longText('descanso')->nullable();
            $table->timestamp('respondido_em')->nullable();
            $table->string('decisao', 30)->nullable();
            $table->text('decisao_nota')->nullable();
            $table->unsignedBigInteger('decidido_por')->nullable();
            $table->timestamp('decidido_em')->nullable();
            $table->timestamps();
            $table->unique(['acompanhamento_id', 'dia']);
        });

        // Valor anterior de cada correção (D0, noite, descanso, decisão)
        Schema::create('acompanhamento_versoes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('acompanhamento_id')->index();
            // d0 | noite | descanso | decisao
            $table->string('tipo', 20);
            $table->unsignedTinyInteger('ref')->nullable();
            $table->longText('dados');
            // familia ou o id do usuário do painel
            $table->string('autor', 30);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('acompanhamento_versoes');
        Schema::dropIfExists('acompanhamento_retornos');
        Schema::dropIfExists('acompanhamento_noites');
        Schema::dropIfExists('acompanhamentos');
    }
}
