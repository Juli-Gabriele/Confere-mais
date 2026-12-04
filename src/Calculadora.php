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

?>