<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Caixa.php';
iniciarSessao();
exigirLogin();

$caixa = new Caixa(conectar());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    if (texto($_POST['acao'] ?? '') === 'excluir') {
        $id = filter_var(texto($_POST['id'] ?? ''), FILTER_VALIDATE_INT);
        $erro = $id ? $caixa->excluirLancamento($id) : 'Lançamento inválido.';
        recado($erro ?? 'Lançamento excluído.');
    }
    header('Location: lancamentos.php');
    exit;
}

$mes = texto($_GET['mes'] ?? '');
if ($mes !== '' && !mesValido($mes)) {
    $mes = '';
}
$tipo = texto($_GET['tipo'] ?? '');
if (!in_array($tipo, ['entrada', 'saida'], true)) {
    $tipo = '';
}
$busca = trim(texto($_GET['busca'] ?? ''));

$lancamentos = $caixa->lancamentos($mes ?: null, $tipo ?: null, $busca);
$totalEntradas = 0.0;
$totalSaidas = 0.0;
foreach ($lancamentos as $l) {
    if ($l['tipo'] === 'entrada') {
        $totalEntradas += (float) $l['valor'];
    } else {
        $totalSaidas += (float) $l['valor'];
    }
}

$titulo = 'Lançamentos';
require __DIR__ . '/_cabecalho.php';
?>
<h1>Lançamentos do caixa</h1>
<p class="sub">Dinheiro que já entrou ou saiu. Conta com vencimento fica na tela de contas.</p>

<form class="filtros" method="get">
    <div class="campo">
        <label for="mes">Mês</label>
        <input id="mes" name="mes" type="month" value="<?= e($mes) ?>">
    </div>
    <div class="campo">
        <label for="tipo">Tipo</label>
        <select id="tipo" name="tipo">
            <option value="">Entradas e saídas</option>
            <option value="entrada" <?= $tipo === 'entrada' ? 'selected' : '' ?>>Só entradas</option>
            <option value="saida" <?= $tipo === 'saida' ? 'selected' : '' ?>>Só saídas</option>
        </select>
    </div>
    <div class="campo">
        <label for="busca">Buscar na descrição</label>
        <input id="busca" name="busca" type="search" value="<?= e($busca) ?>">
    </div>
    <button class="botao claro" type="submit">Filtrar</button>
    <a class="botao" href="lancamento_form.php">+ Novo lançamento</a>
</form>

<?php if (!$lancamentos): ?>
    <div class="vazio">Nenhum lançamento encontrado.</div>
<?php else: ?>
<table>
    <tr><th>Data</th><th>Descrição</th><th>Categoria</th><th>Forma</th><th class="direita">Valor</th><th></th></tr>
    <?php foreach ($lancamentos as $l): ?>
    <tr>
        <td><?= e(dataBR($l['data'])) ?></td>
        <td><strong><?= e($l['descricao']) ?></strong>
            <?php if ($l['conta_id']): ?><br><small>baixa da conta #<?= (int) $l['conta_id'] ?></small><?php endif; ?>
        </td>
        <td><?= e($l['categoria_nome'] ?? 'Sem categoria') ?></td>
        <td><?= e(Caixa::FORMAS[$l['forma_pagamento']] ?? '-') ?></td>
        <td class="direita <?= $l['tipo'] === 'entrada' ? 'positivo' : 'negativo' ?>">
            <?= $l['tipo'] === 'entrada' ? '+' : '−' ?> <?= e(reais((float) $l['valor'])) ?>
        </td>
        <td>
            <?php if (!$l['conta_id']): ?>
            <form class="inline" method="post" data-confirm="Excluir este lançamento?">
                <?= campoCsrf() ?>
                <input type="hidden" name="acao" value="excluir">
                <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                <button class="botao mini perigo" type="submit">Excluir</button>
            </form>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    <tr>
        <td colspan="4"><strong>Total do filtro</strong></td>
        <td class="direita"><strong>
            <span class="positivo">+ <?= e(reais($totalEntradas)) ?></span> /
            <span class="negativo">− <?= e(reais($totalSaidas)) ?></span>
        </strong></td>
        <td></td>
    </tr>
</table>
<?php endif; ?>
</main>
<script src="assets/confirmar.js"></script>
</body>
</html>
