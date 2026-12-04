<?php
require_once __DIR__ . '/../src/Conciliacao.php';
require_once __DIR__ . '/../src/Calculadora.php';

// ===== Ferramentas do teste =====

function confere(string $nome, $obtido, $esperado): void {
    if ($obtido === $esperado) {
        echo "  ✓ $nome\n";
    } else {
        echo "  ✗ $nome — esperado " . var_export($esperado, true) . ", veio " . var_export($obtido, true) . "\n";
    }
}

function titulo(string $texto): void {
    echo "\n$texto\n";
}

function acharRecebivel(array $agenda, string $data, string $modalidade, int $parcela = 1): ?array {
    foreach ($agenda as $r) {
        if ($r['data_venda'] === $data && $r['modalidade'] === $modalidade && $r['parcela'] === $parcela) {
            return $r;
        }
    }
    return null;
}

// ===== Dados do desafio =====

// Cópia dos dados do desafio: a tela pode trocar os arquivos de dados/ sem quebrar os testes.
$pasta = __DIR__ . '/dados';

$lidoTaxas    = carregarTaxas("$pasta/taxas.csv");
$lidoFeriados = carregarFeriados("$pasta/feriados.csv");
$taxas        = $lidoTaxas['taxas'];
$feriados     = $lidoFeriados['feriados'];
$lidoVendas   = carregarVendas("$pasta/vendas.csv", $taxas);
$vendas       = $lidoVendas['vendas'];
$agenda       = gerarAgenda($vendas, $taxas, $feriados);
$lidoExtrato  = carregarExtrato("$pasta/extrato.csv");
$extrato      = $lidoExtrato['extrato'];
$conciliacao  = conciliar($agenda, $extrato, '2026-10-13');

// ===== Testes =====

titulo('1. Leitura dos arquivos');
confere('taxas: 4 linhas, sem erros',     [count($taxas), $lidoTaxas['erros']],       [4, []]);
confere('feriados: 6 linhas, sem erros',  [count($feriados), $lidoFeriados['erros']], [6, []]);
confere('vendas: 13 linhas, sem erros',   [count($vendas), $lidoVendas['erros']],     [13, []]);

titulo('2. Conversão e validação');
confere('1240.00 vira 124000 centavos',   paraCentavos('1240.00'), 124000);
confere('-79.90 vira -7990 centavos',     paraCentavos('-79.90'),  -7990);
confere('5.5 vira 550 centavos',          paraCentavos('5.5'),     550);
confere('abc é inválido',                 paraCentavos('abc'),     null);
confere('2026-10-05 é data válida',       dataValida('2026-10-05'), true);
confere('2026-02-30 não existe',          dataValida('2026-02-30'), false);
confere('05/10/2026 está no formato errado', dataValida('05/10/2026'), false);
confere('3 é inteiro',                    inteiroValido('3'),   true);
confere('1.5 não é inteiro',              inteiroValido('1.5'), false);

titulo('3. Taxa');
confere('débito 06/10 usa 1,50% (último dia)', taxaVigente($taxas, 'DEBITO', '2026-10-06')['taxa'], 150);
confere('débito 07/10 usa 1,99%',              taxaVigente($taxas, 'DEBITO', '2026-10-07')['taxa'], 199);
confere('venda de 2025 não tem taxa',          taxaVigente($taxas, 'DEBITO', '2025-01-01'), null);
confere('1.510,00 a 1,99% = 30,05',            calcularTaxa(151000, 199), 3005);
confere('860,00 a 1,99% = 17,11',              calcularTaxa(86000, 199),  1711);
confere('meio centavo exato sobe',             calcularTaxa(5, 1000),     1);

titulo('4. Datas');
confere('sábado 10/10 não é dia útil',    ehDiaUtil('2026-10-10', $feriados), false);
confere('feriado 12/10 não é dia útil',   ehDiaUtil('2026-10-12', $feriados), false);
confere('05/10 + 30 dias = 04/11',        somarDias('2026-10-05', 30), '2026-11-04');
confere('sábado 10/10 empurra para 13/10', proximoDiaUtil('2026-10-10', $feriados), '2026-10-13');
confere('débito: conta só dias úteis',    dataRepasse('2026-10-09', 1, 'DIAS_UTEIS', $feriados), '2026-10-13');
confere('crédito: soma e empurra',        dataRepasse('2026-10-08', 30, 'DIAS_CORRIDOS', $feriados), '2026-11-09');

titulo('5. Agenda');
$teste = gerarAgenda([['data' => '2026-10-08', 'modalidade' => 'CREDITO_PARCELADO', 'valor' => 10000, 'parcelas' => 3]], $taxas, $feriados);
confere('13 vendas viram 15 recebíveis',  count($agenda), 15);
confere('agenda em ordem de data',        $agenda[0]['data_prevista'], '2026-10-06');
confere('R$ 100,00 em 3x: sobra na 1ª',   array_column($teste, 'bruto'), [3334, 3333, 3333]);

titulo('6. Extrato');
$outros = array_filter($extrato, fn($l) => $l['tipo'] === 'outro');
confere('extrato: 8 linhas, sem erros',   [count($extrato), $lidoExtrato['erros']], [8, []]);
confere('PAGFACIL REPASSE é repasse',     classificarLancamento('PAGFACIL REPASSE'), 'repasse');
confere('PAGFACIL ALUGUEL POS é tarifa',  classificarLancamento('PAGFACIL ALUGUEL POS'), 'tarifa');
confere('Pix não é da maquininha',        classificarLancamento('PIX RECEBIDO JOSE A'), 'outro');

titulo('7. Conciliação');
$umaData = [['data_prevista' => '2026-10-06', 'liquido' => 1000]];
$caiu = fn(int $valor) => [['data' => '2026-10-06', 'tipo' => 'repasse', 'valor' => $valor]];
confere('diferença de 5 centavos concilia',   conciliar($umaData, $caiu(1005), '2026-10-13')['2026-10-06']['status'], 'Conciliado');
confere('diferença de 6 centavos diverge',    conciliar($umaData, $caiu(1006), '2026-10-13')['2026-10-06']['status'], 'Divergente');
confere('não caiu e já venceu: Atrasado',     conciliar($agenda, $extrato, '2026-11-04')['2026-11-04']['status'], 'Atrasado');
confere('não caiu e não venceu: Pendente',    $conciliacao['2026-11-04']['status'], 'Pendente');
confere('vendas até 30/09: nenhuma',               count(vendasAte($vendas, '2026-09-30')), 0);
confere('vendas até 13/10: todas as 13',          count(vendasAte($vendas, '2026-10-13')), 13);
confere('extrato até 05/10 ignora o que caiu depois', count(extratoAte($extrato, '2026-10-05')), 0);
confere('extrato até 13/10 tem os 8 lançamentos',     count(extratoAte($extrato, '2026-10-13')), 8);
confere('conferindo em 05/10, o 09/10 ainda é Pendente',
    conciliar($agenda, extratoAte($extrato, '2026-10-05'), '2026-10-05')['2026-10-09']['status'], 'Pendente');

titulo('7b. Arquivo enviado pela tela');
confere('arquivo do desafio: sem erros, pode trocar', errosDoArquivo('vendas', "$pasta/vendas.csv", $taxas), []);
$pastaEnvio = sys_get_temp_dir() . '/confere-teste-' . bin2hex(random_bytes(4));
mkdir($pastaEnvio);
file_put_contents("$pastaEnvio/vendas.csv", "data,modalidade,valor_bruto,parcelas\n2026-10-05,DEBITO,abc,1\n");
confere('venda com valor errado: recusada, citando o arquivo e a linha', errosDoArquivo('vendas', "$pastaEnvio/vendas.csv", $taxas),
    ['vendas.csv, linha 2: valor "abc" deve ser um número positivo.']);
file_put_contents("$pastaEnvio/extrato.csv", "data,valor\n2026-10-06,10.00\n");
confere('extrato com cabeçalho errado: recusado', errosDoArquivo('extrato', "$pastaEnvio/extrato.csv", $taxas),
    ['extrato.csv: a primeira linha deveria ser data,historico,valor.']);
confere('vendas conferidas com as taxas: sem taxa vigente, recusada', count(errosDoArquivo('vendas', "$pasta/vendas.csv", [])), 13);
array_map('unlink', glob("$pastaEnvio/*"));
rmdir($pastaEnvio);

titulo('8. Cenários do desafio');
$c1 = acharRecebivel($agenda, '2026-10-05', 'DEBITO');
$c2 = acharRecebivel($agenda, '2026-10-07', 'DEBITO');
$c3 = acharRecebivel($agenda, '2026-10-08', 'DEBITO');
$c4a = acharRecebivel($agenda, '2026-10-09', 'DEBITO');
$c4b = acharRecebivel($agenda, '2026-10-10', 'DEBITO');
$c5 = acharRecebivel($agenda, '2026-10-05', 'CREDITO');
$c6 = acharRecebivel($agenda, '2026-10-08', 'CREDITO_PARCELADO', 1);
$c7a = acharRecebivel($agenda, '2026-10-08', 'CREDITO_PARCELADO', 2);
$c7b = acharRecebivel($agenda, '2026-10-08', 'CREDITO_PARCELADO', 3);

confere('C1 débito 05/10: cai 06/10, taxa 18,60, líquido 1.221,40, Conciliado',
    [$c1['data_prevista'], $c1['taxa'], $c1['liquido'], $conciliacao['2026-10-06']['status']], ['2026-10-06', 1860, 122140, 'Conciliado']);
confere('C2 débito 07/10: taxa 1,99%, R$ 30,05, líquido 1.479,95, Conciliado',
    [$c2['taxa_percentual'], $c2['taxa'], $c2['liquido'], $conciliacao['2026-10-08']['status']], [199, 3005, 147995, 'Conciliado']);
confere('C3 débito 08/10: previsto 842,89, recebido 695,87, Divergente em −147,02',
    array_values($conciliacao['2026-10-09']), [84289, 69587, -14702, 'Divergente']);
confere('C4 débitos 09/10 e 10/10: os dois caem 13/10, soma 3.626,37, Conciliado',
    [$c4a['data_prevista'], $c4b['data_prevista'], $conciliacao['2026-10-13']['previsto'], $conciliacao['2026-10-13']['status']],
    ['2026-10-13', '2026-10-13', 362637, 'Conciliado']);
confere('C5 crédito 05/10: cai 04/11, líquido 871,20, Pendente',
    [$c5['data_prevista'], $c5['liquido'], $conciliacao['2026-11-04']['status']], ['2026-11-04', 87120, 'Pendente']);
confere('C6 tudo de 08, 09 e 10/10 + 1ª parcela cai 09/11, soma 3.912,60',
    [$c6['data_prevista'], $conciliacao['2026-11-09']['previsto']], ['2026-11-09', 391260]);
confere('C7 parcelas 2 e 3: R$ 573,00 em 07/12 e 06/01/2027',
    [$c7a['liquido'], $c7a['data_prevista'], $c7b['liquido'], $c7b['data_prevista']], [57300, '2026-12-07', 57300, '2027-01-06']);
confere('C8 Pix e boleto ficam como "não é da maquininha"',
    array_values(array_column($outros, 'historico')), ['PIX RECEBIDO JOSE A', 'PAGTO BOLETO DISTRIB PAPELMAX']);

$total = resumo($vendas, $agenda, $extrato, $conciliacao);
confere('C9 resumo: vendido 16.290,00; recebido 7.988,89; tarifas 79,90; a receber 7.720,60; divergente 147,02',
    [$total['vendido'], $total['recebido'], $total['tarifas'], $total['a_receber'], $total['divergente']],
    [1629000, 798889, 7990, 772060, 14702]);

titulo('9. Calculadora');
['cenario' => $cenario, 'erros' => $errosCenario] = carregarCenario("$pasta/calculadora.json");
confere('calculadora.json: carrega sem erros',   [$cenario['produto']['nome'], count($cenario['canais']), $errosCenario], ['X-Burguer', 2, []]);
confere('arquivo que não existe dá erro',        carregarCenario("$pasta/nao_existe.json"),
    ['cenario' => null, 'erros' => ['nao_existe.json: arquivo não encontrado ou com formato inválido.']]);

$temporario = tempnam(sys_get_temp_dir(), 'cenario');
file_put_contents($temporario, '{ isso não é json');
confere('JSON quebrado dá erro',                 carregarCenario($temporario)['cenario'], null);

salvarCenario($temporario, $cenario);
confere('salvar e carregar devolve o mesmo cenário', carregarCenario($temporario)['cenario'], $cenario);
confere('salvar mantém os acentos legíveis',     str_contains(file_get_contents($temporario), 'Hambúrguer'), true);
unlink($temporario);

[$balcao, $app] = $cenario['canais'];
confere('custo no Balcão: ficha 8,10 + embalagem 0,30',   round(custoProduto($cenario['produto'], $balcao), 2), 8.4);
confere('custo no PedeJá: ficha 8,10 + embalagem 1,50',   round(custoProduto($cenario['produto'], $app), 2), 9.6);
confere('taxa fixa por item: Balcão sem taxa fixa',       taxaFixaPorItem($balcao), 0.0);
confere('taxa fixa por item: PedeJá 2,50 / 1 item',       taxaFixaPorItem($app), 2.5);
confere('taxa fixa por item: 2,50 em pedido de 2 itens',  taxaFixaPorItem(['taxas_fixas' => ['Entrega' => 2.5], 'itens_por_pedido' => 2]), 1.25);

$cBalcao = contribuicao($cenario['produto'], $balcao);
$cApp    = contribuicao($cenario['produto'], $app);
confere('C2 Balcão: R$ 11,73 por lanche (53,3%)',  [round($cBalcao['valor'], 2), round($cBalcao['percentual'], 1)], [11.73, 53.3]);
confere('C3 PedeJá: R$ 3,21 por lanche (13,4%)',   [round($cApp['valor'], 2), round($cApp['percentual'], 1)], [3.21, 13.4]);
confere('PedeJá: comissão de 27% = R$ 6,48',        round($cApp['taxas']['Comissão'], 2), 6.48);
confere('precisão total: PedeJá não arredonda antes', round($cApp['valor'], 3), 3.212);

$rx = raioX($cenario['produto'], $app);
confere('raio-x PedeJá: de cada R$ 1, 40 centavos são custo, 27 comissão, 13 sobram',
    [round($rx['Custo do produto'], 2), round($rx['Comissão'], 2), round($rx['Entrega Grátis'], 2), round($rx['Sobra'], 2)], [0.4, 0.27, 0.1, 0.13]);
confere('raio-x: as partes somam R$ 1',          round(array_sum($rx), 10), 1.0);
confere('raio-x: preço zero não divide por zero', raioX($cenario['produto'], ['preco' => 0] + $app), []);

$mes = resultadoMes($cenario);
confere('C4 mês: contribuição 9.928,80; custos 7.400,00; resultado 2.528,80; falta 1.471,20 do pró-labore',
    array_map(fn($v) => round($v, 2), $mes), ['contribuicao_total' => 9928.8, 'custos_fixos' => 7400.0, 'resultado' => 2528.8, 'falta_pro_labore' => 1471.2]);

$precoApp = precoNecessario($cenario['produto'], $app, 11.73);
confere('C5 PedeJá: para deixar R$ 11,73 precisa cobrar R$ 37,35', round($precoApp, 2), 37.35);
confere('C5 conferência: nesse preço sobra R$ 11,73',  round(contribuicao($cenario['produto'], ['preco' => $precoApp] + $app)['valor'], 2), 11.73);
confere('taxas de 100% ou mais: não há preço',          precoNecessario($cenario['produto'], ['taxas_percentuais' => ['Tudo' => 100.0]] + $app, 5), null);

$tiposDeAlerta = fn(array $c) => array_map(fn($a) => $a['tipo'] . (isset($a['canal']) ? " {$a['canal']}" : ''), alertas($c));
confere('C3/C4 alertas: PedeJá abaixo de 20% e mês abaixo do pró-labore', $tiposDeAlerta($cenario), ['margem Aplicativo PedeJá', 'pro_labore']);
confere('margem mínima configurável: com 10% o PedeJá sai do alerta',     $tiposDeAlerta(['margem_minima' => 10.0] + $cenario), ['pro_labore']);
$prejuizo = $cenario;
$prejuizo['canais'][1]['preco'] = 10.0;
confere('canal no prejuízo: alerta de negativo, sem repetir o de margem', $tiposDeAlerta($prejuizo), ['negativa Aplicativo PedeJá', 'pro_labore']);

$semEntrega = simular($cenario, [1 => ['taxas_fixas' => ['Entrega Grátis' => '0']]]);
$mesSemEntrega = resultadoMes($semEntrega);
confere('C6 PedeJá sem Entrega Grátis: R$ 5,71 por lanche; resultado 4.778,80',
    [round(contribuicao($semEntrega['produto'], $semEntrega['canais'][1])['valor'], 2), round($mesSemEntrega['resultado'], 2)], [5.71, 4778.8]);
confere('C6 alerta de pró-labore desaparece',      in_array('pro_labore', array_column(alertas($semEntrega), 'tipo')), false);
confere('C7 Balcão com volume 0: resultado −4.509,20', round(resultadoMes(simular($cenario, [0 => ['volume' => '0']]))['resultado'], 2), -4509.2);
confere('simular não muda o cenário original',     $cenario['canais'][1]['taxas_fixas']['Entrega Grátis'], 2.5);
confere('simular ignora texto, negativo e taxa inexistente',
    simular($cenario, [0 => ['preco' => 'abc', 'volume' => '-5', 'taxas_fixas' => ['Inventada' => '9']]]), $cenario);

$linhas = fn(array $lista) => array_map(fn($n, $v) => ['nome' => $n, 'valor' => (string) $v], array_keys($lista), $lista);
$formulario = [
    'produto' => 'X-Burguer',
    'ficha'   => [...$linhas($cenario['produto']['ficha']), ['nome' => '', 'valor' => '']],
    'canais'  => [...array_map(fn($c) => [
        'nome' => $c['nome'], 'preco' => str_replace('.', ',', (string) $c['preco']), 'embalagem' => (string) $c['embalagem'],
        'volume' => (string) $c['volume'], 'itens_por_pedido' => (string) $c['itens_por_pedido'],
        'taxas_percentuais' => $linhas($c['taxas_percentuais']), 'taxas_fixas' => $linhas($c['taxas_fixas']),
    ], $cenario['canais']), ['nome' => '']],
    'custos_fixos'  => $linhas($cenario['custos_fixos']),
    'pro_labore'    => '4000',
    'margem_minima' => '20',
];
$lido = cenarioDoFormulario($formulario);
confere('cadastro: formulário com os dados do desafio dá o mesmo resultado do mês',
    [$lido['erros'], round(resultadoMes($lido['cenario'])['resultado'], 2)], [[], 2528.8]);
confere('cadastro: linha com nome em branco é ignorada', [count($lido['cenario']['produto']['ficha']), count($lido['cenario']['canais'])], [5, 2]);

$ruim = $formulario;
$ruim['ficha'][0]['valor'] = 'um real';
$ruim['canais'][0]['itens_por_pedido'] = '0';
$ruim['pro_labore'] = '-10';
confere('cadastro: avisa cada valor inválido', cenarioDoFormulario($ruim)['erros'], [
    'Ficha técnica, "Pão": valor inválido.',
    'Pró-labore: valor inválido.',
    'Balcão, itens por pedido: precisa ser pelo menos 1.',
]);
confere('simular aceita vírgula: preço "26,50"',  simular($cenario, [1 => ['preco' => '26,50']])['canais'][1]['preco'], 26.5);
confere('formulário malformado não quebra: dá erros, sem aviso do PHP',
    count(cenarioDoFormulario(['produto' => ['x'], 'ficha' => 'abc', 'canais' => ['abc', ['nome' => ['x']]]])['erros']), 5);
confere('simulação malformada é ignorada',  simular($cenario, ['abc', [ 'preco' => ['1'], 'taxas_fixas' => 'x']]), $cenario);
confere('números digitados: "22,50", "22.50", "1.234,56", "2800", "", "-1", "abc"',
    array_map('numeroDigitado', ['22,50', '22.50', '1.234,56', '2800', '', '-1', 'abc']), [22.5, 22.5, 1234.56, 2800.0, null, null, null]);
