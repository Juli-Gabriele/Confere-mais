<?php 


function lerArquivoCsv(string $arquivo, array $colunas): array {
$nome = basename($arquivo);
 if(!is_readable($arquivo)) {
        return ['linhas' => [], 'erros' => ["$nome: arquivo não encontrado."]];
    }

    $linhas = fopen($arquivo, 'r');
    $cabecalho = fgetcsv($linhas, 0,",", '"', '');
    if ($cabecalho !== false) {
        // O Excel ("CSV UTF-8") grava uma marca invisível (BOM) no começo do arquivo.
        $cabecalho[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cabecalho[0]);
    }
    if($cabecalho === false || array_map('trim', $cabecalho) !== $colunas) {
        fclose($linhas);
        // O Excel em português separa as colunas com ";".
        $motivo = $cabecalho !== false && count($cabecalho) === 1 && str_contains((string) $cabecalho[0], ';')
            ? 'as colunas estão separadas por ponto e vírgula; salve o arquivo como CSV separado por vírgula'
            : 'a primeira linha deveria ser ' . implode(',', $colunas);
        return ['linhas' => [], 'erros' => ["$nome: $motivo."]];
    }
   $resultado = [];
   $erros = [];
   $numero  = 1;
   while(($campos = fgetcsv($linhas, 0, ",", '"', '')) !== false) {
   $numero++;
   if($campos === [null]) continue;
   if(count($campos) !== count($colunas)) {
        $erros[] = "$nome, linha $numero: esperava " . count($colunas) . " colunas e encontrei " . count($campos) . ".";
        continue;
   }
   $linha = array_combine($colunas, array_map('trim', $campos));
   $linha['_linhas'] = $numero;
   $resultado[] = $linha;
   }

   fclose($linhas);
   return ['linhas' => $resultado, 'erros' => $erros];
}


function paraCentavos(string $valor): ?int {
    if (!preg_match('/^-?\d+(\.\d{1,2})?$/', $valor)) {
        return null;
    }

    $negativo = str_starts_with($valor, '-');
    $valor = ltrim($valor, '-');

    $partes = explode('.', $valor);
    $reais = (int) $partes[0];
    $centavos = isset($partes[1]) ? (int) str_pad($partes[1], 2, '0') : 0;

    $total = $reais * 100 + $centavos;
    return $negativo ? -$total : $total;
}
function dataValida(string $data): bool {
    $d = DateTime::createFromFormat('!Y-m-d', $data);
    return $d !== false && $d->format('Y-m-d') === $data;
}

function inteiroValido(string $texto): bool {
    return ctype_digit($texto);
}



