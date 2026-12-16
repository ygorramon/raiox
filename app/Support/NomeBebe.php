<?php

namespace App\Support;

// Item 09: confirmar o nome do bebê sem constranger.
// Nunca troca o nome sozinho: só sugere e pergunta uma vez.
class NomeBebe
{
    // Nomes frequentes no Brasil; servem só para decidir se vale perguntar a grafia
    const COMUNS = [
        'miguel', 'arthur', 'gael', 'theo', 'heitor', 'ravi', 'davi', 'bernardo', 'noah', 'gabriel', 'samuel',
        'pedro', 'anthony', 'isaac', 'benicio', 'benjamin', 'matheus', 'lucas', 'joaquim', 'nicolas', 'lucca',
        'luca', 'lorenzo', 'henrique', 'joao', 'rafael', 'henry', 'murilo', 'levi', 'guilherme', 'vicente',
        'felipe', 'bryan', 'matteo', 'bento', 'gustavo', 'pietro', 'daniel', 'lucca', 'enzo', 'antonio',
        'caua', 'leonardo', 'emanuel', 'eduardo', 'otavio', 'vinicius', 'mateus', 'thiago', 'rodrigo',
        'bruno', 'carlos', 'jose', 'paulo', 'marcos', 'andre', 'diego', 'fernando', 'ricardo', 'leandro',
        'caio', 'yuri', 'ian', 'kaique', 'kaue', 'erick', 'luan', 'igor', 'ygor', 'icaro', 'raul', 'renan',
        'vitor', 'victor', 'joshua', 'lorenzo', 'apollo', 'dom', 'josue', 'elias', 'calebe', 'asafe', 'ezequiel',
        'helena', 'alice', 'laura', 'maria', 'valentina', 'heloisa', 'livia', 'cecilia', 'maite', 'eloa',
        'liz', 'manuela', 'aurora', 'sophia', 'sofia', 'isabella', 'isabela', 'antonella', 'lorena', 'julia',
        'luiza', 'luisa', 'beatriz', 'mariana', 'ana', 'clara', 'lara', 'marina', 'esther', 'ester', 'agatha',
        'catarina', 'olivia', 'yasmin', 'emanuelly', 'rebeca', 'vitoria', 'melissa', 'isis', 'nicole',
        'gabriela', 'giovanna', 'mirella', 'pietra', 'allana', 'alicia', 'luna', 'ayla', 'jade', 'elisa',
        'zoe', 'stella', 'malu', 'louise', 'antonia', 'eduarda', 'leticia', 'larissa', 'camila', 'amanda',
        'bianca', 'carolina', 'fernanda', 'patricia', 'juliana', 'vanessa', 'rafaela', 'raquel', 'sara',
        'sarah', 'debora', 'maya', 'mia', 'lis', 'helo', 'isadora', 'milena', 'emilly', 'emily', 'ana',
        'lavinia', 'aylla', 'kiara', 'serena', 'chloe', 'bella', 'flora', 'iris', 'vida', 'abigail',
        'analu', 'anabela', 'gabriel', 'joana', 'tereza', 'teresa', 'francisco', 'luiz', 'luis', 'otto',
        'martin', 'martim', 'benicio', 'arthur', 'artur', 'heitor', 'tom', 'antonio', 'augusto', 'cesar',
        'isabelly', 'kalel', 'eloah', 'lunna', 'ravy', 'thayla', 'kemilly', 'lohan', 'bernardo', 'raphael',
    ];

    public static function normalizar($nome)
    {
        $nome = mb_strtolower(trim((string) $nome), 'UTF-8');
        $sem = @iconv('UTF-8', 'ASCII//TRANSLIT', $nome);

        return preg_replace('/[^a-z]/', '', $sem !== false ? $sem : $nome);
    }

    // Primeiro nome sugerido a partir do nome completo
    public static function sugerirPrimeiro($nomeCompleto)
    {
        $partes = preg_split('/\s+/', trim((string) $nomeCompleto));

        return $partes && $partes[0] !== '' ? self::capitalizar($partes[0]) : '';
    }

    public static function capitalizar($nome)
    {
        return mb_convert_case(mb_strtolower(trim((string) $nome), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    public static function comum($nome)
    {
        $partes = preg_split('/\s+/', trim((string) $nome));
        foreach ($partes as $p) {
            if ($p !== '' && !in_array(self::normalizar($p), self::COMUNS, true)) {
                return false;
            }
        }

        return $partes && $partes[0] !== '';
    }

    // null: nada a perguntar; ['tipo' => 'sugestao', 'sugestao' => 'Lucas'] ou ['tipo' => 'confirmar']
    public static function verificar($nome)
    {
        $nome = trim((string) $nome);
        if ($nome === '' || self::comum($nome)) {
            return null;
        }

        $partes = preg_split('/\s+/', $nome);
        $corrigido = [];
        $achou = false;
        foreach ($partes as $p) {
            $n = self::normalizar($p);
            $melhor = null;
            if (!in_array($n, self::COMUNS, true) && strlen($n) >= 4) {
                // Letras trocadas de lugar ("Lusca" → "Lucas") têm preferência
                $letras = str_split($n);
                sort($letras);
                foreach (array_unique(self::COMUNS) as $c) {
                    $outras = str_split($c);
                    sort($outras);
                    if ($outras === $letras && $c[0] === $n[0]) {
                        $melhor = $c;
                        break;
                    }
                }
            }
            if (!$melhor && !in_array($n, self::COMUNS, true) && strlen($n) >= 4) {
                $limite = strlen($n) >= 7 ? 2 : 1;
                $menor = $limite + 1;
                foreach (array_unique(self::COMUNS) as $c) {
                    $d = levenshtein($n, $c);
                    if ($d < $menor && $c[0] === $n[0]) {
                        $menor = $d;
                        $melhor = $c;
                    }
                }
            }
            if ($melhor) {
                $achou = true;
                $corrigido[] = self::capitalizar(self::comAcento($melhor));
            } else {
                $corrigido[] = $p;
            }
        }

        if ($achou) {
            return ['tipo' => 'sugestao', 'sugestao' => implode(' ', $corrigido)];
        }

        return ['tipo' => 'confirmar'];
    }

    // Grafia com acento dos nomes mais comuns que têm acento
    private static function comAcento($n)
    {
        $mapa = [
            'joao' => 'joão', 'heloisa' => 'heloísa', 'livia' => 'lívia', 'cecilia' => 'cecília', 'maite' => 'maitê',
            'eloa' => 'eloá', 'benicio' => 'benício', 'antonio' => 'antônio', 'otavio' => 'otávio', 'caua' => 'cauã',
            'vinicius' => 'vinícius', 'jose' => 'josé', 'andre' => 'andré', 'kaue' => 'kauê', 'icaro' => 'ícaro',
            'vitoria' => 'vitória', 'leticia' => 'letícia', 'patricia' => 'patrícia', 'debora' => 'débora',
            'lavinia' => 'lavínia', 'antonia' => 'antônia', 'josue' => 'josué', 'agatha' => 'ágatha',
        ];

        return $mapa[$n] ?? $n;
    }
}
