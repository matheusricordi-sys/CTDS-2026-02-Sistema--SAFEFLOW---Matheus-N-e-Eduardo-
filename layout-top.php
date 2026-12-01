<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SafeFlow | <?= htmlspecialchars($titulo ?? 'Central', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="../css/style.css?v=2">
    <link rel="stylesheet" href="central.css?v=2">
</head>
<body>
    <aside class="sidebar">
        <a class="brand" href="../dashboard.php"><span>🛡</span> SafeFlow</a>
        <nav>
            <a href="/central/atendimento.php">✉ <span>Conversas</span></a>
            <?php if (($_SESSION['usuario']['perfil'] ?? '') === 'Administrador'): ?>
                <a href="admin.php">▣ <span>Central comercial</span></a>
            <?php endif; ?>
        </nav>
        <a href="../editar.php" class="sidebar-user">
            <div class="avatar">SF</div>
            <div><b><?= htmlspecialchars($_SESSION['usuario']['nome'] ?? 'Usuário', ENT_QUOTES, 'UTF-8') ?></b><small><?= htmlspecialchars($_SESSION['usuario']['perfil'] ?? '', ENT_QUOTES, 'UTF-8') ?></small></div>
        </a>
        <a class="logout" href="../logout.php">↪ Sair</a>
    </aside>
    <main class="main">