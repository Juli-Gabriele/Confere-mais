<?php
require __DIR__ . '/src/Csv.php';
print_r(lerArquivoCsv(__DIR__ . '/dados/vendas.csv', ['data', 'modalidade', 'valor_bruto', 'parcelas']));
