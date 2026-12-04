<?php
require_once __DIR__ . '/../src/Conciliacao.php';

$pasta = __DIR__ . '/../dados';
$arquivos = ['vendas' => 'Vendas', 'extrato' => 'Extrato do banco', 'taxas' => 'Taxas da maquininha', 'feriados' => 'Feriados'];

// ===== Envio de arquivos =====

// O arquivo novo só substitui o atual se não tiver nenhum erro; se tiver, o atual continua valendo.
$enviados = [];
$recusados = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Taxas primeiro: as vendas enviadas junto são conferidas com as taxas novas.
    foreach (['taxas', 'feriados', 'vendas', 'extrato'] as $nome) {
        $upload = $_FILES[$nome] ?? null;
        if (!$upload || $upload['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        // Pasta temporária própria, para o arquivo manter o nome (vendas.csv) nas mensagens de erro.
        $temporaria = sys_get_temp_dir() . '/confere-' . bin2hex(random_bytes(6));
        $novo = "$temporaria/$nome.csv";
        if ($upload['error'] !== UPLOAD_ERR_OK || !mkdir($temporaria) || !move_uploaded_file($upload['tmp_name'], $novo)) {
            $recusados[] = "$nome.csv: o envio falhou. Tente de novo.";
            if (is_dir($temporaria)) {
                rmdir($temporaria);
            }
            continue;
        }

        $errosNovo = errosDoArquivo($nome, $novo, carregarTaxas("$pasta/taxas.csv")['taxas']);
        if ($errosNovo) {
            array_push($recusados, ...$errosNovo);
            unlink($novo);
        } elseif (rename($novo, "$pasta/$nome.csv")) {
            $enviados[] = $arquivos[$nome];
        } else {
            $recusados[] = "$nome.csv: não foi possível gravar. O arquivo anterior continua valendo.";
            unlink($novo);
        }
        rmdir($temporaria);
    }
}

// ===== Cálculos =====

$hoje = $_GET['hoje'] ?? date('Y-m-d');
if (!dataValida($hoje)) {
    $hoje = date('Y-m-d');
}

$lidoTaxas    = carregarTaxas("$pasta/taxas.csv");
$lidoFeriados = carregarFeriados("$pasta/feriados.csv");
$lidoVendas   = carregarVendas("$pasta/vendas.csv", $lidoTaxas['taxas']);
$lidoExtrato  = carregarExtrato("$pasta/extrato.csv");

$erros = array_merge($lidoTaxas['erros'], $lidoFeriados['erros'], $lidoVendas['erros'], $lidoExtrato['erros']);

$vendas      = vendasAte($lidoVendas['vendas'], $hoje);
$agenda      = gerarAgenda($vendas, $lidoTaxas['taxas'], $lidoFeriados['feriados']);
$extrato     = extratoAte($lidoExtrato['extrato'], $hoje);
$conciliacao = conciliar($agenda, $extrato, $hoje);
$total       = resumo($vendas, $agenda, $extrato, $conciliacao);

// ===== Formatação =====

function reais(int $centavos): string {
    $sinal = $centavos < 0 ? '−' : '';
    return $sinal . 'R$ ' . number_format(abs($centavos) / 100, 2, ',', '.');
}

function dataBr(string $data): string {
    return date('d/m/Y', strtotime($data));
}

function nomeModalidade(string $modalidade): string {
    return match ($modalidade) {
        'DEBITO'            => 'Débito',
        'CREDITO'           => 'Crédito à vista',
        'CREDITO_PARCELADO' => 'Crédito parcelado',
        default             => $modalidade,
    };
}

function h(string $texto): string {
    return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
}

function diaSemana(string $data): string {
    return ['', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'][(int) date('N', strtotime($data))];
}

// Ex.: "Débito de 09/10 e 10/10 + Crédito parcelado de 08/10 (parcela 1/3)"
function origemDoDia(array $recebiveis): string {
    $grupos = [];
    foreach ($recebiveis as $r) {
        $venda = date('d/m', strtotime($r['data_venda']));
        if ($r['total_parcelas'] > 1) {
            $venda .= " (parcela {$r['parcela']}/{$r['total_parcelas']})";
        }
        $grupos[nomeModalidade($r['modalidade'])][] = $venda;
    }
    $partes = [];
    foreach ($grupos as $modalidade => $vendas) {
        $ultima = array_pop($vendas);
        $partes[] = "$modalidade de " . ($vendas ? implode(', ', $vendas) . " e $ultima" : $ultima);
    }
    return implode(' + ', $partes);
}

function fraseOrigem(array $recebiveis): string {
    if (!$recebiveis) {
        return 'Repasse sem venda anotada.';
    }
    return (count($recebiveis) > 1 ? 'Vendas no ' : 'Venda no ') . mb_strtolower(origemDoDia($recebiveis)) . '.';
}

$porDia = [];
foreach ($agenda as $r) {
    $porDia[$r['data_prevista']][] = $r;
}

$grupoDoStatus = ['Conciliado' => 'conciliados', 'Pendente' => 'receber', 'Divergente' => 'atencao', 'Atrasado' => 'atencao'];
$filtros = ['todos' => 'Todos', 'atencao' => 'Atenção', 'conciliados' => 'Conciliados', 'receber' => 'A receber'];
$contagem = ['todos' => count($conciliacao), 'atencao' => 0, 'conciliados' => 0, 'receber' => 0];
foreach ($conciliacao as $d) {
    $contagem[$grupoDoStatus[$d['status']]]++;
}

$filtro = $_GET['filtro'] ?? 'todos';
if (!isset($filtros[$filtro])) {
    $filtro = 'todos';
}
$linhas = array_filter($conciliacao, fn($d) => $filtro === 'todos' || $grupoDoStatus[$d['status']] === $filtro);

$divergentes = array_filter($conciliacao, fn($d) => $d['status'] === 'Divergente');
$atrasados   = array_filter($conciliacao, fn($d) => $d['status'] === 'Atrasado');
$foraDaMaquininha = array_filter($extrato, fn($l) => $l['tipo'] === 'outro');

$problemas = [];
if ($divergentes) {
    $problemas[] = count($divergentes) . (count($divergentes) > 1 ? ' divergências' : ' divergência');
}
if ($atrasados) {
    $problemas[] = count($atrasados) . (count($atrasados) > 1 ? ' atrasados' : ' atrasado');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Confere+</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main>
    <header class="topo">
        <div>
            <h1>Confere+</h1>
            <p>Conferência da maquininha</p>
        </div>
        <nav class="menu">
            <a href="index.php" class="ativa">Conferência do cartão</a>
            <a href="calculadora.php">Calculadora de preço</a>
        </nav>
        <form method="get" class="data">
            <label for="hoje">Conferir até o dia</label>
            <input type="date" id="hoje" name="hoje" value="<?= h($hoje) ?>">
            <button class="botao">Conferir</button>
            <a href="#arquivos" class="botao discreto">Trocar arquivos CSV</a>
        </form>
    </header>

    <?php if ($enviados): ?>
        <p class="faixa ok">Arquivos trocados: <?= h(implode(', ', $enviados)) ?>.</p>
    <?php endif; ?>

    <?php if ($recusados): ?>
        <div class="faixa aviso">
            <strong>Arquivo não trocado: corrija e envie de novo. O anterior continua valendo.</strong>
            <ul><?php foreach ($recusados as $erro): ?><li><?= h($erro) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($erros): ?>
        <div class="faixa aviso">
            <strong>Algumas linhas dos arquivos têm erro e ficaram de fora:</strong>
            <ul><?php foreach ($erros as $erro): ?><li><?= h($erro) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <section class="cartoes">
        <div class="cartao">
            <span>Você vendeu</span>
            <strong><?= reais($total['vendido']) ?></strong>
            <small>Taxas da maquininha: <?= reais($total['taxas']) ?></small>
        </div>
        <div class="cartao">
            <span>Já caiu (repasses)</span>
            <strong><?= reais($total['recebido']) ?></strong>
            <small>Aluguel POS: <?= reais($total['tarifas']) ?></small>
        </div>
        <div class="cartao">
            <span>Ainda vai cair</span>
            <strong><?= reais($total['a_receber']) ?></strong>
            <small>No prazo</small>
        </div>
        <div class="cartao">
            <span>Atenção</span>
            <strong class="<?= $problemas ? 'vermelho' : '' ?>"><?= reais($total['divergente'] + $total['atrasado']) ?></strong>
            <small><?= $problemas ? implode(', ', $problemas) : 'Nada para conferir' ?></small>
        </div>
    </section>

    <section class="atencao">
        <div class="sub <?= $divergentes ? 'problema' : '' ?>">
            <h3>Divergente <small>(valor diferente do esperado)</small></h3>
            <?php foreach ($divergentes as $data => $d): ?>
                <p><strong><?= dataBr($data) ?>:</strong> previsto <?= reais($d['previsto']) ?>, caiu <?= reais($d['recebido']) ?>
                    (<?= $d['diferenca'] < 0 ? 'faltou' : 'sobrou' ?> <?= reais(abs($d['diferenca'])) ?>).
                    <?= h(fraseOrigem($porDia[$data] ?? [])) ?> Ligue para a PagFácil e informe o dia e o valor.</p>
            <?php endforeach; ?>
            <?php if (!$divergentes): ?>
                <p class="calmo">Nenhuma diferença até <?= dataBr($hoje) ?>.</p>
            <?php endif; ?>
        </div>
        <div class="sub <?= $atrasados ? 'problema' : '' ?>">
            <h3>Atrasado <small>(venceu e não caiu)</small></h3>
            <?php foreach ($atrasados as $data => $d): ?>
                <p><strong><?= dataBr($data) ?>:</strong> previsto <?= reais($d['previsto']) ?>, não caiu nada.
                    <?= h(fraseOrigem($porDia[$data] ?? [])) ?> Ligue para a PagFácil e informe o dia e o valor.</p>
            <?php endforeach; ?>
            <?php if (!$atrasados): ?>
                <p class="calmo">Nenhum repasse atrasado até <?= dataBr($hoje) ?>.</p>
            <?php endif; ?>
        </div>
    </section>

    <section id="agenda">
        <div class="agenda-topo">
            <h2>Agenda de recebíveis</h2>
            <nav class="abas">
                <?php foreach ($filtros as $chave => $nome): ?>
                    <a href="?hoje=<?= h($hoje) ?>&filtro=<?= $chave ?>#agenda" class="<?= $filtro === $chave ? 'ativa' : '' ?>"><?= $nome ?> <small><?= $contagem[$chave] ?></small></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="tabela">
            <table>
                <thead>
                    <tr><th>Data prevista</th><th>Venda / Origem</th><th class="num">Previsto</th><th class="num">Recebido</th><th class="num">Diferença</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($linhas as $data => $d): ?>
                        <tr>
                            <td><?= dataBr($data) ?> <small><?= diaSemana($data) ?></small></td>
                            <td class="origem"><?= h(origemDoDia($porDia[$data] ?? [])) ?: 'Repasse não esperado' ?></td>
                            <td class="num"><?= reais($d['previsto']) ?></td>
                            <td class="num"><?= $d['recebido'] ? reais($d['recebido']) : '—' ?></td>
                            <td class="num <?= $d['status'] === 'Divergente' ? 'vermelho' : '' ?>"><?= $d['status'] === 'Pendente' ? '—' : reais($d['diferenca']) ?></td>
                            <td><span class="selo <?= strtolower($d['status']) ?>"><?= $d['status'] ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$linhas): ?>
                        <tr><td colspan="6" class="vazio">Nada aqui.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <details class="detalhe">
        <summary>Ver cada venda (taxa e valor líquido)</summary>
        <div class="tabela">
            <table>
                <thead>
                    <tr><th>Venda</th><th>Tipo</th><th>Cai em</th><th class="num">Vendido</th><th class="num">Taxa</th><th class="num">Líquido</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($agenda as $r): ?>
                        <tr>
                            <td><?= dataBr($r['data_venda']) ?></td>
                            <td><?= nomeModalidade($r['modalidade']) ?><?= $r['total_parcelas'] > 1 ? " {$r['parcela']}/{$r['total_parcelas']}" : '' ?></td>
                            <td><?= dataBr($r['data_prevista']) ?></td>
                            <td class="num"><?= reais($r['bruto']) ?></td>
                            <td class="num"><?= reais($r['taxa']) ?> <small>(<?= number_format($r['taxa_percentual'] / 100, 2, ',', '.') ?>%)</small></td>
                            <td class="num"><?= reais($r['liquido']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>

    <?php if ($foraDaMaquininha): ?>
        <section class="fora">
            <h3>Não é da maquininha <small>(fora da conferência)</small></h3>
            <ul>
                <?php foreach ($foraDaMaquininha as $l): ?>
                    <li><?= dataBr($l['data']) ?> — <?= h($l['historico']) ?> — <?= reais($l['valor']) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <section id="arquivos" class="arquivos">
        <h3>Trocar arquivos CSV</h3>
        <form method="post" enctype="multipart/form-data">
            <?php foreach ($arquivos as $nome => $rotulo): ?>
                <label><?= h($rotulo) ?> <small><?= $nome ?>.csv</small>
                    <input type="file" name="<?= $nome ?>" accept=".csv">
                </label>
            <?php endforeach; ?>
            <button class="botao">Enviar</button>
        </form>
        <p>Escolha só os arquivos que quer trocar. Os outros continuam como estão.</p>
    </section>
</main>
</body>
</html>
