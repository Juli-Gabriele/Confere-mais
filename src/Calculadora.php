<?php 
// ===== Cadastro =====

function carregarCenario(string $arquivo): array {
    $cenario = json_decode((string) @file_get_contents($arquivo), true);
    if (!is_array($cenario)) {
        return ['cenario' => null, 'erros' => [basename($arquivo) . ': arquivo não encontrado ou com formato inválido.']];
    }
    return ['cenario' => $cenario, 'erros' => []];
}

function salvarCenario(string $arquivo, array $cenario): void {
    file_put_contents($arquivo, json_encode($cenario, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
}

// ===== Custos e taxas =====

function custoProduto(array $produto, array $canal): float {
    return array_sum($produto['ficha']) + $canal['embalagem'];
}


// Regra 3: a taxa fixa é por pedido; dividida pelos itens de um pedido médio.
function taxaFixaPorItem(array $canal): float {
    return array_sum($canal['taxas_fixas']) / $canal['itens_por_pedido'];
}

// Regra 4: quanto sobra de cada lanche. Guarda cada parte, que o raio-x usa.
function contribuicao(array $produto, array $canal): array {
    $taxas = [];
    foreach ($canal['taxas_percentuais'] as $nome => $percentual) {
        $taxas[$nome] = $canal['preco'] * $percentual / 100;
    }
    $taxaFixa = taxaFixaPorItem($canal);
    $custo    = custoProduto($produto, $canal);
    $valor    = $canal['preco'] - array_sum($taxas) - $taxaFixa - $custo;

    return [
        'taxas'      => $taxas,
        'taxa_fixa'  => $taxaFixa,
        'custo'      => $custo,
        'valor'      => $valor,
        'percentual' => $canal['preco'] > 0 ? $valor / $canal['preco'] * 100 : 0.0,
    ];
}

// Quanto de cada R$ 1 do preço vai para cada parte. As partes somam 1.
function raioX(array $produto, array $canal): array {
    if ($canal['preco'] <= 0) {
        return [];
    }
    $c = contribuicao($produto, $canal);
    $partes = ['Custo do produto' => $c['custo']] + $c['taxas'];
    foreach ($canal['taxas_fixas'] as $nome => $valor) {
        $partes[$nome] = $valor / $canal['itens_por_pedido'];
    }
    $partes['Sobra'] = $c['valor'];

    return array_map(fn($v) => $v / $canal['preco'], $partes);
}

// Regra 5: contribuição de todos os canais no mês, menos os custos fixos.
function resultadoMes(array $cenario): array {
    $contribuicaoTotal = 0.0;
    foreach ($cenario['canais'] as $canal) {
        $contribuicaoTotal += contribuicao($cenario['produto'], $canal)['valor'] * $canal['volume'];
    }
    $custosFixos = array_sum($cenario['custos_fixos']);
    $resultado   = $contribuicaoTotal - $custosFixos;

    return [
        'contribuicao_total' => $contribuicaoTotal,
        'custos_fixos'       => $custosFixos,
        'resultado'          => $resultado,
        'falta_pro_labore'   => max(0.0, $cenario['pro_labore'] - $resultado),
    ];
}

// Regra 6. Devolve null se as taxas somam 100% ou mais: nenhum preço resolve.
function precoNecessario(array $produto, array $canal, float $alvo): ?float {
    $taxas = array_sum($canal['taxas_percentuais']) / 100;
    if ($taxas >= 1) {
        return null;
    }
    return ($alvo + taxaFixaPorItem($canal) + custoProduto($produto, $canal)) / (1 - $taxas);
}

// Regra 7. Canal no prejuízo só recebe o alerta de negativo, não o de margem.
function alertas(array $cenario): array {
    $alertas = [];
    foreach ($cenario['canais'] as $canal) {
        $c = contribuicao($cenario['produto'], $canal);
        if ($c['valor'] < 0) {
            $alertas[] = ['tipo' => 'negativa', 'canal' => $canal['nome'], 'valor' => $c['valor']];
        } elseif ($c['percentual'] < $cenario['margem_minima']) {
            $alertas[] = ['tipo' => 'margem', 'canal' => $canal['nome'], 'percentual' => $c['percentual']];
        }
    }
    $falta = resultadoMes($cenario)['falta_pro_labore'];
    if ($falta > 0) {
        $alertas[] = ['tipo' => 'pro_labore', 'falta' => $falta];
    }
    return $alertas;
}

// Muda preço, volume ou taxas de uma cópia do cenário; o original fica intacto.
// $mudancas vem do formulário: [índice do canal => ['preco' => '20', 'taxas_fixas' => ['Entrega Grátis' => '0']]].
// Aceita "2,5" como no cadastro. Só aceita número >= 0 em campos que já existem; o resto é ignorado.
function simular(array $cenario, array $mudancas): array {
    foreach ($cenario['canais'] as $i => $canal) {
        foreach (['preco', 'volume'] as $campo) {
            $valor = numeroDigitado(valorEm($mudancas, $i, $campo));
            if ($valor !== null) {
                $canal[$campo] = $valor;
            }
        }
        foreach (['taxas_percentuais', 'taxas_fixas'] as $lista) {
            foreach ($canal[$lista] as $nome => $valor) {
                $valor = numeroDigitado(valorEm($mudancas, $i, $lista, $nome));
                if ($valor !== null) {
                    $canal[$lista][$nome] = $valor;
                }
            }
        }
        $cenario['canais'][$i] = $canal;
    }
    return $cenario;
}

// ===== Formulário de cadastro =====

// Lê $dados[chave1][chave2]... sem quebrar se o formulário vier com outro formato.
function valorEm(mixed $dados, int|string ...$chaves): mixed {
    foreach ($chaves as $chave) {
        if (!is_array($dados) || !array_key_exists($chave, $dados)) {
            return null;
        }
        $dados = $dados[$chave];
    }
    return $dados;
}

function textoDigitado(mixed $valor): string {
    return is_scalar($valor) ? trim((string) $valor) : '';
}

// Aceita "22,50", "22.50" e "1.234,56". Com vírgula, ela é o decimal e os pontos são milhar.
function numeroDigitado(mixed $valor): ?float {
    $texto = textoDigitado($valor);
    if (str_contains($texto, ',')) {
        $texto = str_replace(['.', ','], ['', '.'], $texto);
    }
    return is_numeric($texto) && $texto >= 0 ? (float) $texto : null;
}

// Linhas [['nome' => 'Pão', 'valor' => '1,20'], ...] viram ['Pão' => 1.2]. Nome em branco = linha removida.
function listaDigitada(mixed $linhas, string $onde, array &$erros): array {
    $lista = [];
    foreach (is_array($linhas) ? $linhas : [] as $linha) {
        $nome = textoDigitado(valorEm($linha, 'nome'));
        if ($nome === '') {
            continue;
        }
        $valor = numeroDigitado(valorEm($linha, 'valor'));
        if ($valor === null) {
            $erros[] = "$onde, \"$nome\": valor inválido.";
            continue;
        }
        $lista[$nome] = $valor;
    }
    return $lista;
}

function cenarioDoFormulario(array $form): array {
    $erros = [];
    $numero = function (string $rotulo, $texto) use (&$erros): float {
        $valor = numeroDigitado($texto);
        if ($valor === null) {
            $erros[] = "$rotulo: valor inválido.";
        }
        return $valor ?? 0.0;
    };

    $cenario = [
        'produto' => [
            'nome'  => textoDigitado(valorEm($form, 'produto')),
            'ficha' => listaDigitada(valorEm($form, 'ficha'), 'Ficha técnica', $erros),
        ],
        'canais'        => [],
        'custos_fixos'  => listaDigitada(valorEm($form, 'custos_fixos'), 'Custos fixos', $erros),
        'pro_labore'    => $numero('Pró-labore', valorEm($form, 'pro_labore')),
        'margem_minima' => $numero('Margem mínima', valorEm($form, 'margem_minima')),
    ];

    $canais = valorEm($form, 'canais');
    foreach (is_array($canais) ? $canais : [] as $canal) {
        $nome = textoDigitado(valorEm($canal, 'nome'));
        if ($nome === '') {
            continue;
        }
        $novo = [
            'nome'              => $nome,
            'preco'             => $numero("$nome, preço", valorEm($canal, 'preco')),
            'embalagem'         => $numero("$nome, embalagem", valorEm($canal, 'embalagem')),
            'volume'            => $numero("$nome, volume", valorEm($canal, 'volume')),
            'itens_por_pedido'  => $numero("$nome, itens por pedido", valorEm($canal, 'itens_por_pedido')),
            'taxas_percentuais' => listaDigitada(valorEm($canal, 'taxas_percentuais'), "$nome, taxas %", $erros),
            'taxas_fixas'       => listaDigitada(valorEm($canal, 'taxas_fixas'), "$nome, taxas fixas", $erros),
        ];
        if ($novo['itens_por_pedido'] < 1) {
            $erros[] = "$nome, itens por pedido: precisa ser pelo menos 1.";
        }
        if ($novo['preco'] <= 0) {
            $erros[] = "$nome, preço: precisa ser maior que zero.";
        }
        $cenario['canais'][] = $novo;
    }

    if ($cenario['produto']['nome'] === '') {
        $erros[] = 'Informe o nome do produto.';
    }
    if (!$cenario['produto']['ficha']) {
        $erros[] = 'A ficha técnica precisa de pelo menos um item.';
    }
    if (!$cenario['canais']) {
        $erros[] = 'Cadastre pelo menos um canal.';
    }
    return ['cenario' => $cenario, 'erros' => $erros];
}
