<?php
require_once __DIR__ . '/Csv.php';

function carregarTaxas(string $arquivo): array {
    $lido = lerArquivoCsv($arquivo, ['modalidade', 'taxa_percentual', 'prazo', 'tipo_prazo', 'vigencia_inicio', 'vigencia_fim']);
    $taxas = [];
    $erros = $lido['erros'];

    foreach ($lido['linhas'] as $linha) {
        $onde = "taxas.csv, linha {$linha['_linhas']}";
        $taxa = paraCentavos($linha['taxa_percentual']);

        if ($taxa === null) {
            $erros[] = "$onde: taxa \"{$linha['taxa_percentual']}\" não é um número.";
            continue;
        }
        if (!inteiroValido($linha['prazo'])) {
            $erros[] = "$onde: prazo \"{$linha['prazo']}\" deve ser um número inteiro.";
            continue;
        }
        if (!in_array($linha['tipo_prazo'], ['DIAS_UTEIS', 'DIAS_CORRIDOS'], true)) {
            $erros[] = "$onde: tipo_prazo deve ser DIAS_UTEIS ou DIAS_CORRIDOS.";
            continue;
        }
        if (!dataValida($linha['vigencia_inicio'])) {
            $erros[] = "$onde: vigencia_inicio \"{$linha['vigencia_inicio']}\" inválida.";
            continue;
        }
        if ($linha['vigencia_fim'] !== '' && !dataValida($linha['vigencia_fim'])) {
            $erros[] = "$onde: vigencia_fim \"{$linha['vigencia_fim']}\" inválida.";
            continue;
        }

        $taxas[] = [
            'modalidade' => $linha['modalidade'],
            'taxa'       => $taxa,
            'prazo'      => (int) $linha['prazo'],
            'tipo_prazo' => $linha['tipo_prazo'],
            'inicio'     => $linha['vigencia_inicio'],
            'fim'        => $linha['vigencia_fim'] === '' ? null : $linha['vigencia_fim'],
        ];
    }

    return ['taxas' => $taxas, 'erros' => $erros];
}
function taxaVigente(array $taxas, string $modalidade, string $dataVenda): ?array {
    foreach ($taxas as $t) {
        $mesmaModalidade = $t['modalidade'] === $modalidade;
        $jaComecou = $t['inicio'] <= $dataVenda;
        $naoTerminou = $t['fim'] === null || $dataVenda <= $t['fim'];

        if ($mesmaModalidade && $jaComecou && $naoTerminou) {
            return $t;
        }
    }
    return null;
}