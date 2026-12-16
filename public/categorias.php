<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Caixa.php';
iniciarSessao();
exigirLogin();

$caixa = new Caixa(conectar());
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    if (!consumirTokenFormulario('nova_categoria')) {
        recado('Esse cadastro já foi enviado (clique duplo?).');
        header('Location: categorias.php');
        exit;
    }
    $nome = trim(texto($_POST['nome'] ?? ''));
    $tipo = texto($_POST['tipo'] ?? '');
    if ($nome === '') {
        $erros[] = 'Informe o nome da categoria.';
    }
    if (mb_strlen($nome) > 60) {
        $erros[] = 'Nome longo demais.';
    }
    if (!in_array($tipo, ['entrada', 'saida'], true)) {
        $erros[] = 'Tipo inválido.';
    }
    if (!$erros) {
        $erro = $caixa->adicionarCategoria($nome, $tipo);
        if ($erro) {
            $erros[] = $erro;
        } else {
            recado('Categoria "' . $nome . '" criada.');
            header('Location: categorias.php');
            exit;
        }
    }
}

$titulo = 'Categorias';
require __DIR__ . '/_cabecalho.php';
?>
<h1>Categorias</h1>
<p class="sub">Servem para o resumo do mês mostrar para onde o dinheiro foi.</p>

<?php if ($erros): ?>
<ul class="problemas">
    <?php foreach ($erros as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<div class="grade">
    <div>
        <h2>Entradas</h2>
        <table>
            <?php foreach ($caixa->categorias('entrada') as $cat): ?>
            <tr><td><?= e($cat['nome']) ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
    <div>
        <h2>Saídas</h2>
        <table>
            <?php foreach ($caixa->categorias('saida') as $cat): ?>
            <tr><td><?= e($cat['nome']) ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<h2>Nova categoria</h2>
<form class="caixa-form" method="post">
    <?= campoCsrf() ?>
    <?= campoTokenFormulario('nova_categoria') ?>
    <div class="grade">
        <div class="campo">
            <label for="nome">Nome *</label>
            <input id="nome" name="nome" maxlength="60" required placeholder="Ex.: Combustível">
        </div>
        <div class="campo">
            <label for="tipo">Tipo</label>
            <select id="tipo" name="tipo">
                <option value="saida">Saída</option>
                <option value="entrada">Entrada</option>
            </select>
        </div>
    </div>
    <div class="acoes">
        <button class="botao" type="submit">Criar categoria</button>
    </div>
</form>
</main>
</body>
</html>
