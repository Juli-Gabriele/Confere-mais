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

**Testes:**

```
php teste/teste.php
```

Cada linha mostra `✓` ou `✗`. Os testes cobrem os 16 critérios de aceite do desafio (9 da conferência, 7 da calculadora), além das regras e dos casos de erro.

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
- **Erros com mensagem clara.** Uma linha inválida no CSV não derruba a tela. Ela fica de fora e aparece um aviso dizendo o arquivo, a linha e o motivo. No cadastro da calculadora, cada valor inválido gera uma mensagem, e nada é salvo até tudo estar certo.
- **Simulação sem perder o original.** A simulação vai no endereço da página e não é salva. O cadastro só muda quando o lojista clica em "Salvar cadastro". Durante a simulação, os cards mostram o valor original ao lado.
- **Testes sem PHPUnit.** Um script simples (`teste/teste.php`) com uma função `confere()`, para rodar sem instalar nada. Os testes usam uma cópia dos dados em `teste/dados/`, para que trocar os arquivos pela tela não quebre os testes.

## O que ficou de fora

- **Diferenciais não feitos:** publicação na internet, explicação do resultado gerada por IA e importação do relatório de vendas com NSU.
- **Um produto só na calculadora.** O cadastro tem um produto, como no desafio.
- **Envio de CSV sem conferência prévia.** Ao trocar um arquivo pela tela, o novo substitui o anterior antes de ser validado. Se o arquivo enviado estiver errado, as linhas inválidas aparecem no aviso, mas o arquivo anterior já foi substituído.
- **Sem login e sem vários lojistas.** Os dados são de um comerciante só.

## O que eu faria com mais tempo

- Validar o CSV enviado antes de substituir o arquivo em uso, e guardar a versão anterior.
- Publicar o sistema na internet.
- Gerar a explicação para o comerciante com IA a partir dos números já calculados, por exemplo: "Dona Marta, está tudo certo, exceto R$ 147,02 do dia 08/10".
- Importar o relatório da maquininha com NSU, para apontar qual venda causou a divergência.
- Vários produtos na calculadora, e guardar simulações para comparar depois.
- Trocar os arquivos por SQLite, se houver vários lojistas ou histórico de meses.
