<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Item 09: cadastros já existentes continuam vendo o primeiro nome, com a grafia de hoje.
// A confirmação de grafia vale só para cadastros novos e para quem alterar o nome.
class PreencherNomeChamadoExistentes extends Migration
{
    public function up()
    {
        DB::table('clients')->whereNull('nome_chamado')->whereNotNull('nameBaby')
            ->select('id', 'nameBaby')
            // Por id: o filtro muda a cada lote, e chunk() comum pularia registros
            ->chunkById(500, function ($clientes) {
                foreach ($clientes as $c) {
                    $partes = preg_split('/\s+/u', trim($c->nameBaby));
                    $primeiro = $partes ? mb_substr($partes[0], 0, 80) : '';
                    if ($primeiro !== '') {
                        DB::table('clients')->where('id', $c->id)->update(['nome_chamado' => $primeiro]);
                    }
                }
            });
    }

    public function down()
    {
        // Sem volta automática: não há como distinguir os nomes preenchidos aqui dos confirmados depois
    }
}
