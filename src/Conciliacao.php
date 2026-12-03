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
function calcularTaxa(int $valorCentavos, int $taxaCentesimos): int {
    return intdiv($valorCentavos * $taxaCentesimos + 5000, 10000);
}

function carregarFeriados(string $arquivo): array {
    $lido = lerArquivoCsv($arquivo, ['data', 'descricao']);
    $feriados = [];
    $erros = $lido['erros'];

    foreach ($lido['linhas'] as $linha) {
        if (!dataValida($linha['data'])) {
            $erros[] = "feriados.csv, linha {$linha['_linhas']}: data \"{$linha['data']}\" inválida.";
            continue;
        }
        $feriados[$linha['data']] = $linha['descricao'];
    }

    return ['feriados' => $feriados, 'erros' => $erros];
}
function ehDiaUtil(string $data, array $feriados): bool {
    $diaDaSemana = (int) date('N', strtotime($data));
    return $diaDaSemana <= 5 && !isset($feriados[$data]);
}

function somarDias(string $data, int $dias): string {
    return date('Y-m-d', strtotime("$data +$dias days"));
}

function proximoDiaUtil(string $data, array $feriados): string {
    while (!ehDiaUtil($data, $feriados)) {
        $data = somarDias($data, 1);
    }
    return $data;
}

function dataRepasse(string $dataVenda, int $prazo, string $tipoPrazo, array $feriados): string {
    if ($tipoPrazo === 'DIAS_UTEIS') {
        $data = $dataVenda;
        $contados = 0;
        while ($contados < $prazo) {
            $data = somarDias($data, 1);
            if (ehDiaUtil($data, $feriados)) {
                $contados++;
            }
        }
        return $data;
    }

    return proximoDiaUtil(somarDias($dataVenda, $prazo), $feriados);
}

function carregarVendas(string $arquivo, array $taxas): array {
    $lido = lerArquivoCsv($arquivo, ['data', 'modalidade', 'valor_bruto', 'parcelas']);
    $vendas = [];
    $erros = $lido['erros'];

    foreach ($lido['linhas'] as $linha) {
        $onde = "vendas.csv, linha {$linha['_linhas']}";
        $valor = paraCentavos($linha['valor_bruto']);

        if (!dataValida($linha['data'])) {
            $erros[] = "$onde: data \"{$linha['data']}\" inválida.";
            continue;
        }
        if (taxaVigente($taxas, $linha['modalidade'], $linha['data']) === null) {
            $erros[] = "$onde: não há taxa de \"{$linha['modalidade']}\" no contrato para {$linha['data']}.";
            continue;
        }
        if ($valor === null || $valor <= 0) {
            $erros[] = "$onde: valor \"{$linha['valor_bruto']}\" deve ser um número positivo.";
            continue;
        }
        if (!inteiroValido($linha['parcelas']) || (int) $linha['parcelas'] < 1) {
            $erros[] = "$onde: parcelas \"{$linha['parcelas']}\" deve ser 1 ou mais.";
            continue;
        }

        $vendas[] = [
            'data'       => $linha['data'],
            'modalidade' => $linha['modalidade'],
            'valor'      => $valor,
            'parcelas'   => (int) $linha['parcelas'],
        ];
    }

    return ['vendas' => $vendas, 'erros' => $erros];
}
function gerarAgenda(array $vendas, array $taxas, array $feriados): array {
    $agenda = [];

    foreach ($vendas as $venda) {
        $contrato = taxaVigente($taxas, $venda['modalidade'], $venda['data']);

        $base = intdiv($venda['valor'], $venda['parcelas']);
        $sobra = $venda['valor'] - $base * $venda['parcelas'];

        for ($n = 1; $n <= $venda['parcelas']; $n++) {
            $bruto = $n === 1 ? $base + $sobra : $base;
            $prazo = $contrato['prazo'] * $n;
            $taxa = calcularTaxa($bruto, $contrato['taxa']);

            $agenda[] = [
                'data_venda'      => $venda['data'],
                'modalidade'      => $venda['modalidade'],
                'parcela'         => $n,
                'total_parcelas'  => $venda['parcelas'],
                'data_prevista'   => dataRepasse($venda['data'], $prazo, $contrato['tipo_prazo'], $feriados),
                'bruto'           => $bruto,
                'taxa_percentual' => $contrato['taxa'],
                'taxa'            => $taxa,
                'liquido'         => $bruto - $taxa,
            ];
        }
    }

    usort($agenda, fn($a, $b) => $a['data_prevista'] <=> $b['data_prevista']);
    return $agenda;
}
function classificarLancamento(string $historico): string {
    return match (strtoupper(trim($historico))) {
        'PAGFACIL REPASSE'     => 'repasse',
        'PAGFACIL ALUGUEL POS' => 'tarifa',
        default                => 'outro',
    };
}

function carregarExtrato(string $arquivo): array {
    $lido = lerArquivoCsv($arquivo, ['data', 'historico', 'valor']);
    $extrato = [];
    $erros = $lido['erros'];

    foreach ($lido['linhas'] as $linha) {
        $onde = "extrato.csv, linha {$linha['_linhas']}";
        $valor = paraCentavos($linha['valor']);

        if (!dataValida($linha['data'])) {
            $erros[] = "$onde: data \"{$linha['data']}\" inválida.";
            continue;
        }
        if ($valor === null) {
            $erros[] = "$onde: valor \"{$linha['valor']}\" não é um número.";
            continue;
        }

        $extrato[] = [
            'data'      => $linha['data'],
            'historico' => $linha['historico'],
            'valor'     => $valor,
            'tipo'      => classificarLancamento($linha['historico']),
        ];
    }

    return ['extrato' => $extrato, 'erros' => $erros];
}
