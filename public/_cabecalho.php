<?php
// Cabeçalho comum das páginas internas. Espera $titulo definido.
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> — Fluxo de caixa</title>
<link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="barra">
    <div class="nome">Fluxo de caixa</div>
    <nav>
        <a href="index.php">Painel</a>
        <a href="lancamentos.php">Lançamentos</a>
        <a href="lancamento_form.php">Novo lançamento</a>
        <a href="contas.php">Contas a pagar/receber</a>
        <a href="categorias.php">Categorias</a>
        <form method="post" action="sair.php">
            <?= campoCsrf() ?>
            <button type="submit">Sair</button>
        </form>
    </nav>
</header>
<main class="pagina">
<?php if ($recado = pegarRecado()): ?>
    <div class="aviso"><?= e($recado) ?></div>
<?php endif; ?>
