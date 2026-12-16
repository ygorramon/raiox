<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDorToFormulariosTable extends Migration
{
    // Resposta original da família sobre dor (antes só a conclusão automática era salva)
    public function up()
    {
        Schema::table('formularios', function (Blueprint $table) {
            $table->string('dor', 1)->nullable();
            $table->string('dor_tipos')->nullable();
            $table->text('dor_outra_descricao')->nullable();
        });
    }

    public function down()
    {
        Schema::table('formularios', function (Blueprint $table) {
            $table->dropColumn(['dor', 'dor_tipos', 'dor_outra_descricao']);
        });
    }
}
