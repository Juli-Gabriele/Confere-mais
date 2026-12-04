<?php
require_once __DIR__ . '/../src/Calculadora.php';

$arquivo = __DIR__ . '/../dados/calculadora.json';

// ===== Salvar cadastro =====

$errosCadastro = [];
$digitado = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lido = cenarioDoFormulario($_POST);
    if (!$lido['erros']) {
        salvarCenario($arquivo, $lido['cenario']);
        header('Location: calculadora.php?salvo=1');
        exit;
    }
    $errosCadastro = $lido['erros'];
    $digitado = $lido['cenario'];
}

// ===== Cálculos =====

['cenario' => $original, 'erros' => $errosArquivo] = carregarCenario($arquivo);

// Valores vazios para quando o cadastro não abre; a tela só usa estes dados se houver cadastro.
$cenario   = [];
$simulando = false;
$mes       = [];
$mesAntes  = [];
$avisos    = [];
$porCanal  = [];

if ($original) {
    $mudancas  = $_GET['sim'] ?? [];
    $cenario   = simular($original, is_array($mudancas) ? $mudancas : []);
    $simulando = $cenario !== $original;

    $mes        = resultadoMes($cenario);
    $mesAntes   = resultadoMes($original);
    $avisos     = alertas($cenario);
    foreach ($cenario['canais'] as $i => $canal) {
        $alvo = numeroDigitado(valorEm($_GET, 'alvo', $i));
        $porCanal[$i] = [
            'contribuicao' => contribuicao($cenario['produto'], $canal),
            'raio_x'       => raioX($cenario['produto'], $canal),
            'alvo'         => $alvo,
            'preco_alvo'   => $alvo === null ? null : precoNecessario($cenario['produto'], $canal, $alvo),
        ];
    }
}
$formulario = $digitado ?? $original;

// ===== Formatação (arredonda só aqui, na exibição) =====

function h(string $texto): string {
    return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
}

function dinheiro(float $valor): string {
    return ($valor < -0.004 ? '−' : '') . 'R$ ' . number_format(abs($valor), 2, ',', '.');
}

function porcento(float $valor): string {
    return number_format($valor, 1, ',', '.') . '%';
}

// O que é cada parte do raio-x, em palavras de comerciante. Taxa com outro nome usa a explicação genérica do tipo dela.
function glossario(array $canais): array {
    $conhecidas = [
        'imposto'          => 'A parte do preço que vai para o governo em cada venda.',
        'cartão ou pix'    => 'O que a maquininha ou o banco cobra para receber o pagamento do cliente.',
        'comissão'         => 'A parte de cada venda que o aplicativo fica por mostrar a sua loja e trazer o pedido.',
        'pagamento online' => 'O que o aplicativo cobra quando o cliente paga pelo próprio app.',
        'entrega grátis'   => 'O que você paga ao aplicativo em cada pedido para o cliente não pagar a entrega.',
    ];
    $termos = ['Custo do produto' => 'O que você gasta para fazer o lanche: os ingredientes da ficha técnica mais a embalagem daquele canal.'];
    foreach ($canais as $canal) {
        foreach (array_keys($canal['taxas_percentuais']) as $nome) {
            $termos[$nome] ??= $conhecidas[mb_strtolower($nome)] ?? 'Taxa cobrada em porcentagem sobre o preço de cada lanche.';
        }
        foreach (array_keys($canal['taxas_fixas']) as $nome) {
            $termos[$nome] ??= $conhecidas[mb_strtolower($nome)] ?? 'Valor cobrado em cada pedido, dividido pelos lanches do pedido.';
        }
    }
    $termos['Sobra para você'] = 'O que fica de cada lanche depois de pagar o produto e as taxas. É dessa sobra que saem o aluguel, a energia, o funcionário e o seu pró-labore.';
    return $termos;
}

// Valor para dentro de um campo: 22.0 → "22", 2.5 → "2,5".
function campo(float $valor): string {
    return str_replace('.', ',', (string) round($valor, 4));
}

function textoDoAlerta(array $alerta, array $cenario): string {
    return match ($alerta['tipo']) {
        'negativa'   => "{$alerta['canal']}: cada lanche dá prejuízo de " . dinheiro(abs($alerta['valor'])) . '.',
        'margem'     => "{$alerta['canal']}: cada lanche deixa só " . porcento($alerta['percentual'])
                        . ' do preço. O mínimo desejado é ' . porcento($cenario['margem_minima']) . '.',
        'pro_labore' => 'O mês fecha ' . dinheiro($alerta['falta']) . ' abaixo do pró-labore de ' . dinheiro($cenario['pro_labore']) . '.',
    };
}

$cores = ['#64748b', '#f59e0b', '#fb923c', '#f97316', '#ea580c', '#c2410c', '#9a3412'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Confere+ · Calculadora de preço</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main>
    <header class="topo">
        <div>
            <h1>Confere+</h1>
            <p>Calculadora de preço por canal</p>
        </div>
        <nav class="menu">
            <a href="index.php">Conferência do cartão</a>
            <a href="calculadora.php" class="ativa">Calculadora de preço</a>
        </nav>
    </header>

    <?php if (isset($_GET['salvo'])): ?>
        <p class="faixa ok">Cadastro salvo.</p>
    <?php endif; ?>

    <?php if ($errosArquivo || $errosCadastro): ?>
        <div class="faixa aviso">
            <strong><?= $errosCadastro ? 'O cadastro não foi salvo. Corrija:' : 'Não foi possível abrir o cadastro:' ?></strong>
            <ul><?php foreach ([...$errosArquivo, ...$errosCadastro] as $erro): ?><li><?= h($erro) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($original): ?>

    <?php if ($simulando): ?>
        <p class="faixa simulacao">Você está vendo uma <strong>simulação</strong>. O cadastro não mudou. <a href="calculadora.php">Voltar ao original</a></p>
    <?php endif; ?>

    <section class="cartoes">
        <div class="cartao">
            <span>Sobra dos lanches no mês</span>
            <strong><?= dinheiro($mes['contribuicao_total']) ?></strong>
            <small><?= $simulando ? 'Original: ' . dinheiro($mesAntes['contribuicao_total']) : 'Depois de custos e taxas' ?></small>
        </div>
        <div class="cartao">
            <span>Custos fixos do mês</span>
            <strong><?= dinheiro($mes['custos_fixos']) ?></strong>
            <small><?= h(implode(', ', array_keys($cenario['custos_fixos']))) ?: 'Nenhum' ?></small>
        </div>
        <div class="cartao">
            <span>Resultado do mês</span>
            <strong class="<?= $mes['resultado'] < 0 ? 'vermelho' : '' ?>"><?= dinheiro($mes['resultado']) ?></strong>
            <small><?= $simulando ? 'Original: ' . dinheiro($mesAntes['resultado']) : 'O que sobra para você' ?></small>
        </div>
        <div class="cartao">
            <span>Pró-labore desejado</span>
            <strong><?= dinheiro($cenario['pro_labore']) ?></strong>
            <small class="<?= $mes['falta_pro_labore'] > 0 ? 'vermelho' : '' ?>"><?= $mes['falta_pro_labore'] > 0 ? 'Faltam ' . dinheiro($mes['falta_pro_labore']) : 'Garantido' ?></small>
        </div>
    </section>

    <section class="atencao">
        <div class="sub <?= $avisos ? 'problema' : '' ?>">
            <h3>Atenção</h3>
            <?php foreach ($avisos as $alerta): ?>
                <p><?= h(textoDoAlerta($alerta, $cenario)) ?></p>
            <?php endforeach; ?>
            <?php if (!$avisos): ?>
                <p class="calmo">Nenhum alerta: todos os canais acima de <?= porcento($cenario['margem_minima']) ?> e o pró-labore garantido.</p>
            <?php endif; ?>
        </div>
    </section>

    <form method="get" id="canais">
        <div class="agenda-topo">
            <h2>Quanto cada lanche deixa, por canal</h2>
        </div>
        <div class="canais">
            <?php foreach ($cenario['canais'] as $i => $canal): $c = $porCanal[$i]['contribuicao']; ?>
                <article class="canal">
                    <h3><?= h($canal['nome']) ?></h3>
                    <p class="deixa">Cada lanche de <?= dinheiro($canal['preco']) ?> deixa
                        <strong class="<?= $c['valor'] < 0 ? 'vermelho' : '' ?>"><?= dinheiro($c['valor']) ?></strong>
                        <small>(<?= porcento($c['percentual']) ?> do preço)</small></p>

                    <?php if ($porCanal[$i]['raio_x']): $n = 0; ?>
                        <p class="rotulo">De cada R$ 1,00 do preço:</p>
                        <div class="barra" aria-hidden="true">
                            <?php foreach ($porCanal[$i]['raio_x'] as $parte => $fracao): ?>
                                <span style="width: <?= max(0, $fracao * 100) ?>%; background: <?= $parte === 'Sobra' ? '#16a34a' : $cores[$n++ % count($cores)] ?>"></span>
                            <?php endforeach; ?>
                        </div>
                        <ul class="partes">
                            <?php $n = 0; foreach ($porCanal[$i]['raio_x'] as $parte => $fracao): ?>
                                <li class="<?= $parte === 'Sobra' ? 'sobra' : '' ?>">
                                    <i style="background: <?= $parte === 'Sobra' ? '#16a34a' : $cores[$n++ % count($cores)] ?>"></i>
                                    <?= $parte === 'Sobra' ? 'Sobra para você' : h($parte) ?>                                    <b class="<?= $fracao < 0 ? 'vermelho' : '' ?>"><?= dinheiro($fracao) ?></b>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <details class="simular" <?= $simulando ? 'open' : '' ?>>
                        <summary>Simular mudanças</summary>
                        <div class="campos">
                            <label>Preço (R$) <input name="sim[<?= $i ?>][preco]" value="<?= campo($canal['preco']) ?>" inputmode="decimal"></label>
                            <label>Lanches por mês <input name="sim[<?= $i ?>][volume]" value="<?= campo($canal['volume']) ?>" inputmode="numeric"></label>
                            <?php foreach ($canal['taxas_percentuais'] as $nome => $valor): ?>
                                <label><?= h($nome) ?> (%) <input name="sim[<?= $i ?>][taxas_percentuais][<?= h($nome) ?>]" value="<?= campo($valor) ?>" inputmode="decimal"></label>
                            <?php endforeach; ?>
                            <?php foreach ($canal['taxas_fixas'] as $nome => $valor): ?>
                                <label><?= h($nome) ?> (R$ por pedido) <input name="sim[<?= $i ?>][taxas_fixas][<?= h($nome) ?>]" value="<?= campo($valor) ?>" inputmode="decimal"></label>
                            <?php endforeach; ?>
                        </div>
                    </details>

                    <div class="alvo">
                        <label>Quero que cada lanche deixe (R$)
                            <input name="alvo[<?= $i ?>]" value="<?= $porCanal[$i]['alvo'] === null ? '' : campo($porCanal[$i]['alvo']) ?>" inputmode="decimal" placeholder="ex.: 10,00">
                        </label>
                        <?php if ($porCanal[$i]['alvo'] !== null): ?>
                            <p><?= $porCanal[$i]['preco_alvo'] === null
                                ? 'Não há preço possível: as taxas somam 100% ou mais.'
                                : 'Precisa cobrar <strong>' . dinheiro($porCanal[$i]['preco_alvo']) . '</strong> neste canal.' ?></p>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
            <aside class="glossario">
                <h3>O que é cada parte</h3>
                <dl>
                    <?php foreach (glossario($cenario['canais']) as $termo => $explicacao): ?>
                        <dt><?= h($termo) ?></dt>
                        <dd><?= h($explicacao) ?></dd>
                    <?php endforeach; ?>
                </dl>
            </aside>
        </div>
        <p class="acoes">
            <button class="botao">Calcular</button>
            <?php if ($simulando || array_filter($porCanal, fn($p) => $p['alvo'] !== null)): ?>
                <a href="calculadora.php" class="botao discreto">Voltar ao original</a>
            <?php endif; ?>
        </p>
    </form>

    <?php endif; ?>

    <?php if ($formulario): ?>
    <details class="cadastro" <?= $errosCadastro ? 'open' : '' ?>>
        <summary>Cadastro do produto, canais e custos</summary>
        <form method="post">
            <p class="dica">Para tirar um item, apague o nome. Para incluir, use as linhas em branco.</p>

            <fieldset>
                <legend>Produto e ficha técnica</legend>
                <label>Nome do produto <input name="produto" value="<?= h($formulario['produto']['nome']) ?>"></label>
                <?php $k = 0; foreach ([...$formulario['produto']['ficha'], '' => null, ' ' => null] as $nome => $valor): ?>
                    <div class="linha">
                        <input name="ficha[<?= $k ?>][nome]" value="<?= h(trim($nome)) ?>" placeholder="Item" aria-label="Item">
                        <input name="ficha[<?= $k++ ?>][valor]" value="<?= $valor === null ? '' : campo($valor) ?>" placeholder="Custo (R$)" aria-label="Custo (R$)" inputmode="decimal">
                    </div>
                <?php endforeach; ?>
            </fieldset>

            <?php foreach ([...$formulario['canais'], null] as $i => $canal): ?>
                <fieldset>
                    <legend><?= $canal ? h($canal['nome']) : 'Novo canal (opcional)' ?></legend>
                    <div class="campos">
                        <label>Nome do canal <input name="canais[<?= $i ?>][nome]" value="<?= h($canal['nome'] ?? '') ?>"></label>
                        <label>Preço (R$) <input name="canais[<?= $i ?>][preco]" value="<?= $canal ? campo($canal['preco']) : '' ?>" inputmode="decimal"></label>
                        <label>Embalagem (R$) <input name="canais[<?= $i ?>][embalagem]" value="<?= $canal ? campo($canal['embalagem']) : '0' ?>" inputmode="decimal"></label>
                        <label>Lanches por mês <input name="canais[<?= $i ?>][volume]" value="<?= $canal ? campo($canal['volume']) : '0' ?>" inputmode="numeric"></label>
                        <label>Itens por pedido <input name="canais[<?= $i ?>][itens_por_pedido]" value="<?= $canal ? campo($canal['itens_por_pedido']) : '1' ?>" inputmode="decimal"></label>
                    </div>
                    <?php foreach (['taxas_percentuais' => 'Taxas sobre o preço (%)', 'taxas_fixas' => 'Taxas fixas por pedido (R$)'] as $lista => $titulo): ?>
                        <p class="rotulo"><?= $titulo ?></p>
                        <?php $k = 0; foreach ([...($canal[$lista] ?? []), '' => null] as $nome => $valor): ?>
                            <div class="linha">
                                <input name="canais[<?= $i ?>][<?= $lista ?>][<?= $k ?>][nome]" value="<?= h($nome) ?>" placeholder="Nome da taxa" aria-label="Nome da taxa">
                                <input name="canais[<?= $i ?>][<?= $lista ?>][<?= $k++ ?>][valor]" value="<?= $valor === null ? '' : campo($valor) ?>" placeholder="Valor" aria-label="Valor" inputmode="decimal">
                            </div>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>

            <fieldset>
                <legend>Custos fixos e metas do mês</legend>
                <?php $k = 0; foreach ([...$formulario['custos_fixos'], '' => null] as $nome => $valor): ?>
                    <div class="linha">
                        <input name="custos_fixos[<?= $k ?>][nome]" value="<?= h($nome) ?>" placeholder="Custo fixo" aria-label="Custo fixo">
                        <input name="custos_fixos[<?= $k++ ?>][valor]" value="<?= $valor === null ? '' : campo($valor) ?>" placeholder="Valor (R$)" aria-label="Valor (R$)" inputmode="decimal">
                    </div>
                <?php endforeach; ?>
                <div class="campos">
                    <label>Pró-labore desejado (R$) <input name="pro_labore" value="<?= campo($formulario['pro_labore']) ?>" inputmode="decimal"></label>
                    <label>Margem mínima (%) <input name="margem_minima" value="<?= campo($formulario['margem_minima']) ?>" inputmode="decimal"></label>
                </div>
            </fieldset>

            <button class="botao">Salvar cadastro</button>
        </form>
    </details>
    <?php endif; ?>
</main>
</body>
</html>
