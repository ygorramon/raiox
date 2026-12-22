<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D7 C4: o que a família já faz ou já tentou, uma vez por desafio, com as versões anteriores
class AddHistoricoEstrategiasToChallenges extends Migration
{
    public function up()
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->longText('historico_estrategias')->nullable();
        });
    }

    public function down()
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->dropColumn('historico_estrategias');
        });
    }
}
