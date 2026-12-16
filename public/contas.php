<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Caixa.php';
iniciarSessao();
exigirLogin();

$caixa = new Caixa(conectar());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $acao = texto($_POST['acao'] ?? '');
    $id = filter_var(texto($_POST['id'] ?? ''), FILTER_VALIDATE_INT) ?: 0;
    $erro = null;

    if ($acao === 'baixar') {
        $data = texto($_POST['data'] ?? '');
        $forma = texto($_POST['forma_pagamento'] ?? '');
        $valor = lerValor(texto($_POST['valor_baixa'] ?? ''));
        $dataOk = DateTime::createFromFormat('Y-m-d', $data);
        if (!$dataOk || $dataOk->format('Y-m-d') !== $data) {
            $erro = 'Data da baixa inválida.';
        } elseif (!isset(Caixa::FORMAS[$forma])) {
            $erro = 'Forma de pagamento inválida.';
        } elseif ($valor === null || $valor <= 0) {
            $erro = 'Informe o valor pago/recebido, maior que zero.';
        } else {
            $erro = $caixa->baixarConta($id, $data, $forma, $valor);
        }
        recado($erro ?? 'Conta baixada e lançamento criado no caixa.');
    } elseif ($acao === 'desfazer') {
        $erro = $caixa->desfazerBaixa($id);
        recado($erro ?? 'Baixa desfeita: conta reaberta e lançamento removido.');
    } elseif ($acao === 'cancelar') {
        $erro = $caixa->cancelarConta($id);
        recado($erro ?? 'Conta cancelada.');
    }

    header('Location: contas.php');
    exit;
}

$tipo = texto($_GET['tipo'] ?? '');
if (!in_array($tipo, ['pagar', 'receber'], true)) {
    $tipo = '';
}
$status = texto($_GET['status'] ?? 'aberta');
if (!in_array($status, ['aberta', 'baixada', 'cancelada', ''], true)) {
    $status = 'aberta';
}

$contas = $caixa->contas($tipo ?: null, $status ?: null);
$aberto = $caixa->totaisEmAberto();

$titulo = 'Contas a pagar e receber';
require __DIR__ . '/_cabecalho.php';
?>
<h1>Contas a pagar e a receber</h1>
<p class="sub">
    Em aberto: <strong class="negativo"><?= e(reais($aberto['pagar']['total'])) ?> a pagar</strong> ·
    <strong class="positivo"><?= e(reais($aberto['receber']['total'])) ?> a receber</strong>.
    Baixar uma conta cria o lançamento no caixa.
</p>

<form class="filtros" method="get">
    <div class="campo">
        <label for="tipo">Tipo</label>
        <select id="tipo" name="tipo">
            <option value="">Pagar e receber</option>
            <option value="pagar" <?= $tipo === 'pagar' ? 'selected' : '' ?>>Só a pagar</option>
            <option value="receber" <?= $tipo === 'receber' ? 'selected' : '' ?>>Só a receber</option>
        </select>
    </div>
    <div class="campo">
        <label for="status">Situação</label>
        <select id="status" name="status">
            <option value="aberta" <?= $status === 'aberta' ? 'selected' : '' ?>>Abertas</option>
            <option value="baixada" <?= $status === 'baixada' ? 'selected' : '' ?>>Baixadas</option>
            <option value="cancelada" <?= $status === 'cancelada' ? 'selected' : '' ?>>Canceladas</option>
            <option value="" <?= $status === '' ? 'selected' : '' ?>>Todas</option>
        </select>
    </div>
    <button class="botao claro" type="submit">Filtrar</button>
    <a class="botao" href="conta_form.php">+ Nova conta</a>
</form>

<?php if (!$contas): ?>
    <div class="vazio">Nenhuma conta aqui.</div>
<?php else: ?>
<table>
    <tr><th>Conta</th><th>Tipo</th><th>Vencimento</th><th class="direita">Valor</th><th>Baixa</th></tr>
    <?php foreach ($contas as $conta): ?>
    <tr class="<?= $conta['vencida'] ? 'vencida' : '' ?>">
        <td>
            <strong><?= e($conta['descricao']) ?></strong><br>
            <small><?= e($conta['categoria_nome'] ?? 'Sem categoria') ?></small>
            <?php if ($conta['status'] === 'baixada'): ?>
                <span class="marca baixada">baixada em <?= e(dataBR($conta['baixada_em'])) ?></span>
            <?php elseif ($conta['status'] === 'cancelada'): ?>
                <span class="marca cancelada">cancelada</span>
            <?php elseif ($conta['vencida']): ?>
                <span class="marca vencida">vencida há <?= abs((int) $conta['dias']) ?> dia(s)</span>
            <?php elseif ((int) $conta['dias'] === 0): ?>
                <span class="marca vencida">vence hoje</span>
            <?php endif; ?>
        </td>
        <td><span class="marca <?= e($conta['tipo']) ?>"><?= $conta['tipo'] === 'pagar' ? 'A pagar' : 'A receber' ?></span></td>
        <td><?= e(dataBR($conta['vencimento'])) ?></td>
        <td class="direita">
            <?= e(reais((float) $conta['valor'])) ?>
            <?php if ($conta['status'] === 'baixada' && (float) $conta['valor_baixa'] !== (float) $conta['valor']): ?>
                <br><small>baixada por <?= e(reais((float) $conta['valor_baixa'])) ?></small>
            <?php endif; ?>
        </td>
        <td>
            <?php if ($conta['status'] === 'aberta'): ?>
            <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;align-items:end">
                <?= campoCsrf() ?>
                <input type="hidden" name="acao" value="baixar">
                <input type="hidden" name="id" value="<?= (int) $conta['id'] ?>">
                <span class="campo">
                    <label>Data</label>
                    <input type="date" name="data" value="<?= date('Y-m-d') ?>" required>
                </span>
                <span class="campo">
                    <label>Forma</label>
                    <select name="forma_pagamento">
                        <?php foreach (Caixa::FORMAS as $valorForma => $rotulo): ?>
                        <option value="<?= e($valorForma) ?>"><?= e($rotulo) ?></option>
                        <?php endforeach; ?>
                    </select>
                </span>
                <span class="campo">
                    <label>Valor</label>
                    <input name="valor_baixa" inputmode="decimal" size="9"
                           value="<?= e(valorCampo((float) $conta['valor'])) ?>" required>
                </span>
                <button class="botao mini" type="submit"><?= $conta['tipo'] === 'pagar' ? 'Paguei' : 'Recebi' ?></button>
            </form>
            <form class="inline" method="post" onsubmit="return confirm('Cancelar esta conta?')">
                <?= campoCsrf() ?>
                <input type="hidden" name="acao" value="cancelar">
                <input type="hidden" name="id" value="<?= (int) $conta['id'] ?>">
                <button class="botao mini perigo" type="submit">Cancelar conta</button>
            </form>
            <?php elseif ($conta['status'] === 'baixada'): ?>
            <form class="inline" method="post" onsubmit="return confirm('Desfazer a baixa? O lançamento sai do caixa e a conta reabre.')">
                <?= campoCsrf() ?>
                <input type="hidden" name="acao" value="desfazer">
                <input type="hidden" name="id" value="<?= (int) $conta['id'] ?>">
                <button class="botao mini claro" type="submit">Desfazer baixa</button>
            </form>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</main>
</body>
</html>
