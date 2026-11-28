<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/Conexao.php';
require_once __DIR__ . '/../dao/ClienteDAO.php';
require_once __DIR__ . '/../dao/ProdutoDAO.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

if (!isset($_SESSION['carrinho_venda']) || !is_array($_SESSION['carrinho_venda'])) {$_SESSION['carrinho_venda'] = [];
}

$usuarioNome = (string) ($_SESSION['usuario_nome'] ?? 'Operador');
$usuarioNivel = (string) ($_SESSION['usuario_nivel'] ?? 'Operador Balcão');

$mensagem = '';$tipoMensagem = 'info';

try {
    $db = Conexao::getConexao();
    $clienteDAO = new ClienteDAO();$produtoDAO = new ProdutoDAO();

    $clientes =$clienteDAO->listarTodos();
    $produtosAtivos =$produtoDAO->listarAtivos();
    $operadores =$db->query('SELECT id_usuario, nome FROM usuarios WHERE ativo = 1 ORDER BY nome')->fetchAll();

    $mapaProdutos = [];
    foreach ($produtosAtivos as $prod) {$mapaProdutos[(int) $prod->getIdProduto()] =$prod;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $acao =$_POST['acao'] ?? '';

        if ($acao === 'adicionar_item') {
            $idProduto = (int) ($_POST['id_produto'] ?? 0);
            $quantidade = (int) ($_POST['quantidade'] ?? 0);

            if (!isset($mapaProdutos[$idProduto])) {
                throw new InvalidArgumentException('Selecione um produto ativo válido.');
            }
            if ($quantidade <= 0) {
                throw new InvalidArgumentException('A quantidade deve ser maior que zero.');
            }

            $prod =$mapaProdutos[$idProduto];$qtdJaNoCarrinho = 0;
            foreach ($_SESSION['carrinho_venda'] as$itemAtual) {
                if ((int) $itemAtual['id_produto'] ===$idProduto) {
                    $qtdJaNoCarrinho += (int)$itemAtual['quantidade'];
                }
            }

            if (($qtdJaNoCarrinho + $quantidade) >$prod->getQuantidadeEstoque()) {
                throw new RuntimeException(
                    "Estoque insuficiente para '{$prod->getNomeProduto()}'. Disponível: {$prod->getQuantidadeEstoque()}."
                );
            }

            // Lista sequencial em memória na sessão
            $_SESSION['carrinho_venda'][] = [
                'id_produto' => $idProduto,
                'nome_produto' => $prod->getNomeProduto(),
                'quantidade' => $quantidade,
                'preco_unitario' => (float) $prod->getPrecoBase(),
            ];

            $mensagem = 'Item adicionado à lista da venda.';
            $tipoMensagem = 'sucesso';
        } elseif ($acao === 'remover_item') {
            $indice = (int) ($_POST['indice'] ?? -1);
            if (isset($_SESSION['carrinho_venda'][$indice])) {
                unset($_SESSION['carrinho_venda'][$indice]);
                $_SESSION['carrinho_venda'] = array_values($_SESSION['carrinho_venda']);
                $mensagem = 'Item removido da lista.';$tipoMensagem = 'aviso';
            }
        } elseif ($acao === 'limpar_carrinho') {$_SESSION['carrinho_venda'] = [];
            $mensagem = 'Lista de itens limpa.';$tipoMensagem = 'aviso';
        } elseif ($acao === 'finalizar_venda') {
            $idCliente = (int) ($_POST['id_cliente'] ?? 0);
            $idUsuario = (int) ($_POST['id_usuario'] ?? 0);
            $idPetRaw =$_POST['id_pet'] ?? '';
            $idPet = ($idPetRaw !== '' && (int) $idPetRaw > 0) ? (int)$idPetRaw : null;
            $tipoRegistro = (string) ($_POST['tipo_registro'] ?? 'Venda Balcão');
            $formaPagamento = (string) ($_POST['forma_pagamento'] ?? 'PIX');
            $statusPagamento = (string) ($_POST['status_pagamento'] ?? 'Pago');
            $observacao = trim((string) ($_POST['observacao'] ?? ''));

            if ($idCliente <= 0 \vert{}\vert{}$idUsuario <= 0) {
                throw new InvalidArgumentException('Cliente e operador são obrigatórios.');
            }
            if (empty($_SESSION['carrinho_venda'])) {
                throw new InvalidArgumentException('Adicione pelo menos um item antes de finalizar a venda.');
            }

            $db->beginTransaction();

            $sqlVenda = 'INSERT INTO vendas (
                            id_cliente,
                            id_usuario,
                            id_pet,
                            tipo_registro,
                            forma_pagamento,
                            status_pagamento,
                            observacao
                          ) VALUES (
                            :id_cliente,
                            :id_usuario,
                            :id_pet,
                            :tipo_registro,
                            :forma_pagamento,
                            :status_pagamento,
                            :observacao
                          )';
            $stmtVenda =$db->prepare($sqlVenda);$stmtVenda->bindValue(':id_cliente', $idCliente, PDO::PARAM_INT);$stmtVenda->bindValue(':id_usuario', $idUsuario, PDO::PARAM_INT);$stmtVenda->bindValue(':id_pet', $idPet,$idPet === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmtVenda->bindValue(':tipo_registro',$tipoRegistro, PDO::PARAM_STR);
            $stmtVenda->bindValue(':forma_pagamento',$formaPagamento, PDO::PARAM_STR);
            $stmtVenda->bindValue(':status_pagamento',$statusPagamento, PDO::PARAM_STR);
            $stmtVenda->bindValue(':observacao',$observacao !== '' ? $observacao : null,$observacao !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtVenda->execute();

            $idVenda = (int)$db->lastInsertId();

            $sqlItem = 'INSERT INTO itens_venda (id_venda, id_produto, quantidade, preco_unitario)
                        VALUES (:id_venda, :id_produto, :quantidade, :preco_unitario)';
            $stmtItem = $db->prepare($sqlItem);

            foreach ($_SESSION['carrinho_venda'] as $item) {$stmtItem->bindValue(':id_venda', $idVenda, PDO::PARAM_INT);$stmtItem->bindValue(':id_produto', (int) $item['id_produto'], PDO::PARAM_INT);$stmtItem->bindValue(':quantidade', (int) $item['quantidade'], PDO::PARAM_INT);$stmtItem->bindValue(':preco_unitario', (string) $item['preco_unitario'], PDO::PARAM_STR);$stmtItem->execute();
            }

            $db->commit();$_SESSION['carrinho_venda'] = [];
            $produtosAtivos =$produtoDAO->listarAtivos();

            $mensagem = "Venda #{$idVenda} registrada com sucesso! Estoque, valor total e fidelidade atualizados no MySQL.";
            $tipoMensagem = 'sucesso';
        }
    }

    $pets =$db->query('SELECT id_pet, nome, especie, id_cliente FROM pets ORDER BY nome')->fetchAll();
} catch (Throwable $e) {
    if (isset($db) &&$db instanceof PDO && $db->inTransaction()) {$db->rollBack();
    }
    $mensagem = 'Erro: ' . $e->getMessage();$tipoMensagem = 'erro';
    $clientes =$clientes ?? [];
    $produtosAtivos =$produtosAtivos ?? [];
    $operadores =$operadores ?? [];
    $pets =$pets ?? [];
}

$totalCarrinho = 0.0;
foreach ($_SESSION['carrinho_venda'] as $item) {$totalCarrinho += ((int) $item['quantidade']) * ((float)$item['preco_unitario']);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Nova Venda / Balcão — Armazém Casa & Pet</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f4f6f9; color: #222; }
        .layout { display: flex; min-height: 100vh; }
        .sidebar { width: 220px; background: #1c2833; color: #fff; padding: 20px; box-sizing: border-box; }
        .sidebar h2 { font-size: 17px; margin-top: 0; }
        .sidebar a { display: block; color: #d6dbdf; text-decoration: none; padding: 9px 10px; border-radius: 4px; margin-bottom: 6px; font-size: 14px; }
        .sidebar a:hover, .sidebar a.ativo { background: #2e4053; color: #fff; }
        .content { flex: 1; padding: 24px; }
        .box { background: #fff; padding: 18px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #dce2e8; }
        .msg { padding: 12px 16px; border-radius: 5px; margin-bottom: 18px; font-weight: bold; }
        .sucesso { background: #e8f7ee; color: #1b5e20; border-left: 5px solid #2e7d32; }
        .erro { background: #fdecea; color: #b71c1c; border-left: 5px solid #c62828; }
        .aviso { background: #fff8e1; color: #e65100; border-left: 5px solid #ef6c00; }
        .info { background: #e3f2fd; color: #0d47a1; border-left: 5px solid #1565c0; }
        label { display: inline-block; margin-right: 12px; margin-bottom: 10px; font-size: 13px; font-weight: bold; }
        select, input[type="number"], input[type="text"] { padding: 7px 8px; border: 1px solid #b8c2cc; border-radius: 4px; }
        button { padding: 8px 14px; border: none; border-radius: 4px; background: #1f4e78; color: #fff; cursor: pointer; }
        button:hover { background: #163a5a; }
        .btn-del { background: #9e2a2b; padding: 5px 10px; font-size: 12px; }
        .btn-del:hover { background: #7a1f20; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #dce2e8; padding: 8px; text-align: left; font-size: 14px; }
        th { background: #eef2f6; }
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
        <a href="clientes.php">Clientes & Pets</a>
        <a href="produtos.php">Catálogo & Estoque</a>
        <a class="ativo" href="nova_venda.php">+ Nova Venda / Balcão</a>
        <a href="logout.php">Sair</a>
    </aside>

    <main class="content">
        <h1 style="margin-top: 0;">Registro de Venda / Balcão</h1>

        <?php if ($mensagem !== ''): ?>
            <div class="msg <?= htmlspecialchars($tipoMensagem, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="box">
            <h2 style="margin-top: 0; font-size: 16px;">1. Adicionar Item à Lista (Memória / Sessão)</h2>
            <form method="post">
                <input type="hidden" name="acao" value="adicionar_item">
                <label>
                    Produto:
                    <select name="id_produto" required>
                        <option value="">Selecione...</option>
                        <?php foreach ($produtosAtivos as$p): ?>
                            <option value="<?= (int) $p->getIdProduto() ?>">
                                <?= htmlspecialchars($p->getNomeProduto(), ENT_QUOTES, 'UTF-8') ?>
                                (R$ <?= number_format((float) $p->getPrecoBase(), 2, ',', '.') ?> \vert{} Estoque: <?= (int)$p->getQuantidadeEstoque() ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    Quantidade:
                    <input type="number" name="quantidade" min="1" value="1" required>
                </label>
                <button type="submit">+ Adicionar à Lista</button>
            </form>

            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Produto</th>
                        <th>Qtd</th>
                        <th>Preço Unit.</th>
                        <th>Subtotal</th>
                        <th>Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($_SESSION['carrinho_venda'])): ?>
                        <tr><td colspan="6">Nenhum item adicionado ainda.</td></tr>
                    <?php else: ?>
                        <?php foreach ($_SESSION['carrinho_venda'] as $idx =>$item): ?>
                            <?php $sub = ((int) $item['quantidade']) * ((float)$item['preco_unitario']); ?>
                            <tr>
                                <td><?= $idx + 1 ?></td>
                                <td><?= htmlspecialchars((string) $item['nome_produto'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= (int) $item['quantidade'] ?></td>
                                <td>R$<?= number_format((float)$item['preco_unitario'], 2, ',', '.') ?></td>
                                <td>R$<?= number_format($sub, 2, ',', '.') ?></td>
                                <td>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="acao" value="remover_item">
                                        <input type="hidden" name="indice" value="<?= $idx ?>">
                                        <button type="submit" class="btn-del">Remover</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            <p><strong>Total da Lista:</strong> R$<?= number_format($totalCarrinho, 2, ',', '.') ?></p>
        </div>

        <div class="box">
            <h2 style="margin-top: 0; font-size: 16px;">2. Finalizar Venda no MySQL</h2>
            <form method="post">
                <input type="hidden" name="acao" value="finalizar_venda">
                <label>
                    Cliente:
                    <select name="id_cliente" required>
                        <option value="">Selecione...</option>
                        <?php foreach ($clientes as$c): ?>
                            <option value="<?= (int) $c->getId() ?>">
                                <?= htmlspecialchars($c->getNome() . ' (' .$c->getCpfCnpj() . ')', ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    Pet (opcional p/ empório):
                    <select name="id_pet">
                        <option value="">Sem pet (Casa / Comida / Avulso)</option>
                        <?php foreach ($pets as$pet): ?>
                            <option value="<?= (int) $pet['id_pet'] ?>">
                                <?= htmlspecialchars((string) $pet['nome'] . ' (' . (string)$pet['especie'] . ')', ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    Operador:
                    <select name="id_usuario" required>
                        <?php foreach ($operadores as$op): ?>
                            <option value="<?= (int) $op['id_usuario'] ?>">
                                <?= htmlspecialchars((string) $op['nome'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <br>
                <label>
                    Tipo:
                    <select name="tipo_registro">