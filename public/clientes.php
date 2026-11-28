<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/Conexao.php';
require_once __DIR__ . '/../dao/ClienteDAO.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$usuarioNome = (string) ($_SESSION['usuario_nome'] ?? 'Operador');
$usuarioNivel = (string) ($_SESSION['usuario_nivel'] ?? 'Operador Balcão');

$mensagem = '';
$tipoMensagem = 'info';
$busca = trim((string) ($_GET['busca'] ?? ''));

try {
    $db = Conexao::getConexao();
    $clienteDAO = new ClienteDAO();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $acao = $_POST['acao'] ?? '';

        if ($acao === 'cadastrar_cliente') {
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $cpfCnpj = trim((string) ($_POST['cpf_cnpj'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $telefone = trim((string) ($_POST['telefone'] ?? ''));
            $endereco = trim((string) ($_POST['endereco'] ?? ''));
            $idPerfil = (int) ($_POST['id_perfil'] ?? 1);

            if ($nome === '' || $cpfCnpj === '' || $email === '' || $telefone === '') {
                throw new InvalidArgumentException('Preencha nome, CPF/CNPJ, e-mail e telefone.');
            }

            // Regra de negócio: bloqueia duplicidade de CPF/CNPJ antes de gravar
            if ($clienteDAO->buscarPorCpf($cpfCnpj) !== null) {
                throw new RuntimeException("Já existe um cliente cadastrado com o CPF/CNPJ '{$cpfCnpj}'.");
            }

            $novoCliente = new Cliente(
                nome: $nome,
                email: $email,
                telefone: $telefone,
                cpfCnpj: $cpfCnpj,
                endereco: $endereco,
                perfilId: $idPerfil
            );

            try {
                $novoId = $clienteDAO->inserir($novoCliente);
                $mensagem = "Cliente cadastrado com sucesso (ID #{$novoId}).";
                $tipoMensagem = 'sucesso';
            } catch (RuntimeException $e) {
                $prev = $e->getPrevious();
                if ($prev instanceof PDOException && $prev->getCode() === '23000') {
                    throw new RuntimeException('CPF/CNPJ ou e-mail já cadastrado no sistema.');
                }
                throw $e;
            }
        } elseif ($acao === 'cadastrar_pet') {
            $idCliente = (int) ($_POST['id_cliente'] ?? 0);
            $nomePet = trim((string) ($_POST['nome_pet'] ?? ''));
            $especie = trim((string) ($_POST['especie'] ?? 'Cão'));
            $raca = trim((string) ($_POST['raca'] ?? ''));
            $porte = trim((string) ($_POST['porte'] ?? 'Médio'));
            $obsSaude = trim((string) ($_POST['saude_observacao'] ?? ''));

            if ($idCliente <= 0 || $nomePet === '' || $especie === '') {
                throw new InvalidArgumentException('Selecione o tutor e informe o nome e a espécie do pet.');
            }

            $sqlPet = 'INSERT INTO pets (id_cliente, nome, especie, raca, porte, saude_observacao)
                       VALUES (:id_cliente, :nome, :especie, :raca, :porte, :saude_observacao)';
            $stmtPet = $db->prepare($sqlPet);
            $stmtPet->bindValue(':id_cliente', $idCliente, PDO::PARAM_INT);
            $stmtPet->bindValue(':nome', $nomePet, PDO::PARAM_STR);
            $stmtPet->bindValue(':especie', $especie, PDO::PARAM_STR);
            $stmtPet->bindValue(':raca', $raca !== '' ? $raca : null, $raca !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtPet->bindValue(':porte', $porte !== '' ? $porte : null, $porte !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtPet->bindValue(':saude_observacao', $obsSaude !== '' ? $obsSaude : null, $obsSaude !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtPet->execute();

            $mensagem = "Pet '{$nomePet}' vinculado ao tutor com sucesso.";
            $tipoMensagem = 'sucesso';
        }
    }

    $perfis = $db->query('SELECT id_perfil, tipo, descricao FROM perfil ORDER BY id_perfil')->fetchAll();
    $todosClientes = $clienteDAO->listarTodos();

    // Filtra por nome, CPF/CNPJ ou telefone quando houver busca
    if ($busca !== '') {
        $needle = mb_strtolower($busca, 'UTF-8');
        $todosClientes = array_values(array_filter($todosClientes, static function (Cliente $c) use ($needle): bool {
            $alvo = mb_strtolower(
                $c->getNome() . ' ' . $c->getCpfCnpj() . ' ' . $c->getTelefone() . ' ' . $c->getEmail(),
                'UTF-8'
            );
            return mb_strpos($alvo, $needle) !== false;
        }));
    }

    // Mapeia pets e saldo de fidelidade por cliente
    $petsPorCliente = [];
    foreach ($db->query('SELECT id_pet, id_cliente, nome, especie, raca, porte FROM pets ORDER BY nome')->fetchAll() as $p) {
        $petsPorCliente[(int) $p['id_cliente']][] = $p;
    }

    $pontosPorCliente = [];
    foreach ($db->query('SELECT id_cliente, saldo_pontos FROM pontos_fidelidade')->fetchAll() as $pt) {
        $pontosPorCliente[(int) $pt['id_cliente']] = (int) $pt['saldo_pontos'];
    }
} catch (Throwable $e) {
    $mensagem = $e->getMessage();
    $tipoMensagem = 'erro';
    $perfis = $perfis ?? [];
    $todosClientes = $todosClientes ?? [];
    $petsPorCliente = $petsPorCliente ?? [];
    $pontosPorCliente = $pontosPorCliente ?? [];
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Clientes & Pets — Armazém Casa & Pet</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f4f6f9; color: #222; }
        .layout { display: flex; min-height: 100vh; }
        .sidebar { width: 220px; background: #1c2833; color: #fff; padding: 20px; box-sizing: border-box; }
        .sidebar h2 { font-size: 17px; margin-top: 0; }
        .sidebar a { display: block; color: #d6dbdf; text-decoration: none; padding: 9px 10px; border-radius: 4px; margin-bottom: 6px; font-size: 14px; }
        .sidebar a:hover, .sidebar a.ativo { background: #2e4053; color: #fff; }
        .content { flex: 1; padding: 24px; }
        .card { background: #fff; padding: 18px; border-radius: 6px; border: 1px solid #dce2e8; margin-bottom: 18px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        label { display: block; margin-top: 8px; font-size: 13px; font-weight: bold; }
        input, select { width: 100%; padding: 7px; margin-top: 3px; border: 1px solid #b8c2cc; border-radius: 4px; box-sizing: border-box; }
        button { margin-top: 12px; padding: 8px 14px; background: #1f4e78; color: #fff; border: none; border-radius: 4px; cursor: pointer; }
        button:hover { background: #163a5a; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #dce2e8; padding: 8px; text-align: left; font-size: 13px; vertical-align: top; }
        th { background: #eef2f6; }
        .msg { padding: 12px 16px; border-radius: 5px; margin-bottom: 16px; font-weight: bold; }
        .sucesso { background: #e8f7ee; color: #1b5e20; border-left: 5px solid #2e7d32; }
        .erro { background: #fdecea; color: #b71c1c; border-left: 5px solid #c62828; }
        .info { background: #e3f2fd; color: #0d47a1; border-left: 5px solid #1565c0; }
    </style>
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <h2>Armazém Casa & Pet</h2>
        <p style="font-size: 12px; color: #aab7b8;">
            <?= htmlspecialchars($usuarioNome, ENT_QUOTES, 'UTF-8') ?><br>
            <?= htmlspecialchars($usuarioNivel, ENT_QUOTES, 'UTF-8') ?>
        </p>
        <hr style="border-color: #2e4053; margin: 14px 0;">
        <a href="index.php">Dashboard</a>
        <a class="ativo" href="clientes.php">Clientes & Pets</a>
        <a href="produtos.php">Catálogo & Estoque</a>
        <a href="nova_venda.php">+ Nova Venda / Balcão</a>
        <a href="logout.php">Sair</a>
    </aside>

    <main class="content">
        <h1 style="margin-top: 0;">Clientes & Pets</h1>

        <?php if ($mensagem !== ''): ?>
            <div class="msg <?= htmlspecialchars($tipoMensagem, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="grid-2">
            <div class="card">
                <h2 style="margin-top: 0; font-size: 16px;">Cadastrar Novo Cliente</h2>
                <form method="post">
                    <input type="hidden" name="acao" value="cadastrar_cliente">
                    <label>Nome Completo / Razão Social
                        <input type="text" name="nome" required placeholder="Ex.: Mariana Silva">
                    </label>
                    <label>Perfil
                        <select name="id_perfil">
                            <?php foreach ($perfis as $pf): ?>
                                <option value="<?= (int) $pf['id_perfil'] ?>">
                                    <?= htmlspecialchars((string) $pf['tipo'] . ' — ' . (string) $pf['descricao'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>CPF / CNPJ
                        <input type="text" name="cpf_cnpj" required placeholder="000.000.000-00">
                    </label>
                    <label>E-mail
                        <input type="email" name="email" required placeholder="cliente@email.com">
                    </label>
                    <label>Telefone / WhatsApp
                        <input type="text" name="telefone" required placeholder="(31) 99999-0000">
                    </label>
                    <label>Endereço
                        <input type="text" name="endereco" placeholder="Contagem - MG">
                    </label>
                    <button type="submit">Salvar Cliente</button>
                </form>
            </div>

            <div class="card">
                <h2 style="margin-top: 0; font-size: 16px;">Vincular Novo Pet ao Tutor</h2>
                <form method="post">
                    <input type="hidden" name="acao" value="cadastrar_pet">
                    <label>Tutor (Cliente)
                        <select name="id_cliente" required>
                            <option value="">Selecione...</option>
                            <?php foreach ($todosClientes as $cli): ?>
                                <option value="<?= (int) $cli->getId() ?>">
                                    <?= htmlspecialchars($cli->getNome() . ' (' . $cli->getCpfCnpj() . ')', ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Nome do Pet
                        <input type="text" name="nome_pet" required placeholder="Ex.: Mel">
                    </label>
                    <label>Espécie
                        <input type="text" name="especie" required value="Cão">
                    </label>
                    <label>Raça
                        <input type="text" name="raca" placeholder="Ex.: Labrador">
                    </label>
                    <label>Porte
                        <select name="porte">
                            <option value="Pequeno">Pequeno</option>
                            <option value="Médio" selected>Médio</option>
                            <option value="Grande">Grande</option>
                        </select>
                    </label>
                    <label>Observação de Saúde / Consumo
                        <input type="text" name="saude_observacao" placeholder="Ex.: Consome ração 15kg a cada 30 dias">
                    </label>
                    <button type="submit">Vincular Pet</button>
                </form>
            </div>
        </div>

        <div class="card">
            <h2 style="margin-top: 0; font-size: 16px;">Base de Clientes, Pets e Fidelidade</h2>
            <form method="get" style="display: flex; gap: 8px; align-items: center;">
                <input type="text" name="busca" value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>" placeholder="Buscar por nome, CPF/CNPJ, telefone ou e-mail..." style="max-width: 360px; margin-top: 0;">
                <button type="submit" style="margin-top: 0;">Buscar</button>
                <?php if ($busca !== ''): ?>
                    <a href="clientes.php" style="font-size: 13px; margin-left: 6px;">Limpar</a>
                <?php endif; ?>
            </form>

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Cliente</th>
                        <th>CPF/CNPJ</th>
                        <th>Contato</th>
                        <th>Pontos</th>
                        <th>Pets Cadastrados</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($todosClientes)): ?>
                        <tr><td colspan="6">Nenhum cliente encontrado.</td></tr>
                    <?php else: ?>
                        <?php foreach ($todosClientes as $cli): ?>
                            <?php
                            $idC = (int) $cli->getId();
                            $petsCliente = $petsPorCliente[$idC] ?? [];
                            $pts = $pontosPorCliente[$idC] ?? 0;
                            ?>
                            <tr>
                                <td><?= $idC ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($cli->getNome(), ENT_QUOTES, 'UTF-8') ?></strong><br>
                                    <span style="color: #666; font-size: 12px;"><?= htmlspecialchars($cli->getEndereco(), ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td><?= htmlspecialchars($cli->getCpfCnpj(), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?= htmlspecialchars($cli->getTelefone(), ENT_QUOTES, 'UTF-8') ?><br>
                                    <span style="color: #666; font-size: 12px;"><?= htmlspecialchars($cli->getEmail(), ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td><strong><?= $pts ?></strong> pts</td>
                                <td>
                                    <?php if (empty($petsCliente)): ?>
                                        <span style="color: #777;">Sem pet (Empório/Avulso)</span>
                                    <?php else: ?>
                                        <?php foreach ($petsCliente as $ptItem): ?>
                                            <div>
                                                <?= htmlspecialchars((string) $ptItem['nome'], ENT_QUOTES, 'UTF-8') ?>
                                                (<?= htmlspecialchars((string) $ptItem['especie'], ENT_QUOTES, 'UTF-8') ?>
                                                <?= !empty($ptItem['raca']) ? ' - ' . htmlspecialchars((string) $ptItem['raca'], ENT_QUOTES, 'UTF-8') : '' ?>)
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
</body>
</html>