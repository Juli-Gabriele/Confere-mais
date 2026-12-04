# Confere+

Sistema para o comerciante associado da ACIP/CDL Patrocínio, com dois módulos:

- **Conferência do cartão** (Módulo 1): a Dona Marta carrega as vendas e o extrato e vê, em uma tela, o que a maquininha pagou certo, o que ainda vai cair e o que está errado.
- **Calculadora de preço por canal** (Módulo 2): o Seu Joaquim vê quanto cada lanche realmente deixa no balcão e no aplicativo, e simula mudanças de preço, taxa e volume antes de decidir.

## Como instalar e rodar

Precisa de **PHP 8.1 ou mais novo**. Não há dependências para instalar.

**Com XAMPP:** coloque a pasta do projeto em `htdocs`, inicie o Apache e abra
<http://localhost/Confere+/public/>.

**Sem XAMPP**, com o servidor embutido do PHP:

```
php -S localhost:8000 -t public
```

e abra <http://localhost:8000>.

Para conferir com os dados do desafio, use **Conferir até o dia 13/10/2026** na tela de conferência. A calculadora já abre com o X-Burguer, o Balcão e o PedeJá cadastrados.

**Testes:**

```
php teste/teste.php
```

Cada linha mostra `✓` ou `✗`. Os 16 critérios de aceite do desafio têm nome próprio na saída: **M1-C1 a M1-C9** (conferência) e **M2-C1 a M2-C7** (calculadora). Além deles, há testes de:

- cada regra: taxa por vigência, dias úteis, feriados, parcelas, arredondamento, tolerância de R$ 0,05, Pendente e Atrasado;
- outros CSV, diferentes dos do desafio, com o resultado calculado à mão: feriado seguido de fim de semana, crédito caindo no Natal, parcela caindo no domingo, dois repasses no mesmo dia;
- arquivos com problema: vazio, inexistente, linha com coluna a mais ou a menos, data, valor, taxa ou parcela inválidos, arquivo do Excel;
- cadastro e simulação da calculadora com valores inválidos ou malformados;
- as duas telas abertas como no navegador, conferindo que não há erro do PHP.

## Formato dos arquivos

Os CSV ficam em `dados/` e podem ser trocados pela tela, no botão "Trocar arquivos CSV". Cada arquivo precisa:

- ter na primeira linha os nomes das colunas, como nos exemplos do desafio;
- separar as colunas com **vírgula**;
- usar **ponto** nos centavos (`1240.00`) e datas no formato **ano-mês-dia** (`2026-10-05`).

O arquivo salvo pelo Excel como "CSV UTF-8" é aceito. O Excel em português separa as colunas com ponto e vírgula; nesse caso a tela avisa e pede para salvar separado por vírgula.

## Estrutura

```
public/       telas: index.php (conferência), calculadora.php, style.css
src/          regras e cálculos, sem HTML
  Csv.php           leitura e validação dos CSV
  Conciliacao.php   taxas, prazos, agenda, conciliação e resumo
  Calculadora.php   custo, contribuição, raio-x, resultado, alertas, simulação
dados/        arquivos que as telas usam (os CSV e o calculadora.json)
teste/        teste.php e uma cópia dos dados do desafio, só para os testes
```

## Decisões técnicas

- **PHP puro, sem framework nem banco.** É o que domino e roda no XAMPP sem configuração. O sistema é pequeno, e sem framework cada linha que roda está no projeto e posso explicá-la.
- **Arquivos no lugar de banco de dados.** Os dados do desafio já vêm em CSV, e o desafio aceita arquivos. A conferência lê os quatro CSV de `dados/`, e a tela permite trocá-los. A calculadora guarda o cadastro em `dados/calculadora.json`.
- **Regras vêm dos dados, não do código.** Taxas, vigências, prazos e tipo de prazo (dias úteis ou corridos) vêm de `taxas.csv`. Os feriados vêm de `feriados.csv`. Na calculadora, ficha técnica, canais, taxas, custos fixos, pró-labore e margem mínima vêm do cadastro. Mudar um contrato ou incluir um feriado é editar um arquivo.
- **Cálculos separados da tela.** Tudo o que calcula está em `src/` e não gera HTML. As telas em `public/` só leem os dados, chamam as funções e formatam o resultado. Por isso os testes chamam as mesmas funções que as telas.
- **Dinheiro em centavos na conferência.** Valores são convertidos para centavos inteiros na leitura do CSV. A taxa é arredondada por recebível, com meio centavo para cima, usando só inteiros (`calcularTaxa`). Assim a soma do dia bate com o extrato sem erro de arredondamento.
- **Precisão total na calculadora.** O desafio pede para calcular sem arredondar e só arredondar na exibição (regra 8). As funções trabalham com o número cheio, e só a tela formata em R$ com 2 casas.
- **Data da conferência.** A tela pede "Conferir até o dia". Só entram vendas e lançamentos do extrato até essa data, e ela decide o que é Pendente (ainda não venceu) e o que é Atrasado (venceu e não caiu).
- **Erros com mensagem clara.** Uma linha inválida no CSV não derruba a tela. Ela fica de fora e aparece um aviso dizendo o arquivo, a linha e o motivo. Um CSV enviado pela tela só substitui o atual se não tiver nenhum erro; se tiver, o anterior continua valendo e a tela mostra o que corrigir. No cadastro da calculadora, cada valor inválido gera uma mensagem, e nada é salvo até tudo estar certo.
- **Simulação sem perder o original.** A simulação vai no endereço da página e não é salva. O cadastro só muda quando o lojista clica em "Salvar cadastro". Durante a simulação, os cards mostram o valor original ao lado.
- **Tela em linguagem de comerciante.** Os cards usam "Você vendeu", "Já caiu", "Ainda vai cair" e "Atenção". Cada problema vem com o que fazer, por exemplo: "Ligue para a PagFácil e informe o dia e o valor". Na calculadora, o raio-x mostra quanto de cada R$ 1 vai para cada parte, e um bloco ao lado explica o que é cada uma (imposto, comissão, sobra). As telas se reorganizam em uma coluna em telas estreitas.
- **Testes sem PHPUnit.** Um script simples (`teste/teste.php`) com uma função `confere()`, para rodar sem instalar nada. Os testes usam uma cópia dos dados em `teste/dados/`, para que trocar os arquivos pela tela não quebre os testes. Cada tela roda em um PHP separado no teste, porque as duas definem a mesma função de formatação.

## O que ficou de fora

- **Diferenciais:** foram feitos os testes automatizados dos critérios de aceite e o ajuste para telas estreitas. Ficaram de fora a publicação na internet, a explicação do resultado gerada por IA e a importação do relatório de vendas com NSU.
- **CSV com ponto e vírgula e vírgula nos centavos.** É o padrão do Excel em português. A tela recusa e explica, mas não converte.
- **Arquivo só com o cabeçalho.** É aceito como "nenhuma venda" (ou nenhum lançamento) e, se enviado pela tela, substitui o atual.
- **Um produto só na calculadora.** O cadastro tem um produto, como no desafio.
- **Sem login e sem vários lojistas.** Os dados são de um comerciante só.
- **O teste das telas usa `dados/`.** Ele confere que as telas abrem e formatam os valores; os números em si são conferidos pelos outros testes, com a cópia dos dados.

## O que eu faria com mais tempo

- Guardar as versões anteriores dos CSV, para poder desfazer uma troca.
- Aceitar o CSV do Excel em português direto, com ponto e vírgula e vírgula nos centavos.
- Publicar o sistema na internet.
- Gerar a explicação para o comerciante com IA a partir dos números já calculados, por exemplo: "Dona Marta, está tudo certo, exceto R$ 147,02 do dia 08/10".
- Importar o relatório da maquininha com NSU, para apontar qual venda causou a divergência.
- Vários produtos na calculadora, e guardar simulações para comparar depois.
- Trocar os arquivos por SQLite, se houver vários lojistas ou histórico de meses.
