<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/chat-anexos.php';
$emailAdmin = 'admin@safeflow.com.br';
$me = $_SESSION['usuario'] ?? [];
if (strtolower($me['email'] ?? '') !== $emailAdmin || ($me['perfil'] ?? '') !== 'Administrador') {
    http_response_code(403);
    exit('Acesso restrito ao administrador.');
}
$pdo->exec("CREATE TABLE IF NOT EXISTS mensagens_admin (id INT AUTO_INCREMENT PRIMARY KEY, usuario_id INT NOT NULL, autor ENUM('admin','empresa') NOT NULL, mensagem TEXT NOT NULL, criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_mensagens_usuario_data (usuario_id, criado_em), CONSTRAINT fk_mensagens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
chatGarantirTabelaAnexos($pdo);
if (empty($_SESSION['csrf_admin'])) $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
function ah($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$erro = '';
$view = $_GET['view'] ?? 'solicitacoes';
if (!in_array($view, ['solicitacoes', 'empresas', 'chat'], true)) $view = 'solicitacoes';
$selecionada = (int)($_GET['empresa'] ?? $_POST['usuario_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_admin'], $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Solicitacao invalida.');
    }
    $acao = $_POST['acao'] ?? 'mensagem';
    if ($acao === 'editar_empresa') {
        $empresaId = (int)($_POST['empresa_id'] ?? 0);
        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $telefone = trim($_POST['phone'] ?? '');
        $selecionada = $empresaId;
        if ($nome === '' || mb_strlen($nome) > 120) $erro = 'Nome obrigatorio (maximo 120 caracteres).';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $erro = 'Informe um e-mail valido (maximo 150 caracteres).';
        elseif (mb_strlen($telefone) > 50) $erro = 'Telefone deve ter no maximo 50 caracteres.';
        else {
            $q = $pdo->prepare("SELECT id FROM usuarios WHERE id=? AND status='Ativo' AND perfil<>'Administrador' AND email<>?");
            $q->execute([$empresaId, $emailAdmin]);
            if (!$q->fetch()) $erro = 'Empresa nao encontrada ou inativa.';
            else {
                $q = $pdo->prepare('SELECT id FROM usuarios WHERE email=? AND id<>? LIMIT 1');
                $q->execute([$email, $empresaId]);
                if ($q->fetch()) $erro = 'Este e-mail ja esta sendo usado por outra conta.';
                else {
                    $q = $pdo->prepare("UPDATE usuarios SET nome=?, email=?, phone=? WHERE id=? AND status='Ativo' AND perfil<>'Administrador' AND email<>?");
                    $q->execute([$nome, $email, $telefone !== '' ? $telefone : null, $empresaId, $emailAdmin]);
                    header('Location: admin.php?view=empresas&empresa=' . $empresaId . '#empresas');
                    exit;
                }
            }
        }
    } elseif ($acao === 'excluir_empresa') {
        $empresaId = (int)($_POST['empresa_id'] ?? 0);
        $arquivosEmpresa = chatArquivosDaEmpresa($pdo, $empresaId);
        $q = $pdo->prepare("DELETE FROM usuarios WHERE id=? AND status='Ativo' AND perfil<>'Administrador' AND email<>?");
        $q->execute([$empresaId, $emailAdmin]);
        if ($q->rowCount() > 0) {
            chatRemoverArquivos($arquivosEmpresa);
            header('Location: admin.php?view=empresas#empresas');
            exit;
        }
        $erro = 'Nao foi possivel excluir a empresa. Ela pode nao estar mais ativa.';
    } else {
        $alvo = (int)($_POST['usuario_id'] ?? 0);
        $view = 'chat';
        $q = $pdo->prepare("SELECT id FROM usuarios WHERE id=? AND status='Ativo' AND perfil<>'Administrador' AND email<>?");
        $q->execute([$alvo, $emailAdmin]);
        try {
            $anexo = chatReceberAnexo($_FILES);
            $texto = trim($_POST['mensagem'] ?? '');
            if (!$q->fetch()) $erro = 'Selecione uma empresa ativa.';
            elseif ($texto === '' && !$anexo) $erro = 'Escreva uma mensagem ou anexe um arquivo.';
            elseif (mb_strlen($texto) > 4000) $erro = 'A mensagem pode ter no maximo 4.000 caracteres.';
            else {
                $q = $pdo->prepare("INSERT INTO mensagens_admin(usuario_id,autor,mensagem) VALUES(?,'admin',?)");
                $q->execute([$alvo, $texto]);
                $mensagemId = (int)$pdo->lastInsertId();
                try {
                    if ($anexo) chatSalvarAnexo($pdo, $mensagemId, $anexo);
                } catch (Throwable $e) {
                    $pdo->prepare('DELETE FROM mensagens_admin WHERE id=?')->execute([$mensagemId]);
                    throw $e;
                }
                header('Location: admin.php?view=chat&empresa=' . $alvo . '#conversa');
                exit;
            }
        } catch (RuntimeException $e) {
            $erro = $e->getMessage();
        }
        $selecionada = $alvo;
    }
}
$solicitacoes = $pdo->query('SELECT * FROM solicitacoes_orcamento ORDER BY criado_em DESC')->fetchAll();
$q = $pdo->prepare("SELECT id,nome,email,phone FROM usuarios WHERE status='Ativo' AND perfil<>'Administrador' AND email<>? ORDER BY nome");
$q->execute([$emailAdmin]);
$empresas = $q->fetchAll();
$empresaEdicao = null;
$empresaEdicaoId = (int)($_GET['editar'] ?? 0);
if (($_POST['acao'] ?? '') === 'editar_empresa' && $erro !== '') {
    $empresaEdicao = ['id' => (int)($_POST['empresa_id'] ?? 0), 'nome' => trim($_POST['nome'] ?? ''), 'email' => trim($_POST['email'] ?? ''), 'phone' => trim($_POST['phone'] ?? '')];
} elseif ($empresaEdicaoId) {
    $q = $pdo->prepare("SELECT id,nome,email,phone FROM usuarios WHERE id=? AND status='Ativo' AND perfil<>'Administrador' AND email<>?");
    $q->execute([$empresaEdicaoId, $emailAdmin]);
    $empresaEdicao = $q->fetch() ?: null;
    if (!$empresaEdicao) $erro = 'Empresa nao encontrada ou inativa.';
}
$ids = array_map('intval', array_column($empresas, 'id'));
if (!$selecionada || !in_array($selecionada, $ids, true)) $selecionada = $ids[0] ?? 0;
$empresaAtual = null;
$conversa = [];
foreach ($empresas as $empresa) if ((int)$empresa['id'] === $selecionada) $empresaAtual = $empresa;
if ($selecionada) {
$q = $pdo->prepare('SELECT id,autor,mensagem,criado_em FROM mensagens_admin WHERE usuario_id=? ORDER BY id');
    $q->execute([$selecionada]);
    $conversa = $q->fetchAll();
}
$anexosPorMensagem = chatBuscarAnexos($pdo, $conversa);
$titulo = 'Central comercial';
require __DIR__ . '/layout-top.php';
?>
<style>
.sf-admin{max-width:1250px;margin:auto;padding:28px}.sf-head{display:flex;justify-content:space-between;align-items:end;margin-bottom:22px}.sf-head h1{margin:5px 0}.sf-panel{background:#fff;border:1px solid #e2e8f0;border-radius:15px;padding:20px;margin-bottom:18px}.sf-muted{color:#64748b}.sf-panel h2{margin:0 0 14px}.sf-table-wrap{overflow:auto}table.sf-table{width:100%;border-collapse:collapse;min-width:760px}.sf-table th,.sf-table td{text-align:left;padding:11px;border-bottom:1px solid #e2e8f0;vertical-align:top}.sf-table th{font-size:11px;color:#64748b;text-transform:uppercase}.sf-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:18px 0 22px}.sf-tabs a{padding:10px 15px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#334155;text-decoration:none}.sf-tabs a.active{background:#1d4ed8;color:#fff;border-color:#1d4ed8}.sf-chat-grid{display:grid;grid-template-columns:250px 1fr;gap:18px}.sf-company-list{display:grid;gap:8px;align-content:start}.sf-company{display:block;padding:12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc}.sf-company.selected{background:#eff6ff;border-color:#2563eb}.sf-company small{display:block;color:#64748b;margin-top:4px}.sf-messages{height:390px;overflow:auto;display:flex;flex-direction:column;gap:10px;padding:12px 0}.sf-message{max-width:82%;padding:11px 14px;border-radius:13px;background:#f1f5f9;white-space:pre-wrap;overflow-wrap:anywhere}.sf-message.admin{align-self:flex-end;background:#dbeafe}.sf-message small{display:block;color:#64748b;margin-top:6px;font-size:11px}.sf-compose{display:grid;gap:10px}.sf-compose textarea{width:100%;min-height:72px;padding:12px;border:1px solid #cbd5e1;border-radius:10px}.sf-error{background:#fee2e2;color:#991b1b;border-radius:9px;padding:11px;margin-bottom:12px}.sf-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.sf-actions form{margin:0}.sf-danger{background:#dc2626;color:#fff;border:0;cursor:pointer}.sf-edit-form{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:16px 0;padding:16px;border:1px solid #cbd5e1;border-radius:12px;background:#f8fafc}.sf-edit-form h3{grid-column:1/-1;margin:0}.sf-edit-form label{display:grid;gap:6px;color:#475569;font-size:13px}.sf-edit-form input{width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:8px}.chat-compose-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.chat-file-button{display:inline-flex;align-items:center;gap:7px;padding:10px 13px;border:1px solid #cbd5e1;border-radius:9px;background:#f8fafc;color:#0f172a;cursor:pointer}.chat-file-button input{display:none}.chat-selected-file{color:#64748b;font-size:13px}.chat-attachment-image img{display:block;max-width:min(260px,100%);max-height:220px;margin:8px 0;border-radius:10px}.chat-attachment-link{display:inline-flex;align-items:center;gap:6px;margin:6px 8px 0 0;color:#1d4ed8;overflow-wrap:anywhere}.chat-attachment-link small{color:#64748b}
@media(max-width:750px){.sf-admin{padding:16px}.sf-chat-grid,.sf-edit-form{grid-template-columns:1fr}.sf-tabs{display:grid;grid-template-columns:1fr 1fr}.sf-compose{flex-direction:column}}
</style>
<div class="sf-admin">
    <div class="sf-head"><div><span class="eyebrow">AREA RESTRITA</span><h1>Central comercial</h1><span class="sf-muted">Acompanhe cada parte em uma tela separada.</span></div><span class="sf-muted"><?= date('d/m/Y') ?></span></div>
    <nav class="sf-tabs" aria-label="Secoes da central comercial">
        <a class="<?= $view === 'solicitacoes' ? 'active' : '' ?>" href="admin.php?view=solicitacoes">Solicitações</a>
        <a class="<?= $view === 'empresas' ? 'active' : '' ?>" href="admin.php?view=empresas">Empresas</a>
        <a class="<?= $view === 'chat' ? 'active' : '' ?>" href="admin.php?view=chat">Chat</a>
    </nav>
    <?php if ($view === 'solicitacoes'): ?>
    <section class="sf-panel"><h2>Solicitações de orçamento</h2>
        <?php if (!$solicitacoes): ?><p class="sf-muted">Nenhuma solicitação recebida ainda.</p><?php else: ?><div class="sf-table-wrap"><table class="sf-table"><thead><tr><th>Recebida</th><th>Contato</th><th>Empresa</th><th>Telefone</th><th>CPF/CNPJ</th><th>Interesse</th></tr></thead><tbody>
        <?php foreach ($solicitacoes as $s): ?><tr><td><?= ah(date('d/m/Y H:i', strtotime($s['criado_em']))) ?></td><td><?= ah($s['nome']) ?></td><td><?= ah($s['empresa']) ?></td><td><?= ah($s['telefone']) ?></td><td><?= ah($s['documento']) ?></td><td><?= nl2br(ah($s['interesse'])) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
    <?php elseif ($view === 'empresas'): ?>
    <section class="sf-panel" id="empresas"><h2>Empresas ativas</h2>
        <?php if ($erro): ?><div class="sf-error"><?= ah($erro) ?></div><?php endif; ?>
        <?php if ($empresaEdicao): ?><form class="sf-edit-form" method="post"><h3>Editar empresa</h3><input type="hidden" name="csrf" value="<?= ah($_SESSION['csrf_admin']) ?>"><input type="hidden" name="acao" value="editar_empresa"><input type="hidden" name="empresa_id" value="<?= (int)$empresaEdicao['id'] ?>"><label>Nome / responsavel<input type="text" name="nome" maxlength="120" value="<?= ah($empresaEdicao['nome']) ?>" required></label><label>E-mail<input type="email" name="email" maxlength="150" value="<?= ah($empresaEdicao['email']) ?>" required></label><label>Telefone<input type="text" name="phone" maxlength="50" value="<?= ah($empresaEdicao['phone'] ?? '') ?>"></label><div class="sf-actions"><button class="btn btn-primary" type="submit">Salvar alteracoes</button><a class="btn" href="admin.php?view=empresas&empresa=<?= (int)$empresaEdicao['id'] ?>#empresas">Cancelar</a></div></form><?php endif; ?>
        <?php if (!$empresas): ?><p class="sf-muted">Ainda nao ha contas de empresas ativas.</p><?php else: ?><div class="sf-table-wrap"><table class="sf-table"><thead><tr><th>Empresa / responsavel</th><th>E-mail</th><th>Telefone</th><th>Chat</th><th>Acoes</th></tr></thead><tbody>
        <?php foreach ($empresas as $empresa): ?><tr><td><?= ah($empresa['nome']) ?></td><td><?= ah($empresa['email']) ?></td><td><?= ah($empresa['phone'] ?: '-') ?></td><td><a class="btn btn-primary" href="admin.php?view=chat&empresa=<?= (int)$empresa['id'] ?>#conversa">Abrir chat</a></td><td><div class="sf-actions"><a class="btn" href="admin.php?view=empresas&editar=<?= (int)$empresa['id'] ?>&empresa=<?= (int)$empresa['id'] ?>#empresas">Editar</a><form method="post" onsubmit="return confirm('Excluir esta empresa? A conta e o historico de mensagens serao apagados permanentemente.');"><input type="hidden" name="csrf" value="<?= ah($_SESSION['csrf_admin']) ?>"><input type="hidden" name="acao" value="excluir_empresa"><input type="hidden" name="empresa_id" value="<?= (int)$empresa['id'] ?>"><button class="btn sf-danger" type="submit">Excluir</button></form></div></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
    <?php elseif ($view === 'chat'): ?>
    <section class="sf-panel" id="conversa"><h2>Chat com empresas</h2><?php if ($erro): ?><div class="sf-error"><?= ah($erro) ?></div><?php endif; ?>
        <?php if (!$empresas): ?><p class="sf-muted">Cadastre uma conta de empresa para iniciar conversas.</p><?php else: ?><div class="sf-chat-grid"><div class="sf-company-list">
            <?php foreach ($empresas as $empresa): ?><a class="sf-company <?= $selecionada === (int)$empresa['id'] ? 'selected' : '' ?>" href="admin.php?view=chat&empresa=<?= (int)$empresa['id'] ?>#conversa"><b><?= ah($empresa['nome']) ?></b><small><?= ah($empresa['email']) ?></small></a><?php endforeach; ?>
        </div><div><b><?= ah($empresaAtual['nome'] ?? '') ?></b><div class="sf-muted"><?= ah($empresaAtual['email'] ?? '') ?></div><div class="sf-messages" id="msgs">
            <?php if (!$conversa): ?><p class="sf-muted">Esta conversa ainda nao tem mensagens.</p><?php endif; ?><?php foreach ($conversa as $mensagem): ?><div class="sf-message <?= $mensagem['autor'] === 'admin' ? 'admin' : '' ?>"><?php if (trim($mensagem['mensagem']) !== ''): ?><?= nl2br(ah($mensagem['mensagem'])) ?><?php endif; ?><?= chatHtmlAnexos($anexosPorMensagem[(int)$mensagem['id']] ?? []) ?><small><?= $mensagem['autor'] === 'admin' ? 'SafeFlow' : ah($empresaAtual['nome']) ?> - <?= ah(date('d/m/Y H:i', strtotime($mensagem['criado_em']))) ?></small></div><?php endforeach; ?>
        </div><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?= ah($_SESSION['csrf_admin']) ?>"><input type="hidden" name="view" value="chat"><input type="hidden" name="usuario_id" value="<?= $selecionada ?>"><div class="sf-compose"><textarea name="mensagem" maxlength="4000" placeholder="Escreva uma mensagem ou envie apenas um anexo..."></textarea><div class="chat-compose-actions"><label class="chat-file-button">📎 Anexar arquivo<input type="file" name="anexo" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv"></label><label class="chat-file-button">📷 Tirar foto<input type="file" name="foto" accept="image/*" capture="environment"></label><span class="chat-selected-file" id="chatFileName">Nenhum arquivo selecionado (max. 8 MB)</span><button class="btn btn-primary" type="submit">Enviar</button></div></div></form></div></div><?php endif; ?>
    </section>
    <?php endif; ?>
</div>
<script>
const b=document.getElementById('msgs');if(b)b.scrollTop=b.scrollHeight;
const a=document.querySelector('input[name="anexo"]'),f=document.querySelector('input[name="foto"]'),n=document.getElementById('chatFileName');
function showChatFile(input,other){if(input&&input.files.length){other.value='';n.textContent=input.files[0].name;}else if(n)n.textContent='Nenhum arquivo selecionado (max. 8 MB)';}
if(a)a.addEventListener('change',()=>showChatFile(a,f));if(f)f.addEventListener('change',()=>showChatFile(f,a));
</script>
<?php require __DIR__ . '/layout-bottom.php'; ?>
