# Fluxo de caixa

Controle financeiro simples para um pequeno comércio: o que entrou, o que
saiu, o que ainda vai vencer. Muita lojinha controla isso num caderno ou
numa planilha que ninguém atualiza — aí o boleto vence, o aluguel atrasa e
o dono só descobre quando o fornecedor liga.

A ideia central do sistema é separar duas coisas que o caderno mistura:
**conta** (promessa: aluguel que vence dia 10, boleto do fornecedor, cliente
que comprou para pagar depois) e **lançamento** (dinheiro que já passou
pelo caixa). Conta só vira lançamento quando é baixada, então o saldo
nunca conta dinheiro que ainda não entrou.

É um projeto de estudo/portfólio, em PHP puro com MySQL, sem framework.
Não confundir com o [controle-fiado](https://github.com/0lucasf/controle-fiado),
que é a caderneta de crédito dos clientes; este aqui é o caixa da empresa.

## O que ele faz

- Painel com saldo geral, entradas/saídas/saldo do mês e totais em aberto
- Alerta de contas vencidas e vencendo nos próximos 7 dias, logo na
  primeira tela
- Lançamentos de entrada e saída com categoria, data e forma de pagamento
- Contas a pagar e a receber com vencimento; baixa registra data, forma
  de pagamento e valor real (pode ser diferente do previsto, por juros
  ou desconto) e cria o lançamento no caixa na mesma transação
- Desfazer baixa: apaga o lançamento e reabre a conta, para os dois lados
  continuarem batendo. Lançamento que veio de baixa não se exclui direto
- Resumo do mês por categoria (quanto foi para fornecedor, aluguel etc.)
- Categorias próprias de entrada e saída
- Login com `password_hash`, proteção CSRF, prepared statements e
  validação no servidor

## Como rodar

Precisa de PHP 8 e MySQL ou MariaDB (XAMPP serve).

1. Crie o banco e importe a estrutura com os exemplos:

   ```sql
   CREATE DATABASE fluxo_caixa CHARACTER SET utf8mb4;
   ```

   ```bash
   mysql -u root -p fluxo_caixa < database.sql
   ```

2. Copie `config.example.php` para `config.php` e ajuste usuário e senha
   do seu MySQL.

3. Suba o servidor embutido do PHP apontando para a pasta `public`:

   ```bash
   php -S localhost:8000 -t public
   ```

4. Abra http://localhost:8000 e entre com o usuário de teste:
   **dono@exemplo.com** / **caixa123**

Os exemplos são criados em relação à data da importação (lançamentos da
semana, uma conta vencida, outra vencendo), então o painel já abre com
movimento. Importar o `database.sql` de novo não duplica nada.

## Estrutura

```
public/         páginas (a raiz do servidor aponta para cá)
src/Caixa.php   regras: saldo, baixa de conta, contas urgentes
src/conexao.php conexão PDO e funções de apoio
database.sql    tabelas + categorias e exemplos
```

## Limitações

- Um único usuário, sem cadastro de usuários pela tela.
- Não emite boleto, não concilia extrato bancário e não calcula imposto —
  é controle interno, não sistema contábil.
- Conta parcelada precisa ser cadastrada parcela a parcela.
- Testado com PHP 8.3 e MariaDB 10.11.
