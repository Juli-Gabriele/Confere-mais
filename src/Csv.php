<?php 


function lerArquivoCsv(string $arquivo, array $colunas): array {
$nome = basename($arquivo);
 if(!is_readable($arquivo)) {
        return ['linhas' => [], 'erros' => [$nome => 'Arquivo não encontrado']];
    }

    $linhas = fopen($arquivo, 'r');
    $cabecalho = fgetcsv($linhas, 0,",", '"', '');
    if($cabecalho === false || array_map('trim', $cabecalho) !== $colunas) {
        fclose($linhas);
        return ['linhas' => [], 'erros' => [$nome => 'Cabeçalho inválido']];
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