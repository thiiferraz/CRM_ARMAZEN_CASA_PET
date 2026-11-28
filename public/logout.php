<?php
declare(strict_types=1);

session_start();

// Limpa todas as variáveis da sessão
$_SESSION = [];

// Remove o cookie de sessão do navegador, se existir
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

// Encerra a sessão no servidor e redireciona para o login
session_destroy();
header('Location: login.php');
exit;