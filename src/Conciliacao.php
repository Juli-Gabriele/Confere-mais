<?php
require_once __DIR__ . '/Csv.php';

// ===== Leitura dos arquivos =====

function carregarTaxas(string $arquivo): array {
    $lido = lerArquivoCsv($arquivo, ['modalidade', 'taxa_percentual', 'prazo', 'tipo_prazo', 'vigencia_inicio', 'vigencia_fim']);
    $taxas = [];
    $erros = $lido['erros'];

    foreach ($lido['linhas'] as $linha) {
        $taxa = paraCentavos($linha['taxa_percentual']);
        $fim = $linha['vigencia_fim'];

        $erro = match (true) {
            $taxa === null                         => "taxa \"{$linha['taxa_percentual']}\" não é um número",
            !inteiroValido($linha['prazo'])        => "prazo \"{$linha['prazo']}\" deve ser um número inteiro",
            !in_array($linha['tipo_prazo'], ['DIAS_UTEIS', 'DIAS_CORRIDOS'], true)
                                                   => "tipo_prazo deve ser DIAS_UTEIS ou DIAS_CORRIDOS",
            !dataValida($linha['vigencia_inicio']) => "vigencia_inicio \"{$linha['vigencia_inicio']}\" inválida",
            $fim !== '' && !dataValida($fim)       => "vigencia_fim \"$fim\" inválida",
            default                                => null,
        };
        if ($erro !== null) {
            $erros[] = "taxas.csv, linha {$linha['_linhas']}: $erro.";
            continue;
        }

        $taxas[] = [
            'modalidade' => $linha['modalidade'],
            'taxa'       => $taxa,
            'prazo'      => (int) $linha['prazo'],
            'tipo_prazo' => $linha['tipo_prazo'],
            'inicio'     => $linha['vigencia_inicio'],
            'fim'        => $fim === '' ? null : $fim,
        ];
    }

    return ['taxas' => $taxas, 'erros' => $erros];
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

function carregarVendas(string $arquivo, array $taxas): array {
    $lido = lerArquivoCsv($arquivo, ['data', 'modalidade', 'valor_bruto', 'parcelas']);
    $vendas = [];
    $erros = $lido['erros'];

    foreach ($lido['linhas'] as $linha) {
        $valor = paraCentavos($linha['valor_bruto']);

        $erro = match (true) {
            !dataValida($linha['data'])
                => "data \"{$linha['data']}\" inválida",
            taxaVigente($taxas, $linha['modalidade'], $linha['data']) === null
                => "não há taxa de \"{$linha['modalidade']}\" no contrato para {$linha['data']}",
            $valor === null || $valor <= 0
                => "valor \"{$linha['valor_bruto']}\" deve ser um número positivo",
            !inteiroValido($linha['parcelas']) || (int) $linha['parcelas'] < 1
                => "parcelas \"{$linha['parcelas']}\" deve ser 1 ou mais",
            default => null,
        };
        if ($erro !== null) {
            $erros[] = "vendas.csv, linha {$linha['_linhas']}: $erro.";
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

function carregarExtrato(string $arquivo): array {
    $lido = lerArquivoCsv($arquivo, ['data', 'historico', 'valor']);
    $extrato = [];
    $erros = $lido['erros'];

    foreach ($lido['linhas'] as $linha) {
        $valor = paraCentavos($linha['valor']);

        $erro = match (true) {
            !dataValida($linha['data']) => "data \"{$linha['data']}\" inválida",
            $valor === null             => "valor \"{$linha['valor']}\" não é um número",
            default                     => null,
        };
        if ($erro !== null) {
            $erros[] = "extrato.csv, linha {$linha['_linhas']}: $erro.";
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

// ===== Taxa =====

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

// ===== Datas =====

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
    if ($tipoPrazo === 'DIAS_CORRIDOS') {
        return proximoDiaUtil(somarDias($dataVenda, $prazo), $feriados);
    }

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

// ===== Agenda e extrato =====

function gerarAgenda(array $vendas, array $taxas, array $feriados): array {
    $agenda = [];

    foreach ($vendas as $venda) {
        $contrato = taxaVigente($taxas, $venda['modalidade'], $venda['data']);
        $base = intdiv($venda['valor'], $venda['parcelas']);
        $sobra = $venda['valor'] - $base * $venda['parcelas'];

        for ($n = 1; $n <= $venda['parcelas']; $n++) {
            $bruto = $n === 1 ? $base + $sobra : $base;
            $taxa = calcularTaxa($bruto, $contrato['taxa']);

            $agenda[] = [
                'data_venda'      => $venda['data'],
                'modalidade'      => $venda['modalidade'],
                'parcela'         => $n,
                'total_parcelas'  => $venda['parcelas'],
                'data_prevista'   => dataRepasse($venda['data'], $contrato['prazo'] * $n, $contrato['tipo_prazo'], $feriados),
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

// Erros de um arquivo enviado pela tela, antes de ele substituir o que está em uso.
// As vendas são conferidas com as taxas, porque cada venda precisa de uma taxa vigente.
function errosDoArquivo(string $nome, string $arquivo, array $taxas): array {
    return match ($nome) {
        'taxas'    => carregarTaxas($arquivo)['erros'],
        'feriados' => carregarFeriados($arquivo)['erros'],
        'vendas'   => carregarVendas($arquivo, $taxas)['erros'],
        'extrato'  => carregarExtrato($arquivo)['erros'],
    };
}

function vendasAte(array $vendas, string $hoje): array {
    return array_values(array_filter($vendas, fn($v) => $v['data'] <= $hoje));
}

function extratoAte(array $extrato, string $hoje): array {
    return array_values(array_filter($extrato, fn($l) => $l['data'] <= $hoje));
}

// ===== Conciliação =====

function conciliar(array $agenda, array $extrato, string $hoje, int $tolerancia = 5): array {
    $previsto = [];
    foreach ($agenda as $r) {
        $previsto[$r['data_prevista']] = ($previsto[$r['data_prevista']] ?? 0) + $r['liquido'];
    }

    $recebido = [];
    foreach ($extrato as $l) {
        if ($l['tipo'] === 'repasse') {
            $recebido[$l['data']] = ($recebido[$l['data']] ?? 0) + $l['valor'];
        }
    }

    $datas = array_unique(array_merge(array_keys($previsto), array_keys($recebido)));
    sort($datas);

    $resultado = [];
    foreach ($datas as $data) {
        $p = $previsto[$data] ?? 0;
        $r = $recebido[$data] ?? 0;

        $resultado[$data] = [
            'previsto'  => $p,
            'recebido'  => $r,
            'diferenca' => $r - $p,
            'status'    => statusDaData($data, $p, $r, $hoje, $tolerancia),
        ];
    }
    return $resultado;
}

function statusDaData(string $data, int $previsto, int $recebido, string $hoje, int $tolerancia): string {
    return match (true) {
        $recebido === 0 && $data > $hoje          => 'Pendente',
        $recebido === 0                           => 'Atrasado',
        abs($recebido - $previsto) <= $tolerancia => 'Conciliado',
        default                                   => 'Divergente',
    };

};
function resumo(array $vendas, array $agenda, array $extrato, array $conciliacao): array {
    $total = ['vendido' => 0, 'recebido' => 0, 'taxas' => 0, 'tarifas' => 0, 'a_receber' => 0, 'atrasado' => 0, 'divergente' => 0];

    foreach ($vendas as $venda) {
        $total['vendido'] += $venda['valor'];
    }

    foreach ($agenda as $recebivel) {
        $total['taxas'] += $recebivel['taxa'];
    }

    foreach ($extrato as $lancamento) {
        if ($lancamento['tipo'] === 'repasse') {
            $total['recebido'] += $lancamento['valor'];
        }
        if ($lancamento['tipo'] === 'tarifa') {
            $total['tarifas'] += abs($lancamento['valor']);
        }
    }

    foreach ($conciliacao as $dia) {
        if ($dia['status'] === 'Pendente') {
            $total['a_receber'] += $dia['previsto'];
        }
        if ($dia['status'] === 'Atrasado') {
            $total['atrasado'] += $dia['previsto'];
        }
        if ($dia['status'] === 'Divergente') {
            $total['divergente'] += abs($dia['diferenca']);
        }
    }

    return $total;
}