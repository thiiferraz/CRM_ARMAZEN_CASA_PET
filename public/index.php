<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/Conexao.php';

// Proteção básica: se não estiver logado, redireciona para login.php
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$usuarioNome = (string) ($_SESSION['usuario_nome'] ?? 'Operador');
$usuarioNivel = (string) ($_SESSION['usuario_nivel'] ?? 'Operador Balcão');

$erroBanco = '';
$kpis = [
    'total_clientes' => 0,
    'total_pets' => 0,
    'vendas_hoje' => 0,
    'receita_hoje' => 0.0,
];
$vendasRecentes = [];
$vendasPorDepto = [
    'Animais' => 0.0,
    'Casa' => 0.0,
    'Comida' => 0.0,
];
$alertasOrdenados = [];

try {
    $db = Conexao::getConexao();

    // 1. KPIs principais
    $kpis['total_clientes'] = (int) $db->query('SELECT COUNT(*) FROM clientes')->fetchColumn();
    $kpis['total_pets'] = (int) $db->query('SELECT COUNT(*) FROM pets')->fetchColumn();

    $stmtHoje = $db->query("
        SELECT
            COUNT(*) AS qtd_vendas,
            COALESCE(SUM(CASE WHEN status_pagamento = 'Pago' THEN valor_total ELSE 0 END), 0) AS receita
        FROM vendas
        WHERE DATE(data_hora) = CURDATE()
          AND status_pagamento <> 'Cancelado'
    ");
    $rowHoje = $stmtHoje->fetch();
    if ($rowHoje) {
        $kpis['vendas_hoje'] = (int) $rowHoje['qtd_vendas'];
        $kpis['receita_hoje'] = (float) $rowHoje['receita'];
    }

    // 2. Tabela "Vendas Recentes" via View
    $vendasRecentes = $db->query('SELECT * FROM vw_relatorio_vendas_crm LIMIT 8')->fetchAll();

    // 3. Vendas por Departamento (Animais, Casa, Comida)
    $stmtDepto = $db->query("
        SELECT
            cat.departamento,
            COALESCE(SUM(iv.quantidade * iv.preco_unitario), 0) AS total_depto
        FROM categorias cat
        LEFT JOIN produtos pr    ON pr.id_categoria = cat.id_categoria
        LEFT JOIN itens_venda iv ON iv.id_produto = pr.id_produto
        LEFT JOIN vendas v       ON v.id_venda = iv.id_venda AND v.status_pagamento <> 'Cancelado'
        GROUP BY cat.departamento
    ");
    foreach ($stmtDepto->fetchAll() as $rowDepto) {
        $depto = (string) $rowDepto['departamento'];
        if (array_key_exists($depto, $vendasPorDepto)) {
            $vendasPorDepto[$depto] = (float) $rowDepto['total_depto'];
        }
    }

    // 4. Fila de Prioridade (SplPriorityQueue) para "Alertas Urgentes" de recompra
    $stmtAlertas = $db->query("
        SELECT *
        FROM vw_alertas_recompra
        WHERE status_alerta IN ('ATRASADO', 'URGENTE')
    ");
    $filaPrioridade = new SplPriorityQueue();
    $filaPrioridade->setExtractFlags(SplPriorityQueue::EXTR_DATA);

    foreach ($stmtAlertas->fetchAll() as $alerta) {
        $diasRestantes = (int) $alerta['dias_restantes'];
        // Quanto menor o dias_restantes (ex.: -2 ou 1), maior a prioridade na fila
        $prioridade = -$diasRestantes;
        $filaPrioridade->insert($alerta, $prioridade);
    }

    while ($filaPrioridade->valid()) {
        $alertasOrdenados[] = $filaPrioridade->extract();
    }
} catch (Throwable $e) {
    $erroBanco = 'Erro ao carregar dados do Dashboard: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Dashboard — Armazém Casa & Pet</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f4f6f9; color: #222; }
        .layout { display: flex; min-height: 100vh; }
        .sidebar { width: 220px; background: #1c2833; color: #fff; padding: 20px; box-sizing: border-box; }
        .sidebar h2 { font-size: 17px; margin-top: 0; line-height: 1.3; }
        .sidebar a { display: block; color: #d6dbdf; text-decoration: none; padding: 9px 10px; border-radius: 4px; margin-bottom: 6px; font-size: 14px; }
        .sidebar a:hover, .sidebar a.ativo { background: #2e4053; color: #fff; }
        .content { flex: 1; padding: 24px; }
        .topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 22px; }
        .kpi { background: #fff; padding: 16px; border-radius: 6px; border: 1px solid #dce2e8; }
        .kpi span { font-size: 13px; color: #555; display: block; }
        .kpi strong { font-size: 22px; margin-top: 6px; display: block; }
        .grid-main { display: grid; grid-template-columns: 2fr 1fr; gap: 18px; }
        .card { background: #fff; padding: 18px; border-radius: 6px; border: 1px solid #dce2e8; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border-bottom: 1px solid #e5e9ef; padding: 8px; text-align: left; font-size: 13px; }
        th { background: #f8f9fb; }
        .alerta-item { border-bottom: 1px solid #eceff3; padding: 10px 0; font-size: 13px; }
        .alerta-item:last-child { border-bottom: none; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 4px; font-size: 11px; font-weight: bold; }
        .ATRASADO { background: #fdecea; color: #b71c1c; }
        .URGENTE { background: #fff8e1; color: #e65100; }
        .btn-wa { display: inline-block; margin-top: 5px; font-size: 12px; color: #1b5e20; font-weight: bold; text-decoration: none; }
        .erro { background: #fdecea; color: #b71c1c; padding: 12px; border-radius: 5px; margin-bottom: 16px; }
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
        <a class="ativo" href="index.php">Dashboard</a>
        <a href="clientes.php">Clientes & Pets</a>
        <a href="produtos.php">Catálogo & Estoque</a>
        <a href="nova_venda.php">+ Nova Venda / Balcão</a>
        <a href="logout.php">Sair</a>
    </aside>

    <main class="content">
        <div class="topbar">
            <h1 style="margin: 0; font-size: 22px;">Dashboard Analítico</h1>
            <a href="nova_venda.php" style="background: #1f4e78; color: #fff; padding: 9px 14px; border-radius: 4px; text-decoration: none; font-size: 14px;">+ Nova Venda</a>
        </div>

        <?php if ($erroBanco !== ''): ?>
            <div class="erro"><?= htmlspecialchars($erroBanco, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <section class="kpis">
            <div class="kpi">
                <span>Total de Clientes</span>
                <strong><?= $kpis['total_clientes'] ?></strong>
            </div>
            <div class="kpi">
                <span>Pets Cadastrados</span>
                <strong><?= $kpis['total_pets'] ?></strong>
            </div>
            <div class="kpi">
                <span>Vendas Hoje</span>
                <strong><?= $kpis['vendas_hoje'] ?></strong>
            </div>
            <div class="kpi">
                <span>Receita do Dia (Pago)</span>
                <strong>R$ <?= number_format($kpis['receita_hoje'], 2, ',', '.') ?></strong>
            </div>
        </section>

        <div class="grid-main">
            <div>
                <div class="card">
                    <h2 style="margin-top: 0; font-size: 17px;">Vendas Recentes</h2>
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Cliente</th>
                                <th>Pet</th>
                                <th>Data/Hora</th>
                                <th>Total</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($vendasRecentes)): ?>
                                <tr><td colspan="6">Nenhuma venda registrada ainda.</td></tr>
                            <?php else: ?>
                                <?php foreach ($vendasRecentes as $v): ?>
                                    <tr>
                                        <td><?= (int) $v['id_venda'] ?></td>
                                        <td><?= htmlspecialchars((string) $v['cliente'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) $v['pet'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) $v['data_hora'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>R$ <?= number_format((float) $v['valor_total'], 2, ',', '.') ?></td>
                                        <td><?= htmlspecialchars((string) $v['status_pagamento'], ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="card">
                    <h2 style="margin-top: 0; font-size: 17px;">Vendas por Departamento</h2>
                    <table>
                        <thead>
                            <tr>
                                <th>Departamento</th>
                                <th>Total Acumulado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($vendasPorDepto as $depto => $valor): ?>
                                <tr>
                                    <td><?= htmlspecialchars($depto, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>R$ <?= number_format($valor, 2, ',', '.') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div>
                <div class="card">
                    <h2 style="margin-top: 0; font-size: 17px;">Alertas Urgentes de Recompra</h2>
                    <?php if (empty($alertasOrdenados)): ?>
                        <p style="font-size: 13px; color: #555;">Nenhum alerta urgente ou atrasado no momento.</p>
                    <?php else: ?>
                        <?php foreach ($alertasOrdenados as $a): ?>
                            <?php
                            $dias = (int) $a['dias_restantes'];
                            $statusAlerta = (string) $a['status_alerta'];
                            $foneLimpo = preg_replace('/\D/', '', (string) $a['telefone']);
                            $textoDias = $dias < 0
                                ? 'Atrasado há ' . abs($dias) . ' dia(s)'
                                : ($dias === 0 ? 'Acaba hoje' : 'Acaba em ' . $dias . ' dia(s)');
                            ?>
                            <div class="alerta-item">
                                <span class="badge <?= htmlspecialchars($statusAlerta, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($statusAlerta, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                                <strong><?= htmlspecialchars((string) $a['cliente'], ENT_QUOTES, 'UTF-8') ?></strong>
                                (Pet: <?= htmlspecialchars((string) $a['pet'], ENT_QUOTES, 'UTF-8') ?>)<br>
                                <span style="color: #444;">
                                    <?= htmlspecialchars((string) $a['produto'], ENT_QUOTES, 'UTF-8') ?> — <strong><?= $textoDias ?></strong>
                                </span><br>
                                <?php if ($foneLimpo !== ''): ?>
                                    <a class="btn-wa" target="_blank" href="https://wa.me/55<?= htmlspecialchars($foneLimpo, ENT_QUOTES, 'UTF-8') ?>">
                                        Contatar no WhatsApp
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>