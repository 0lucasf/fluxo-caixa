<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Caixa.php';
iniciarSessao();
exigirLogin();

$caixa = new Caixa(conectar());
$mes = texto($_GET['mes'] ?? '') ?: date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $mes)) {
    $mes = date('Y-m');
}
$nomeMes = DateTime::createFromFormat('Y-m-d', $mes . '-01')->format('m/Y');

$resumo = $caixa->resumoDoMes($mes);
$saldoGeral = $caixa->saldoGeral();
$aberto = $caixa->totaisEmAberto();
$urgentes = $caixa->contasUrgentes();
$porCategoria = $caixa->resumoPorCategoria($mes);

$titulo = 'Painel';
require __DIR__ . '/_cabecalho.php';
?>
<h1>Painel do caixa</h1>
<p class="sub">Saldo de tudo que já passou pelo caixa:
    <strong class="<?= $saldoGeral >= 0 ? 'positivo' : 'negativo' ?>"><?= e(reais($saldoGeral)) ?></strong>
</p>

<form class="filtros" method="get">
    <div class="campo">
        <label for="mes">Mês</label>
        <input id="mes" name="mes" type="month" value="<?= e($mes) ?>">
    </div>
    <button class="botao claro" type="submit">Ver mês</button>
    <a class="botao" href="lancamento_form.php">+ Novo lançamento</a>
    <a class="botao claro" href="conta_form.php">+ Nova conta</a>
</form>

<div class="resumo">
    <div class="bloco">
        <div class="rotulo">Entradas em <?= e($nomeMes) ?></div>
        <div class="valor positivo"><?= e(reais($resumo['entrada'])) ?></div>
    </div>
    <div class="bloco">
        <div class="rotulo">Saídas em <?= e($nomeMes) ?></div>
        <div class="valor negativo"><?= e(reais($resumo['saida'])) ?></div>
    </div>
    <div class="bloco">
        <div class="rotulo">Saldo do mês</div>
        <div class="valor <?= $resumo['saldo'] >= 0 ? 'positivo' : 'negativo' ?>"><?= e(reais($resumo['saldo'])) ?></div>
    </div>
    <div class="bloco">
        <div class="rotulo">A pagar (aberto)</div>
        <div class="valor negativo"><?= e(reais($aberto['pagar']['total'])) ?></div>
        <div class="extra"><?= $aberto['pagar']['qtd'] ?> conta(s)</div>
    </div>
    <div class="bloco">
        <div class="rotulo">A receber (aberto)</div>
        <div class="valor positivo"><?= e(reais($aberto['receber']['total'])) ?></div>
        <div class="extra"><?= $aberto['receber']['qtd'] ?> conta(s)</div>
    </div>
</div>

<h2>Vencidas e vencendo na semana</h2>
<?php if (!$urgentes): ?>
    <div class="vazio">Nada vencido nem vencendo nos próximos 7 dias. 👍</div>
<?php else: ?>
<table>
    <tr><th>Conta</th><th>Tipo</th><th>Vencimento</th><th class="direita">Valor</th><th></th></tr>
    <?php foreach ($urgentes as $conta): ?>
    <tr class="<?= $conta['vencida'] ? 'vencida' : '' ?>">
        <td><strong><?= e($conta['descricao']) ?></strong>
            <?php if ($conta['vencida']): ?><span class="marca vencida">vencida há <?= abs((int) $conta['dias']) ?> dia(s)</span>
            <?php elseif ((int) $conta['dias'] === 0): ?><span class="marca vencida">vence hoje</span>
            <?php else: ?><small>vence em <?= (int) $conta['dias'] ?> dia(s)</small><?php endif; ?>
        </td>
        <td><span class="marca <?= e($conta['tipo']) ?>"><?= $conta['tipo'] === 'pagar' ? 'A pagar' : 'A receber' ?></span></td>
        <td><?= e(dataBR($conta['vencimento'])) ?></td>
        <td class="direita"><?= e(reais((float) $conta['valor'])) ?></td>
        <td><a class="botao mini" href="contas.php">Baixar</a></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

<h2>Resumo por categoria em <?= e($nomeMes) ?></h2>
<?php if (!$porCategoria): ?>
    <div class="vazio">Nenhum lançamento nesse mês.</div>
<?php else: ?>
<table>
    <tr><th>Tipo</th><th>Categoria</th><th>Lançamentos</th><th class="direita">Total</th></tr>
    <?php foreach ($porCategoria as $linha): ?>
    <tr>
        <td><span class="marca <?= e($linha['tipo']) ?>"><?= $linha['tipo'] === 'entrada' ? 'Entrada' : 'Saída' ?></span></td>
        <td><?= e($linha['categoria']) ?></td>
        <td><?= (int) $linha['qtd'] ?></td>
        <td class="direita"><?= e(reais((float) $linha['total'])) ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</main>
</body>
</html>
