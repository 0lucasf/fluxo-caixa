<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Caixa.php';
iniciarSessao();
exigirLogin();

$caixa = new Caixa(conectar());
$valores = [
    'tipo' => 'saida',
    'categoria_id' => '',
    'descricao' => '',
    'valor' => '',
    'data' => date('Y-m-d'),
    'forma_pagamento' => 'dinheiro',
];
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    if (!consumirTokenFormulario('novo_lancamento')) {
        recado('Esse formulário já foi enviado (clique duplo?). Confira na lista antes de lançar de novo.');
        header('Location: lancamentos.php');
        exit;
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = trim(texto($_POST[$campo] ?? ''));
    }

    if (!in_array($valores['tipo'], ['entrada', 'saida'], true)) {
        $erros[] = 'Tipo de lançamento inválido.';
    }
    if ($valores['descricao'] === '') {
        $erros[] = 'Descreva o lançamento (ex.: vendas do dia, conta de luz).';
    }
    if (mb_strlen($valores['descricao']) > 160) {
        $erros[] = 'Descrição longa demais.';
    }
    $valor = lerValor($valores['valor']);
    if ($valor === null || $valor <= 0) {
        $erros[] = 'Informe um valor válido maior que zero (ex.: 286,40).';
    }
    if (!dataValida($valores['data'])) {
        $erros[] = 'Data inválida.';
    }
    if (!isset(Caixa::FORMAS[$valores['forma_pagamento']])) {
        $erros[] = 'Forma de pagamento inválida.';
    }

    $categoriaId = null;
    if ($valores['categoria_id'] !== '') {
        $categoriaId = filter_var($valores['categoria_id'], FILTER_VALIDATE_INT) ?: null;
        $validas = array_map('intval', array_column($caixa->categorias($valores['tipo']), 'id'));
        if ($categoriaId === null || !in_array($categoriaId, $validas, true)) {
            $erros[] = 'Categoria inválida para esse tipo de lançamento.';
        }
    }

    if (!$erros) {
        $caixa->lancar([
            'tipo' => $valores['tipo'],
            'categoria_id' => $categoriaId,
            'descricao' => $valores['descricao'],
            'valor' => $valor,
            'data' => $valores['data'],
            'forma_pagamento' => $valores['forma_pagamento'],
        ]);
        recado('Lançamento registrado: ' . $valores['descricao'] . ' — ' . reais($valor) . '.');
        header('Location: lancamentos.php');
        exit;
    }
}

$titulo = 'Novo lançamento';
require __DIR__ . '/_cabecalho.php';
?>
<h1>Novo lançamento</h1>
<p class="sub">Para dinheiro que já entrou ou saiu. Se ainda vai vencer, cadastre como conta.</p>

<?php if ($erros): ?>
<ul class="problemas">
    <?php foreach ($erros as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<form class="caixa-form" method="post">
    <?= campoCsrf() ?>
    <?= campoTokenFormulario('novo_lancamento') ?>
    <div class="grade">
        <div class="campo">
            <label for="tipo">Tipo</label>
            <select id="tipo" name="tipo" onchange="trocarCategorias()">
                <option value="entrada" <?= $valores['tipo'] === 'entrada' ? 'selected' : '' ?>>Entrada (recebi)</option>
                <option value="saida" <?= $valores['tipo'] === 'saida' ? 'selected' : '' ?>>Saída (paguei)</option>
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
                   placeholder="Ex.: vendas do balcão de hoje" value="<?= e($valores['descricao']) ?>">
        </div>
        <div class="campo">
            <label for="valor">Valor (R$) *</label>
            <input id="valor" name="valor" inputmode="decimal" required
                   placeholder="286,40" value="<?= e($valores['valor']) ?>">
        </div>
        <div class="campo">
            <label for="data">Data</label>
            <input id="data" name="data" type="date" required value="<?= e($valores['data']) ?>">
        </div>
        <div class="campo">
            <label for="forma_pagamento">Forma de pagamento</label>
            <select id="forma_pagamento" name="forma_pagamento">
                <?php foreach (Caixa::FORMAS as $valorForma => $rotulo): ?>
                <option value="<?= e($valorForma) ?>" <?= $valores['forma_pagamento'] === $valorForma ? 'selected' : '' ?>>
                    <?= e($rotulo) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="acoes">
        <button class="botao" type="submit">Registrar</button>
        <a class="botao claro" href="lancamentos.php">Voltar</a>
    </div>
</form>

<script>
// Esconde categoria que não combina com o tipo escolhido.
// É só conforto: o servidor confere de novo.
function trocarCategorias() {
    var tipo = document.getElementById('tipo').value;
    var opcoes = document.querySelectorAll('#categoria_id option[data-tipo]');
    opcoes.forEach(function (op) {
        op.hidden = op.dataset.tipo !== tipo;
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
