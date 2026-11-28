<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/Conexao.php';

// Se já estiver logado, vai direto para o Dashboard
if (isset($_SESSION['usuario_id'])) {
    header('Location: index.php');
    exit;
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $senha = (string) ($_POST['senha'] ?? '');

    if ($email === '' || $senha === '') {
        $erro = 'Preencha o e-mail e a senha.';
    } else {
        try {
            $db = Conexao::getConexao();
            $sql = 'SELECT u.id_usuario, u.nome, u.email, u.senha, u.ativo, n.nome_nivel
                    FROM usuarios u
                    JOIN nivel_acessos n ON u.id_nivel = n.id_nivel
                    WHERE u.email = :email
                    LIMIT 1';
            $stmt = $db->prepare($sql);
            $stmt->bindValue(':email', $email, PDO::PARAM_STR);
            $stmt->execute();
            $usuario = $stmt->fetch();

            // Aceita senha com password_verify() (hash) ou comparação direta caso seja texto de teste inicial
            $senhaValida = false;
            if ($usuario) {
                if (password_verify($senha, (string) $usuario['senha']) || hash_equals((string) $usuario['senha'], $senha)) {
                    $senhaValida = true;
                }
            }

            if (!$usuario || !$senhaValida) {
                $erro = 'E-mail ou senha inválidos.';
            } elseif ((int) $usuario['ativo'] !== 1) {
                $erro = 'Este usuário está desativado no sistema.';
            } else {
                $_SESSION['usuario_id'] = (int) $usuario['id_usuario'];
                $_SESSION['usuario_nome'] = (string) $usuario['nome'];
                $_SESSION['usuario_nivel'] = (string) $usuario['nome_nivel'];

                header('Location: index.php');
                exit;
            }
        } catch (Throwable $e) {
            $erro = 'Erro ao autenticar: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Login — Armazém Casa & Pet</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f9; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .card { background: #fff; padding: 28px; border-radius: 8px; border: 1px solid #dce2e8; width: 100%; max-width: 380px; }
        h1 { font-size: 20px; margin-top: 0; }
        label { display: block; margin-top: 12px; font-size: 14px; font-weight: bold; }
        input { width: 100%; padding: 9px; margin-top: 4px; border: 1px solid #b8c2cc; border-radius: 4px; box-sizing: border-box; }
        button { width: 100%; margin-top: 18px; padding: 10px; background: #1f4e78; color: #fff; border: none; border-radius: 4px; font-size: 15px; cursor: pointer; }
        button:hover { background: #163a5a; }
        .erro { background: #fdecea; color: #b71c1c; padding: 10px; border-radius: 4px; margin-bottom: 12px; font-size: 14px; }
    </style>
</head>
<body>
    <div class="card">
        <h1>CRM — Armazém Casa & Pet</h1>
        <p style="font-size: 13px; color: #555;">Acesso da equipe ao painel de gestão.</p>

        <?php if ($erro !== ''): ?>
            <div class="erro"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="post">
            <label for="email">E-mail</label>
            <input type="email" id="email" name="email" required placeholder="thiago@armazemcasapet.com.br">

            <label for="senha">Senha</label>
            <input type="password" id="senha" name="senha" required placeholder="Digite sua senha">

            <button type="submit">Entrar</button>
        </form>
    </div>
</body>
</html>