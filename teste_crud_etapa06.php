<?php
declare(strict_types=1);

require_once __DIR__ . '/config/Conexao.php';
require_once __DIR__ . '/model/Produto.php';
require_once __DIR__ . '/model/Cliente.php';
require_once __DIR__ . '/dao/ProdutoDAO.php';
require_once __DIR__ . '/dao/ClienteDAO.php';

$acao = $_GET['acao'] ?? '';
$mensagem = '';
$tipoMensagem = 'info';

try {
    // Garante que a conexão PDO está ativa logo no início
    Conexao::getConexao();
    $conexaoOk = true;
} catch (Throwable $e) {
    $conexaoOk = false;
    $mensagem = 'Erro na conexão com o banco: ' . $e->getMessage();
    $tipoMensagem = 'erro';
}

$produtoDAO = $conexaoOk ? new ProdutoDAO() : null;
$clienteDAO = $conexaoOk ? new ClienteDAO() : null;

// ==========================================================
// EXECUÇÃO DAS AÇÕES DO CRUD VIA BOTÕES NA TELA
// ==========================================================
if ($conexaoOk && $acao !== '') {
    try {
        switch ($acao) {
            case 'create_produto':
                $novoProduto = new Produto(
                    nomeProduto: 'Petisco Natural Frango Desidratado 150g',
                    idCategoria: 1, // Rações & Acessórios
                    precoBase: 24.90,
                    quantidadeEstoque: 12,
                    cicloRecompraDias: 15,
                    ativo: true,
                    estoqueMinimo: 4,
                    localizacao: 'Corredor A - Prateleira 3'
                );
                $idCriado = $produtoDAO->inserir($novoProduto);
                $mensagem = "CREATE (Produto): Produto inserido em 'produtos' e 'estoques' com ID #{$idCriado}.";
                $tipoMensagem = 'sucesso';
                break;

            case 'update_produto':
                $idAlvo = isset($_GET['id']) ? (int) $_GET['id'] : 0;
                $prodExistente = $idAlvo > 0 ? $produtoDAO->buscarPorId($idAlvo) : null;

                if (!$prodExistente) {
                    $todos = $produtoDAO->listarAtivos();
                    $prodExistente = !empty($todos) ? $todos[count($todos) - 1] : null;
                }

                if ($prodExistente) {
                    $prodExistente->setPrecoBase((float) $prodExistente->getPrecoBase() + 5.00);
                    $prodExistente->setQuantidadeEstoque($prodExistente->getQuantidadeEstoque() + 3);
                    $produtoDAO->atualizar($prodExistente);
                    $mensagem = "UPDATE (Produto #{$prodExistente->getIdProduto()}): Preço reajustado em +R$ 5,00 e estoque somado em +3 unidades.";
                    $tipoMensagem = 'sucesso';
                } else {
                    $mensagem = 'UPDATE (Produto): Nenhum produto ativo encontrado para atualizar.';
                    $tipoMensagem = 'aviso';
                }
                break;

            case 'delete_logico_produto':
                $idAlvo = isset($_GET['id']) ? (int) $_GET['id'] : 0;
                if ($idAlvo <= 0) {
                    $todos = $produtoDAO->listarAtivos();
                    $ultimo = !empty($todos) ? $todos[count($todos) - 1] : null;
                    $idAlvo = $ultimo ? (int) $ultimo->getIdProduto() : 0;
                }

                if ($idAlvo > 0 && $produtoDAO->desativar($idAlvo)) {
                    $mensagem = "DELETE LÓGICO (Produto #{$idAlvo}): Marcado como inativo (ativo = FALSE), preservando histórico de vendas.";
                    $tipoMensagem = 'sucesso';
                } else {
                    $mensagem = "DELETE LÓGICO: Produto #{$idAlvo} não encontrado ou já inativo.";
                    $tipoMensagem = 'aviso';
                }
                break;

            case 'create_cliente':
                $sufixo = (string) random_int(100, 999);
                $cpfTeste = "999.888.{$sufixo}-00";
                $emailTeste = "teste.crm.{$sufixo}@email.com";

                $novoCliente = new Cliente(
                    nome: "Cliente Demonstração {$sufixo}",
                    email: $emailTeste,
                    telefone: '(31) 99777-6655',
                    cpfCnpj: $cpfTeste,
                    endereco: 'Contagem - MG',
                    perfilId: 1
                );
                $idCliente = $clienteDAO->inserir($novoCliente);
                $mensagem = "CREATE (Cliente): Cliente cadastrado com ID #{$idCliente} e CPF {$cpfTeste} (+ carteira de pontos criada).";
                $tipoMensagem = 'sucesso';
                break;

            case 'update_cliente':
                $clientesLista = $clienteDAO->listarTodos();
                if (!empty($clientesLista)) {
                    $alvo = $clientesLista[count($clientesLista) - 1];
                    $clienteAtualizado = new Cliente(
                        nome: $alvo->getNome(),
                        email: $alvo->getEmail(),
                        telefone: '(31) 98800-1122',
                        cpfCnpj: $alvo->getCpfCnpj(),
                        endereco: 'Belo Horizonte - MG (Atualizado)',
                        perfilId: $alvo->getPerfilId(),
                        id: $alvo->getId()
                    );
                    $clienteDAO->atualizar((int) $alvo->getId(), $clienteAtualizado);
                    $mensagem = "UPDATE (Cliente #{$alvo->getId()}): Endereço e telefone atualizados no MySQL.";
                    $tipoMensagem = 'sucesso';
                } else {
                    $mensagem = 'UPDATE (Cliente): Nenhum cliente encontrado.';
                    $tipoMensagem = 'aviso';
                }
                break;

            default:
                $mensagem = 'Ação não reconhecida.';
                $tipoMensagem = 'aviso';
                break;
        }
    } catch (Throwable $e) {
        $mensagem = 'Falha na operação: ' . $e->getMessage();
        $tipoMensagem = 'erro';
    }
}

$produtosAtivos = $conexaoOk ? $produtoDAO->listarAtivos() : [];
$clientesCadastrados = $conexaoOk ? $clienteDAO->listarTodos() : [];

$cores = [
    'sucesso' => ['bg' => '#e8f7ee', 'borda' => '#2e7d32', 'texto' => '#1b5e20'],
    'erro'    => ['bg' => '#fdecea', 'borda' => '#c62828', 'texto' => '#b71c1c'],
    'aviso'   => ['bg' => '#fff8e1', 'borda' => '#ef6c00', 'texto' => '#e65100'],
    'info'    => ['bg' => '#e3f2fd', 'borda' => '#1565c0', 'texto' => '#0d47a1'],
];
$estilo = $cores[$tipoMensagem] ?? $cores['info'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Teste CRUD — Etapa 06 | Armazém Casa & Pet</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 28px; background: #f5f6f8; color: #222; }
        h1, h2 { margin-top: 0; }
        .caixa-status { padding: 12px 16px; border-left: 5px solid <?= $estilo['borda'] ?>; background: <?= $estilo['bg'] ?>; color: <?= $estilo['texto'] ?>; margin-bottom: 20px; border-radius: 4px; }
        .acoes { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 24px; }
        .btn { display: inline-block; padding: 9px 14px; text-decoration: none; background: #1f4e78; color: #fff; border-radius: 4px; font-size: 14px; }
        .btn:hover { background: #163a5a; }
        .btn-warn { background: #8a5a00; }
        .btn-warn:hover { background: #6b4500; }
        .btn-danger { background: #9e2a2b; }
        .btn-danger:hover { background: #7a1f20; }
        .btn-sec { background: #4a5568; }
        .btn-sec:hover { background: #2d3748; }
        table { width: 100%; border-collapse: collapse; background: #fff; margin-bottom: 28px; }
        th, td { border: 1px solid #d9dee5; padding: 8px 10px; text-align: left; font-size: 14px; }
        th { background: #eef2f6; }
        .link-acao { margin-right: 8px; font-size: 13px; }
    </style>
</head>
<body>
    <h1>Demonstração Prática — Etapa 06 (PDO + Padrão DAO)</h1>
    <p><strong>Banco:</strong> <code>crm_armazem_casa_pet</code> | <strong>Status da Conexão:</strong> <?= $conexaoOk ? 'Conectado via PDO' : 'Falha na conexão' ?></p>

    <?php if ($mensagem !== ''): ?>
        <div class="caixa-status"><?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="acoes">
        <a class="btn" href="?acao=create_produto">+ Create Produto (com Estoque)</a>
        <a class="btn btn-warn" href="?acao=update_produto">~ Update Último Produto</a>
        <a class="btn btn-danger" href="?acao=delete_logico_produto">x Delete Lógico Último Produto</a>
        <a class="btn" href="?acao=create_cliente">+ Create Cliente</a>
        <a class="btn btn-warn" href="?acao=update_cliente">~ Update Último Cliente</a>
        <a class="btn btn-sec" href="teste_crud_etapa06.php">Read (Atualizar Lista)</a>
    </div>

    <h2>READ — Produtos Ativos (via <code>vw_estoque_atual</code>)</h2>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Produto</th>
                <th>Preço Base</th>
                <th>Saldo Estoque</th>
                <th>Mínimo</th>
                <th>Localização</th>
                <th>Ações no Item</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($produtosAtivos)): ?>
                <tr><td colspan="7">Nenhum produto ativo encontrado.</td></tr>
            <?php else: ?>
                <?php foreach ($produtosAtivos as $p): ?>
                    <?php $idP = (int) $p->getIdProduto(); ?>
                    <tr>
                        <td><?= $idP ?></td>
                        <td><?= htmlspecialchars($p->getNomeProduto(), ENT_QUOTES, 'UTF-8') ?></td>
                        <td>R$ <?= number_format((float) $p->getPrecoBase(), 2, ',', '.') ?></td>
                        <td><?= (int) $p->getQuantidadeEstoque() ?></td>
                        <td><?= (int) $p->getEstoqueMinimo() ?></td>
                        <td><?= htmlspecialchars($p->getLocalizacao(), ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <a class="link-acao" href="?acao=update_produto&id=<?= $idP ?>">Atualizar</a>
                            <a class="link-acao" href="?acao=delete_logico_produto&id=<?= $idP ?>">Desativar</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <h2>READ — Clientes Cadastrados (via <code>ClienteDAO</code>)</h2>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Nome</th>
                <th>CPF/CNPJ</th>
                <th>E-mail</th>
                <th>Telefone</th>
                <th>Endereço</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($clientesCadastrados)): ?>
                <tr><td colspan="6">Nenhum cliente encontrado.</td></tr>
            <?php else: ?>
                <?php foreach ($clientesCadastrados as $c): ?>
                    <tr>
                        <td><?= (int) $c->getId() ?></td>
                        <td><?= htmlspecialchars($c->getNome(), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($c->getCpfCnpj(), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($c->getEmail(), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($c->getTelefone(), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($c->getEndereco(), ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>