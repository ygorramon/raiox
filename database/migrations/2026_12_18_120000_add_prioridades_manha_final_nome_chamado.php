<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Itens 09, 10 e 16: nome do bebê confirmado, prioridades da família e manhã após o Dia 7
class AddPrioridadesManhaFinalNomeChamado extends Migration
{
    public function up()
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->text('prioridades')->nullable();
            $table->string('manha_final', 5)->nullable();
            $table->boolean('manha_final_desconhecida')->default(false);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('nome_chamado', 80)->nullable();
        });
    }

    public function down()
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->dropColumn(['prioridades', 'manha_final', 'manha_final_desconhecida']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('nome_chamado');
        });
    }
}
