<?php

function conectar(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $arquivo = __DIR__ . '/../config.php';
    if (!is_file($arquivo)) {
        throw new RuntimeException(
            'config.php não encontrado. Copie config.example.php para config.php.'
        );
    }
    $cfg = require $arquivo;

    $pdo = new PDO(
        "mysql:host={$cfg['host']};dbname={$cfg['banco']};charset=utf8mb4",
        $cfg['usuario'],
        $cfg['senha'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    return $pdo;
}

function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

function reais(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

// Valor para preencher campo de formulário: 115.00 vira "115,00".
function valorCampo(?float $valor): string
{
    return $valor === null ? '' : number_format($valor, 2, ',', '.');
}

function dataBR(?string $data): string
{
    if (!$data) {
        return '-';
    }
    $d = DateTime::createFromFormat('Y-m-d', substr($data, 0, 10));
    return $d ? $d->format('d/m/Y') : $data;
}

function horaBR(?string $data): string
{
    if (!$data) {
        return '-';
    }
    $d = DateTime::createFromFormat('Y-m-d H:i:s', $data);
    return $d ? $d->format('d/m H:i') : $data;
}

function exigirLogin(): void
{
    if (empty($_SESSION['usuario'])) {
        header('Location: login.php');
        exit;
    }
}

function tokenCsrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function campoCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(tokenCsrf()) . '">';
}

function conferirCsrf(): void
{
    if (!hash_equals(tokenCsrf(), texto($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Sessão expirada. Volte e tente de novo.');
    }
}

function recado(string $mensagem): void
{
    $_SESSION['recado'] = $mensagem;
}

function pegarRecado(): ?string
{
    $mensagem = $_SESSION['recado'] ?? null;
    unset($_SESSION['recado']);
    return $mensagem;
}

function iniciarSessao(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
        ]);
    }
}

// Campo de formulário como texto; array ou outro tipo vira ''.
function texto(mixed $valor): string
{
    return is_string($valor) ? $valor : '';
}

/**
 * Lê valor em dinheiro digitado ("115,00", "115.00" ou "1.234,56").
 * Devolve null se não for válido ou tiver mais de duas casas.
 */
function lerValor(string $valor): ?float
{
    $valor = trim(str_replace(['R$', ' '], '', $valor));
    if (str_contains($valor, ',')) {
        $valor = str_replace(['.', ','], ['', '.'], $valor);
    }
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $valor)) {
        return null;
    }
    return round((float) $valor, 2);
}

// Escapa % e _ para a busca tratar os curingas como texto comum.
function escaparLike(string $termo): string
{
    return addcslashes($termo, '%_\\');
}
