<?php
/**
 * Testes funcionais, de concorrência e de precisão contra um
 * MariaDB/MySQL real e descartável, com database.sql importado.
 *
 * Uso:
 *   TEST_DSN='mysql:host=127.0.0.1;dbname=fluxo_caixa;charset=utf8mb4' \
 *   TEST_USER=root TEST_PASS=root php tests/integracao.php
 *
 * Dados fictícios com prefixo TESTE-; apaga tudo no fim.
 */
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Caixa.php';

function conectarTeste(): PDO
{
    $dsn = getenv('TEST_DSN') ?: '';
    if ($dsn === '') {
        fwrite(STDERR, "Defina TEST_DSN (banco descartável com database.sql importado).\n");
        exit(2);
    }
    return new PDO($dsn, getenv('TEST_USER') ?: 'root', getenv('TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

// Trabalhador: baixa disputada entre dois processos.
// worker <conta_id> <valor>
if (($argv[1] ?? '') === 'worker') {
    $erro = (new Caixa(conectarTeste()))->baixarConta(
        (int) $argv[2], date('Y-m-d'), 'pix', (float) $argv[3]
    );
    echo $erro === null ? "OK\n" : "ERRO: $erro\n";
    exit(0);
}

$falhas = 0;
$total = 0;
function caso(string $nome, bool $ok): void
{
    global $falhas, $total;
    $total++;
    if (!$ok) {
        $falhas++;
    }
    echo ($ok ? 'ok   ' : 'FALHA') . " - $nome\n";
}

// --- Precisão monetária na leitura do formulário ----------------------
caso('valor "1.234,56" lê 1234.56', lerValor('1.234,56') === 1234.56);
caso('valor malformado "1.2.3,45" é recusado (antes virava 123.45)',
    lerValor('1.2.3,45') === null);
caso('valor malformado "12.34,56" é recusado', lerValor('12.34,56') === null);
caso('acima do DECIMAL(10,2) é recusado', lerValor('100.000.000,00') === null);

$db = conectarTeste();
$caixa = new Caixa($db);
$hoje = date('Y-m-d');

try {
    caso('usuário de exemplo entra com a senha documentada', (function () use ($db) {
        $hash = $db->query("SELECT senha FROM usuarios WHERE email = 'dono@exemplo.com'")->fetchColumn();
        return $hash && password_verify('caixa123', $hash)
            && !password_verify('errada', $hash);
    })());

    $db->exec("DELETE FROM lancamentos WHERE descricao LIKE 'TESTE-%'");
    $db->exec("DELETE FROM contas WHERE descricao LIKE 'TESTE-%'");
    $saldoAntes = $caixa->saldoGeral();

    $lancId = $caixa->lancar([
        'tipo' => 'entrada', 'categoria_id' => null,
        'descricao' => 'TESTE-entrada', 'valor' => 0.10,
        'data' => $hoje, 'forma_pagamento' => 'pix',
    ]);
    $caixa->lancar([
        'tipo' => 'entrada', 'categoria_id' => null,
        'descricao' => 'TESTE-entrada 2', 'valor' => 0.20,
        'data' => $hoje, 'forma_pagamento' => 'pix',
    ]);
    caso('centavos somam exatos no saldo (0.10 + 0.20 = 0.30)',
        number_format($caixa->saldoGeral() - $saldoAntes, 2, '.', '') === '0.30');

    caso('categoria repetida é recusada',
        $caixa->adicionarCategoria('TESTE-Categoria', 'entrada') === null
        && $caixa->adicionarCategoria('TESTE-Categoria', 'entrada') !== null);

    // Conta a pagar baixada por valor diferente do previsto (juros).
    $contaId = $caixa->criarConta([
        'tipo' => 'pagar', 'descricao' => 'TESTE-boleto',
        'categoria_id' => null, 'valor' => 100.00, 'vencimento' => $hoje,
    ]);
    caso('conta aberta não mexe no saldo (é promessa, não dinheiro)',
        number_format($caixa->saldoGeral() - $saldoAntes, 2, '.', '') === '0.30');

    caso('baixa cria lançamento de saída pelo valor real e baixa o saldo',
        $caixa->baixarConta($contaId, $hoje, 'boleto', 102.50) === null
        && number_format($caixa->saldoGeral() - $saldoAntes, 2, '.', '') === '-102.20');
    caso('segunda baixa da mesma conta é recusada sem duplicar lançamento',
        $caixa->baixarConta($contaId, $hoje, 'boleto', 102.50) !== null
        && (int) $db->query("SELECT COUNT(*) FROM lancamentos WHERE conta_id = $contaId")->fetchColumn() === 1);

    $lancBaixaId = (int) $db->query(
        "SELECT id FROM lancamentos WHERE conta_id = $contaId"
    )->fetchColumn();
    caso('lançamento que veio de baixa não se exclui direto',
        $caixa->excluirLancamento($lancBaixaId) !== null);
    caso('desfazer a baixa reabre a conta, apaga o lançamento e volta o saldo',
        $caixa->desfazerBaixa($contaId) === null
        && (int) $db->query("SELECT COUNT(*) FROM lancamentos WHERE conta_id = $contaId")->fetchColumn() === 0
        && number_format($caixa->saldoGeral() - $saldoAntes, 2, '.', '') === '0.30');
    caso('desfazer baixa de conta aberta é recusado',
        $caixa->desfazerBaixa($contaId) !== null);

    caso('cancelar conta aberta funciona; cancelada não baixa nem recancela',
        $caixa->cancelarConta($contaId) === null
        && $caixa->cancelarConta($contaId) !== null
        && $caixa->baixarConta($contaId, $hoje, 'pix', 100.00) !== null);

    caso('excluir lançamento avulso funciona',
        $caixa->excluirLancamento($lancId) === null
        && $caixa->excluirLancamento($lancId) !== null);

    caso('CHECK do banco recusa valor zero direto nas tabelas', (function () use ($db, $hoje) {
        foreach ([
            "INSERT INTO lancamentos (tipo, descricao, valor, data)
             VALUES ('entrada', 'TESTE-direto', 0, '$hoje')",
            "INSERT INTO contas (tipo, descricao, valor, vencimento)
             VALUES ('pagar', 'TESTE-direto', -1, '$hoje')",
        ] as $sql) {
            try {
                $db->exec($sql);
                return false;
            } catch (PDOException) {
            }
        }
        return true;
    })());

    // --- Concorrência: duas baixas da mesma conta ao mesmo tempo ------
    $contaDisputa = $caixa->criarConta([
        'tipo' => 'receber', 'descricao' => 'TESTE-disputa',
        'categoria_id' => null, 'valor' => 50.00, 'vencimento' => $hoje,
    ]);
    $processos = [];
    for ($i = 0; $i < 2; $i++) {
        $proc = proc_open(
            [PHP_BINARY, __FILE__, 'worker', (string) $contaDisputa, '50'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $processos[] = [$proc, $pipes];
    }
    $saidas = [];
    foreach ($processos as [$proc, $pipes]) {
        $saidas[] = trim(stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
    }
    caso('duas baixas simultâneas da mesma conta: só uma cria lançamento',
        count(array_filter($saidas, fn ($s) => $s === 'OK')) === 1
        && (int) $db->query("SELECT COUNT(*) FROM lancamentos WHERE conta_id = $contaDisputa")->fetchColumn() === 1);
} finally {
    $db->exec("DELETE FROM lancamentos WHERE descricao LIKE 'TESTE-%'");
    $db->exec("DELETE FROM contas WHERE descricao LIKE 'TESTE-%'");
    $db->exec("DELETE FROM categorias WHERE nome LIKE 'TESTE-%'");
}

echo "\n$total casos, $falhas falha(s)\n";
exit($falhas === 0 ? 0 : 1);
