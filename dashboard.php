<?php

$titulo = 'Dashboard';
require 'includes/header.php';
$userId = (int)$usuarioAutenticado['id'];

$st = $pdo->prepare("SELECT COUNT(*) n FROM funcionarios WHERE user_id = ? AND status = 'Ativo'");
$st->execute([$userId]);
$func = $st->fetch()['n'];
$st = $pdo->prepare("SELECT COUNT(*) n FROM epis WHERE user_id = ?");
$st->execute([$userId]);
$epi = $st->fetch()['n'];
$st = $pdo->prepare("SELECT COUNT(*) n FROM epis WHERE user_id = ? AND estoque < estoque_minimo");
$st->execute([$userId]);
$crit = $st->fetch()['n'];
$st = $pdo->prepare("SELECT COUNT(*) n FROM epis WHERE user_id = ? AND validade_ca BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)");
$st->execute([$userId]);
$venc = $st->fetch()['n'];

$st = $pdo->prepare("SELECT nome, estoque, estoque_minimo FROM epis WHERE user_id = ? AND estoque < estoque_minimo ORDER BY (estoque_minimo - estoque) DESC LIMIT 5");
$st->execute([$userId]);
$alerts = array_map(
    fn($row) => ['red', 'Estoque crítico: ' . $row['nome']],
    $st->fetchAll()
);
$st = $pdo->prepare("SELECT nome FROM epis WHERE user_id = ? AND validade_ca BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY validade_ca LIMIT 5");
$st->execute([$userId]);
foreach ($st->fetchAll() as $row) {
    if (count($alerts) >= 5) {
        break;
    }
    $alerts[] = ['amber', 'CA vencendo: ' . $row['nome']];
}
$st = $pdo->prepare("SELECT numero FROM pedidos WHERE user_id = ? AND status = 'Aguardando' ORDER BY id DESC LIMIT 5");
$st->execute([$userId]);
foreach ($st->fetchAll() as $row) {
    if (count($alerts) >= 5) {
        break;
    }
    $alerts[] = ['blue', 'Pedido aguardando aprovação: ' . $row['numero']];
}

?>

<div class="page-head">
    <div>
        <span class="eyebrow">VISÃO GERAL</span>
        <h1>Dashboard</h1>
    </div>
    <span class="muted"><?= date('d/m/Y') ?></span>
</div>

<div class="cards four">
    <div class="metric">
        <span>Funcionários Ativos</span>
        <b><?= $func ?></b>
        <em class="green">Na sua conta</em>
    </div>
    <div class="metric">
        <span>EPIs Cadastrados</span>
        <b><?= $epi ?></b>
        <em class="green">Na sua conta</em>
    </div>
    <div class="metric">
        <span>Estoque Crítico</span>
        <b><?= $crit ?></b>
        <em class="red">Abaixo do mínimo</em>
    </div>
    <div class="metric">
        <span>CA Vencendo</span>
        <b><?= $venc ?></b>
        <em class="amber">Próximos 30 dias</em>
    </div>
</div>

<div class="dashboard-grid">
    <section class="panel">
        <h2>Alertas prioritários</h2>
        <?php
        foreach ($alerts as $a):
        ?>
            <div class="alert">
                <i class="<?= $a[0] ?>"></i>
                <span><?= $a[1] ?></span>
                <small>Hoje</small>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="panel">
        <h2>EPIs por status</h2>
        <?php
        $total = max(1, $epi);
        $st = $pdo->prepare("SELECT COUNT(*) n FROM epis WHERE user_id = ? AND estoque >= estoque_minimo AND validade_ca > DATE_ADD(CURDATE(), INTERVAL 30 DAY)");
        $st->execute([$userId]);
        $regs = $st->fetch()['n'];
        $cr = $crit;
        $ven = max(0, $total - $regs - $cr);

        foreach ([
            ['Regular', $regs, 'green'],
            ['Vencendo', $ven, 'amber'],
            ['Crítico', $cr, 'red']
        ] as $b):
            $pct = round($b[1] / $total * 100);
        ?>
            <div class="bar-row">
                <div>
                    <b><?= $b[0] ?></b>
                    <span><?= $pct ?>%</span>
                </div>
                <div class="bar">
                    <i class="<?= $b[2] ?>" style="width: <?= $pct ?>%"></i>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
</div>

<section class="panel">
    <h2>Funcionários por setor</h2>
    <div class="sector-grid">
        <?php
        $st = $pdo->prepare("SELECT setor, COUNT(*) n FROM funcionarios WHERE user_id = ? GROUP BY setor");
        $st->execute([$userId]);
        $set = $st->fetchAll();
        foreach ($set as $s):
        ?>
            <div>
                <b><?= htmlspecialchars($s['setor']) ?></b>
                <strong><?= $s['n'] ?></strong>
                <div class="sector-bar">
                    <i style="height: <?= min(100, $s['n'] * 12) ?>%"></i>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php require 'includes/footer.php'; ?>