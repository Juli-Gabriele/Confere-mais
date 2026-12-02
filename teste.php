<?php
require_once __DIR__ . '/src/Conciliacao.php';

function confere(string $nome, $obtido, $esperado): void {
    if ($obtido === $esperado) {
        echo "✓ $nome\n";
    } else {
        echo "✗ $nome — esperado: " . var_export($esperado, true) . ", obtido: " . var_export($obtido, true) . "\n";
    }
}

echo "\n--- lerArquivoCsv ---\n";
$vendas = lerArquivoCsv(__DIR__ . '/dados/vendas.csv', ['data', 'modalidade', 'valor_bruto', 'parcelas']);
confere('lê as 13 vendas', count($vendas['linhas']), 13);
confere('sem erros', $vendas['erros'], []);
confere('primeira venda é de 05/10', $vendas['linhas'][0]['data'], '2026-10-05');

echo "\n--- paraCentavos ---\n";
confere('1240.00 vira 124000', paraCentavos('1240.00'), 124000);
confere('-79.90 vira -7990', paraCentavos('-79.90'), -7990);
confere('5.5 vira 550', paraCentavos('5.5'), 550);
confere('1240 vira 124000', paraCentavos('1240'), 124000);
confere('abc é inválido', paraCentavos('abc'), null);

echo "\n--- dataValida ---\n";
confere('2026-10-05 é válida', dataValida('2026-10-05'), true);
confere('2026-02-30 não existe', dataValida('2026-02-30'), false);
confere('05/10/2026 formato errado', dataValida('05/10/2026'), false);

echo "\n--- inteiroValido ---\n";
confere('3 é inteiro', inteiroValido('3'), true);
confere('1.5 não é inteiro', inteiroValido('1.5'), false);
confere('vazio não é inteiro', inteiroValido(''), false);

echo "\n--- carregarTaxas ---\n";
$resultado = carregarTaxas(__DIR__ . '/dados/taxas.csv');
$taxas = $resultado['taxas'];
confere('lê as 4 taxas', count($taxas), 4);
confere('sem erros', $resultado['erros'], []);
confere('1.50 vira 150', $taxas[0]['taxa'], 150);

echo "\n--- taxaVigente ---\n";
confere('débito 05/10 usa 1,50%', taxaVigente($taxas, 'DEBITO', '2026-10-05')['taxa'], 150);
confere('débito 06/10 ainda usa 1,50%', taxaVigente($taxas, 'DEBITO', '2026-10-06')['taxa'], 150);
confere('débito 07/10 usa 1,99%', taxaVigente($taxas, 'DEBITO', '2026-10-07')['taxa'], 199);
confere('crédito 08/10 usa 3,20%', taxaVigente($taxas, 'CREDITO', '2026-10-08')['taxa'], 320);
confere('venda de 2025 não tem taxa', taxaVigente($taxas, 'DEBITO', '2025-01-01'), null);