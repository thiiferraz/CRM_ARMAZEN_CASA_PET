<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/Conexao.php';
require_once __DIR__ . '/../model/Produto.php';
require_once __DIR__ . '/../dao/ProdutoDAO.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$usuarioNome = (string) ($_SESSION['usuario_nome'] ?? 'Operador');
$usuarioNivel = (string) ($_SESSION['usuario_nivel'] ?? 'Operador Balcão');
$ehAdministrador = (mb_strtolower($usuarioNivel, 'UTF-8') === 'administrador');

$mensagem = '';
$tipoMensagem = 'info';
$busca = trim((string) ($_GET['busca'] ?? ''));
$ordenar = (string) ($_GET['ordenar'] ?? 'id_asc');

try {
    $db = Conexao::getConexao();
    $produtoDAO = new ProdutoDAO();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $acao = $_POST['acao'] ?? '';

        if ($acao === 'cadastrar_produto') {
            $nomeProduto = trim((string) ($_POST['nome_produto'] ?? ''));
            $idCategoria = (int) ($_POST['id_categoria'] ?? 1);
            $precoBase = (float) ($_POST['preco_base'] ?? 0);
            $quantidade = (int) ($_POST['quantidade'] ?? 0);
            $estoqueMinimo = (int) ($_POST['estoque_minimo'] ?? 5);
            $cicloRaw = trim((string) ($_POST['ciclo_recompra_dias'] ?? ''));
            $ciclo = ($cicloRaw !== '' && (int) $cicloRaw > 0) ? (int) $cicloRaw : null;
            $localizacao = trim((string) ($_POST['localizacao'] ?? 'Depósito Principal'));

            if ($nomeProduto === '' || $idCategoria <= 0) {
                throw new InvalidArgumentException('Informe o nome do produto e a categoria.');
            }
            if ($precoBase < 0 || $quantidade < 0 || $estoqueMinimo < 0) {
                throw new InvalidArgumentException('Preço, estoque e estoque mínimo não podem ser negativos.');
            }

            $novoProduto = new Produto(
                nomeProduto: $nomeProduto,
                idCategoria: $idCategoria,
                precoBase: $precoBase,
                quantidadeEstoque: $quantidade,
                cicloRecompraDias: $ciclo,
                ativo: true,
                estoqueMinimo: $estoqueMinimo,
                localizacao: $localizacao !== '' ? $localizacao : 'Depósito Principal'
            );

            $novoId = $produtoDAO->inserir($novoProduto);
            $mensagem = "Produto cadastrado com sucesso (ID #{$novoId}).";
            $tipoMensagem = 'sucesso';
        } elseif ($acao === 'atualizar_produto') {
            $idProduto = (int) ($_POST['id_produto'] ?? 0);
            $precoBase = (float) ($_POST['preco_base'] ?? -1);
            $quantidade = (int) ($_POST['quantidade'] ?? -1);
            $localizacao = trim((string) ($_POST['localizacao'] ?? ''));

            $prodAtual = $produtoDAO->buscarPorId($idProduto);
            if (!$prodAtual) {
                throw new RuntimeException("Produto #{$idProduto} não encontrado.");
            }
            if ($precoBase < 0 || $quantidade < 0) {
                throw new InvalidArgumentException('Preço e quantidade devem ser maiores ou iguais a zero.');
            }

            // Regra de perfil: apenas Administrador altera preço base
            if ($ehAdministrador) {
                $prodAtual->setPrecoBase($precoBase);
            }
            $prodAtual->setQuantidadeEstoque($quantidade);
            if ($localizacao !== '') {
                $prodAtual->setLocalizacao($localizacao);
            }

            $produtoDAO->atualizar($prodAtual);
            $mensagem = $ehAdministrador
                ? "Produto #{$idProduto} (preço, estoque e localização) atualizado."
                : "Estoque e localização do Produto #{$idProduto} atualizados (alteração de preço exige perfil Administrador).";
            $tipoMensagem = 'sucesso';
        } elseif ($acao === 'desativar_produto') {
            if (!$ehAdministrador) {
                throw new RuntimeException('Apenas usuários com perfil Administrador podem desativar produtos.');
            }
            $idProduto = (int) ($_POST['id_produto'] ?? 0);
            if ($idProduto <= 0 || !$produtoDAO->desativar($idProduto)) {
                throw new RuntimeException("Não foi possível desativar o Produto #{$idProduto}.");
            }
            $mensagem = "Produto #{$idProduto} desativado (exclusão lógica: ativo = FALSE).";
            $tipoMensagem = 'sucesso';
        }
    }

    $categorias = $db->query('SELECT id_categoria, nome_categoria, departamento FROM categorias ORDER BY departamento, nome_categoria')->fetchAll();
    $produtos = $produtoDAO->listarAtivos();

    // Busca textual por nome ou localização
    if ($busca !== '') {
        $needle = mb_strtolower($busca, 'UTF-8');
        $produtos = array_values(array_filter($produtos, static function (Produto $p) use ($needle): bool {
            $alvo = mb_strtolower($p->getNomeProduto() . ' ' . $p->getLocalizacao(), 'UTF-8');
            return mb_strpos($alvo, $needle) !== false;
        }));
    }

    // Ordenação dinâmica com usort
    usort($produtos, static function (Produto $a, Produto $b) use ($ordenar): int {
        return match ($ordenar) {
            'nome_asc'   => strcasecmp($a->getNomeProduto(), $b->getNomeProduto()),
            'preco_asc'  => $a->getPrecoBase() <=> $b->getPrecoBase(),
            'preco_desc' => $b->getPrecoBase() <=> $a->getPrecoBase(),
            'estoque_asc'=> $a->getQuantidadeEstoque() <=> $b->getQuantidadeEstoque(),
            default      => ((int) $a->getIdProduto()) <=> ((int) $b->getIdProduto()),
        };
    });
} catch (Throwable $e) {
    $mensagem = $e->getMessage();
    $tipoMensagem = 'erro';
    $categorias = $categorias ?? [];
    $produtos = $produtos ?? [];
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Catálogo & Estoque — Armazém Casa & Pet</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f4f6f9; color: #222; }
        .layout { display: flex; min-height: 100vh; }
        .sidebar { width: 220px; background: #1c2833; color: #fff; padding: 20px; box-sizing: border-box; }
        .sidebar h2 { font-size: 17px; margin-top: 0; }
        .sidebar a { display: block; color: #d6dbdf; text-decoration: none; padding: 9px 10px; border-radius: 4px; margin-bottom: 6px; font-size: 14px; }
        .sidebar a:hover, .sidebar a.ativo { background: #2e4053; color: #fff; }
        .content { flex: 1; padding: 24px; }
        .card { background: #fff; padding: 18px; border-radius: 6px; border: 1px solid #dce2e8; margin-bottom: 18px; }
        label { display: inline-block; margin-right: 12px; margin-bottom: 10px; font-size: 13px; font-weight: bold; }
        input, select { padding: 7px; border: 1px solid #b8c2cc; border-radius: 4px; }
        button { padding: 7px 13px; background: #1f4e78; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-size: 13px; }
        button:hover { background: #163a5a; }
        .btn-del { background: #9e2a2b; }
        .btn-del:hover { background: #7a1f20; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #dce2e8; padding: 8px; text-align: left; font-size: 13px; }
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
        <a href="clientes.php">Clientes & Pets</a>
        <a class="ativo" href="produtos.php">Catálogo & Estoque</a>
        <a href="nova_venda.php">+ Nova Venda / Balcão</a>
        <a href="logout.php">Sair</a>
    </aside>

    <main class="content">
        <h1 style="margin-top: 0;">Catálogo & Estoque</h1>

        <?php if ($mensagem !== ''): ?>
            <div class="msg <?= htmlspecialchars($tipoMensagem, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2 style="margin-top: 0; font-size: 16px;">Cadastrar Novo Produto</h2>
            <form method="post">
                <input type="hidden" name="acao" value="cadastrar_produto">
                <label>Nome do Produto
                    <input type="text" name="nome_produto" required size="30" placeholder="Ex.: Ração Premium 10kg">
                </label>
                <label>Categoria
                    <select name="id_categoria" required>
                        <?php foreach ($categorias as $cat): ?>
                            <option value="<?= (int) $cat['id_categoria'] ?>">
                                <?= htmlspecialchars((string) $cat['departamento'] . ' — ' . (string) $cat['nome_categoria'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Preço Base (R$)
                    <input type="number" name="preco_base" step="0.01" min="0" required value="29.90">
                </label>
                <label>Estoque Inicial
                    <input type="number" name="quantidade" min="0" required value="10">
                </label>
                <label>Estoque Mínimo
                    <input type="number" name="estoque_minimo" min="0" value="5">
                </label>
                <label>Ciclo Recompra (dias)
                    <input type="number" name="ciclo_recompra_dias" min="1" placeholder="Ex.: 30">
                </label>
                <label>Localização
                    <input type="text" name="localizacao" value="Depósito Principal">
                </label>
                <button type="submit">+ Cadastrar</button>
            </form>
        </div>

        <div class="card">
            <h2 style="margin-top: 0; font-size: 16px;">Produtos Ativos</h2>
            <form method="get" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                <input type="text" name="busca" value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>" placeholder="Buscar produto ou localização...">
                <select name="ordenar">
                    <option value="id_asc" <?= $ordenar === 'id_asc' ? 'selected' : '' ?>>Ordenar: Padrão (ID)</option>
                    <option value="nome_asc" <?= $ordenar === 'nome_asc' ? 'selected' : '' ?>>Nome (A–Z)</option>
                    <option value="preco_asc" <?= $ordenar === 'preco_asc' ? 'selected' : '' ?>>Menor Preço</option>
                    <option value="preco_desc" <?= $ordenar === 'preco_desc' ? 'selected' : '' ?>>Maior Preço</option>
                    <option value="estoque_asc" <?= $ordenar === 'estoque_asc' ? 'selected' : '' ?>>Menor Estoque</option>
                </select>
                <button type="submit">Aplicar</button>
                <?php if ($busca !== '' || $ordenar !== 'id_asc'): ?>
                    <a href="produtos.php" style="font-size: 13px;">Limpar</a>
                <?php endif; ?>
            </form>

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Produto</th>
                        <th>Preço Base</th>
                        <th>Estoque</th>
                        <th>Localização</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($produtos)): ?>
                        <tr><td colspan="6">Nenhum produto ativo encontrado.</td></tr>
                    <?php else: ?>
                        <?php foreach ($produtos as $p): ?>
                            <?php $idP = (int) $p->getIdProduto(); ?>
                            <tr>
                                <td><?= $idP ?></td>
                                <td><strong><?= htmlspecialchars($p->getNomeProduto(), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td>R$ <?= number_format((float) $p->getPrecoBase(), 2, ',', '.') ?></td>
                                <td>
                                    <?= (int) $p->getQuantidadeEstoque() ?>
                                    <?php if ((int) $p->getQuantidadeEstoque() <= (int) $p->getEstoqueMinimo()): ?>
                                        <span style="color: #b71c1c; font-weight: bold; font-size: 11px;">(BAIXO)</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($p->getLocalizacao(), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <form method="post" style="display: inline-flex; gap: 4px; align-items: center;">
                                        <input type="hidden" name="acao" value="atualizar_produto">
                                        <input type="hidden" name="id_produto" value="<?= $idP ?>">
                                        <input type="number" name="preco_base" step="0.01" min="0" value="<?= htmlspecialchars((string) $p->getPrecoBase(), ENT_QUOTES, 'UTF-8') ?>" style="width: 78px;" <?= $ehAdministrador ? '' : 'disabled title="Apenas Administrador"' ?>>
                                        <input type="number" name="quantidade" min="0" value="<?= (int) $p->getQuantidadeEstoque() ?>" style="width: 62px;">
                                        <input type="text" name="localizacao" value="<?= htmlspecialchars($p->getLocalizacao(), ENT_QUOTES, 'UTF-8') ?>" style="width: 120px;">
                                        <button type="submit">Salvar</button>
                                    </form>

                                    <?php if ($ehAdministrador): ?>
                                        <form method="post" style="display: inline;">
                                            <input type="hidden" name="acao" value="desativar_produto">
                                            <input type="hidden" name="id_produto" value="<?= $idP ?>">
                                            <button type="submit" class="btn-del">Desativar</button>
                                        </form>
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