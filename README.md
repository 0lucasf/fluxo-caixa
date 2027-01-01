# Fluxo de caixa

[![CI](https://github.com/0lucasf/fluxo-caixa/actions/workflows/ci.yml/badge.svg)](https://github.com/0lucasf/fluxo-caixa/actions/workflows/ci.yml)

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


## Telas

Capturas reais do sistema rodando localmente, com os dados fictícios de exemplo do `database.sql`:

![Painel do caixa com saldo e contas urgentes](docs/screenshots/painel.png)
![Contas a pagar e a receber](docs/screenshots/contas.png)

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

## Modelagem do banco

![Diagrama entidade-relacionamento do fluxo de caixa: categoria é opcional em contas e lançamentos (categoria_id aceita NULL) e conta_id do lançamento também aceita NULL sem chave única, então no banco uma conta pode ter zero ou muitos lançamentos; é a aplicação que, na baixa, gera exatamente um lançamento por conta. Usuarios é tabela isolada, só de login.](docs/diagrams/modelo-de-dados.svg)

[Ampliar diagrama](docs/diagrams/modelo-de-dados.svg)

Leitura do diagrama: a cardinalidade foi conferida no `database.sql` — FK marcada `NULL` é opcional (0..1) e campo sem marca é `NOT NULL`. O quadro inferior separa o que o **banco** garante (FK, `CHECK`, trigger, `ENUM`) do que a **aplicação** garante (regra no PHP). Fonte editável (Mermaid): [docs/diagrams/modelo-de-dados.mmd](docs/diagrams/modelo-de-dados.mmd).

## Regras de negócio e exemplo

- **Conta ≠ lançamento**: conta é promessa com vencimento; lançamento é
  dinheiro que já passou pelo caixa. O saldo só conta lançamento.
- **Baixa**: registra data, forma e valor real (pode diferir do previsto
  por juros/desconto) e cria o lançamento na mesma transação. Exemplo:
  conta a pagar de R$ 764,30 baixada por R$ 780,00 com juros gera saída de
  R$ 780,00 no caixa — o saldo reflete o que saiu de verdade.
- **Desfazer baixa** apaga o lançamento gerado e reabre a conta;
  lançamento vindo de baixa não se exclui direto, para os dois lados
  continuarem batendo.
- Painel separa saldo geral, entradas/saídas do mês, aberto a pagar e a
  receber, com alerta de vencidas e vencendo em 7 dias.

## Segurança e erros

- **Login com limite de tentativas:** 10 falhas em 15 minutos para o
  mesmo par conta + IP bloqueiam novas tentativas até a janela passar
  (HTTP 429 com `Retry-After`); acerto limpa o contador e o bloqueio
  não se estende sozinho. O contador fica num arquivo no diretório
  temporário do servidor — em hospedagem com vários servidores, o
  limite vale por servidor.
- **Headers de segurança** em todas as páginas: CSP (`script-src`
  só do próprio site), `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy`, `Permissions-Policy` e HSTS quando a requisição
  já é HTTPS (o cookie de sessão também ganha `Secure` em HTTPS).
- **Credencial de demonstração só em localhost:** a conta de exemplo
  do `database.sql` e a senha de banco padrão (vazia ou `masterkey`)
  são recusadas fora de localhost. Para publicar, troque a senha do
  usuário no banco e a do banco no `config.php`; para uma demonstração
  pública consciente, declare `'permitir_credencial_demo' => true`
  no `config.php`.

- Login com `password_verify` sobre hash bcrypt; a senha de exemplo do
  `database.sql` é pública de propósito (dado fictício de estudo) e
  **precisa ser trocada** antes de qualquer uso real.
- Sessão com cookie `httponly`/`samesite=Lax`, regeneração do ID no login
  e token CSRF nos formulários que gravam dados.
- Consultas com prepared statements do PDO e saída escapada com
  `htmlspecialchars` (sem brecha de XSS pelos campos de texto).
- O `config.php` fica fora do Git pelo `.gitignore`. Para uso real, crie
  um usuário MySQL/MariaDB próprio, só com acesso a este banco, em vez de
  usar o `root` — em instalações Debian/Ubuntu o `root` do MariaDB usa
  autenticação pelo socket do sistema e a conexão do PHP com
  `root`/senha vazia é recusada (`Access denied for user 'root'@'localhost'`).
- Validação é feita no servidor; quando uma regra recusa a operação, a
  tela mostra o motivo e mantém o que foi digitado.

## Backup e atualização de um banco existente

O `database.sql` cria tabelas com `IF NOT EXISTS` e os exemplos só entram
se ainda não existirem, então importar de novo não duplica os dados de
exemplo — mas ele **não é ferramenta de migração**: mudança de estrutura
num banco com dados reais deve ser um script de `ALTER TABLE` separado,
testado antes numa cópia.

Backup e restauração com as ferramentas oficiais:

```bash
# usuário numa variável de ambiente temporária; a senha o próprio
# cliente pede no prompt (-p sem valor), sem eco e sem ir para o histórico
read -r -p 'Usuário do MySQL: ' DB_USER
export DB_USER
mysqldump -u "$DB_USER" -p fluxo_caixa > backup-AAAA-MM-DD.sql
mysql -u "$DB_USER" -p fluxo_caixa < backup-AAAA-MM-DD.sql   # restaura por cima: confira o banco alvo antes
unset DB_USER
```

Antes de qualquer atualização de estrutura: backup, teste do script numa
cópia restaurada, e só então aplicação no banco em uso.

## Testes

Suíte de integração em `tests/integracao.php` (17 casos), rodada no CI
contra um **MariaDB 10.11 real**: o workflow importa o `database.sql`
duas vezes (reimportar não duplica os exemplos), roda os testes
(funcional, permissões/login de exemplo, precisão monetária,
transação/rollback e concorrência com dois processos disputando o
mesmo registro) e faz backup com `mysqldump` restaurando num banco
novo e comparando as contagens. Também confere a sintaxe PHP
(`php -l`) em PHP 8.2 e 8.3.

Para rodar local, com um banco descartável criado pelo `database.sql`:

```bash
TEST_DSN='mysql:host=127.0.0.1;dbname=fluxo_caixa;charset=utf8mb4' \
TEST_USER=root TEST_PASS=... php tests/integracao.php
```

Os testes usam dados fictícios com prefixo `TESTE-` e apagam tudo no
fim. Roteiro manual rápido, com os exemplos recém-importados:

1. Entrar com o usuário de exemplo: saldo, mês e conta vencida em alerta.
2. Baixar uma conta com valor diferente do previsto e conferir o saldo.
3. Desfazer a baixa e confirmar que a conta reabriu.
4. Conferir o resumo do mês por categoria.

Há ainda a suíte de segurança de login em `tests/seguranca.php`
(19 casos, sem banco): limite de tentativas por conta + IP,
credencial de demonstração só em localhost e senha de banco
padrão recusada fora de localhost e página genérica de erro interno sem vazar detalhe. Ela roda no CI em PHP 8.2 e
8.3 (`php tests/seguranca.php` para rodar local). Somando as
suítes, o projeto tem 36 casos de teste.

## Licença e autoria

Feito por Lucas França como projeto de estudo/portfólio. Licença MIT —
veja o arquivo [LICENSE](LICENSE).
