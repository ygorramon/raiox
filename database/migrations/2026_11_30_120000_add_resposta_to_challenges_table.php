<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRespostaToChallengesTable extends Migration
{
    public function up()
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->longText('resposta_texto')->nullable();
            $table->string('resposta_arquivo')->nullable();
            $table->string('resposta_arquivo_nome')->nullable();
            $table->dateTime('resposta_liberada_em')->nullable();
        });
    }

    public function down()
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->dropColumn(['resposta_texto', 'resposta_arquivo', 'resposta_arquivo_nome', 'resposta_liberada_em']);
        });
    }
}
