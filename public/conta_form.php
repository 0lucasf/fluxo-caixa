<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Caixa.php';
iniciarSessao();
exigirLogin();

$caixa = new Caixa(conectar());
$valores = [
    'tipo' => 'pagar',
    'categoria_id' => '',
    'descricao' => '',
    'valor' => '',
    'vencimento' => date('Y-m-d', strtotime('+7 days')),
];
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    if (!consumirTokenFormulario('nova_conta')) {
        recado('Esse formulário já foi enviado (clique duplo?). Confira na lista antes de lançar de novo.');
        header('Location: contas.php');
        exit;
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = trim(texto($_POST[$campo] ?? ''));
    }

    if (!in_array($valores['tipo'], ['pagar', 'receber'], true)) {
        $erros[] = 'Tipo de conta inválido.';
    }
    if ($valores['descricao'] === '') {
        $erros[] = 'Descreva a conta (ex.: aluguel do ponto, boleto do fornecedor).';
    }
    if (mb_strlen($valores['descricao']) > 160) {
        $erros[] = 'Descrição longa demais.';
    }
    $valor = lerValor($valores['valor']);
    if ($valor === null || $valor <= 0) {
        $erros[] = 'Informe um valor válido maior que zero (ex.: 1.200,00).';
    }
    if (!dataValida($valores['vencimento'])) {
        $erros[] = 'Data de vencimento inválida.';
    }

    // Categoria de conta a pagar é categoria de saída, e vice-versa.
    $categoriaId = null;
    if ($valores['categoria_id'] !== '') {
        $categoriaId = filter_var($valores['categoria_id'], FILTER_VALIDATE_INT) ?: null;
        $tipoCategoria = $valores['tipo'] === 'pagar' ? 'saida' : 'entrada';
        $validas = array_map('intval', array_column($caixa->categorias($tipoCategoria), 'id'));
        if ($categoriaId === null || !in_array($categoriaId, $validas, true)) {
            $erros[] = 'Categoria inválida para esse tipo de conta.';
        }
    }

    if (!$erros) {
        $caixa->criarConta([
            'tipo' => $valores['tipo'],
            'categoria_id' => $categoriaId,
            'descricao' => $valores['descricao'],
            'valor' => $valor,
            'vencimento' => $valores['vencimento'],
        ]);
        recado('Conta cadastrada: ' . $valores['descricao'] . ' — ' . reais($valor)
             . ', vence em ' . dataBR($valores['vencimento']) . '.');
        header('Location: contas.php');
        exit;
    }
}

$titulo = 'Nova conta';
require __DIR__ . '/_cabecalho.php';
?>
<h1>Nova conta a pagar ou receber</h1>
<p class="sub">Conta é promessa: só entra no saldo quando você der baixa nela.</p>

<?php if ($erros): ?>
<ul class="problemas">
    <?php foreach ($erros as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<form class="caixa-form" method="post">
    <?= campoCsrf() ?>
    <?= campoTokenFormulario('nova_conta') ?>
    <div class="grade">
        <div class="campo">
            <label for="tipo">Tipo</label>
            <select id="tipo" name="tipo" onchange="trocarCategorias()">
                <option value="pagar" <?= $valores['tipo'] === 'pagar' ? 'selected' : '' ?>>A pagar (eu devo)</option>
                <option value="receber" <?= $valores['tipo'] === 'receber' ? 'selected' : '' ?>>A receber (me devem)</option>
            </select>
        </div>
        <div class="campo">
            <label for="categoria_id">Categoria</label>
            <select id="categoria_id" name="categoria_id">
                <option value="">Sem categoria</option>
                <?php foreach ($caixa->categorias() as $cat): ?>
                <option value="<?= (int) $cat['id'] ?>" data-tipo="<?= e($cat['tipo']) ?>"
                    <?= (string) $valores['categoria_id'] === (string) $cat['id'] ? 'selected' : '' ?>>
                    <?= e($cat['nome']) ?> (<?= $cat['tipo'] === 'entrada' ? 'entrada' : 'saída' ?>)
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo inteiro">
            <label for="descricao">Descrição *</label>
            <input id="descricao" name="descricao" maxlength="160" required
                   placeholder="Ex.: aluguel do ponto" value="<?= e($valores['descricao']) ?>">
        </div>
        <div class="campo">
            <label for="valor">Valor (R$) *</label>
            <input id="valor" name="valor" inputmode="decimal" required
                   placeholder="1.200,00" value="<?= e($valores['valor']) ?>">
        </div>
        <div class="campo">
            <label for="vencimento">Vencimento</label>
            <input id="vencimento" name="vencimento" type="date" required value="<?= e($valores['vencimento']) ?>">
        </div>
    </div>
    <div class="acoes">
        <button class="botao" type="submit">Cadastrar conta</button>
        <a class="botao claro" href="contas.php">Voltar</a>
    </div>
</form>

<script>
function trocarCategorias() {
    var tipoConta = document.getElementById('tipo').value;
    var tipoCategoria = tipoConta === 'pagar' ? 'saida' : 'entrada';
    document.querySelectorAll('#categoria_id option[data-tipo]').forEach(function (op) {
        op.hidden = op.dataset.tipo !== tipoCategoria;
        if (op.hidden && op.selected) {
            document.getElementById('categoria_id').value = '';
        }
    });
}
trocarCategorias();
</script>
</main>
</body>
</html>
