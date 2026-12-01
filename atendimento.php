<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/chat-anexos.php';
if (!isset($_SESSION['usuario'])) { header('Location: ../login.php'); exit; }
$usuarioId = (int)($_SESSION['usuario']['id'] ?? 0);
$consultaUsuario = $pdo->prepare('SELECT id, nome, email, perfil, status FROM usuarios WHERE id = ? LIMIT 1');
$consultaUsuario->execute([$usuarioId]);
$me = $consultaUsuario->fetch();
if (!$me) { unset($_SESSION['usuario']); header('Location: ../login.php'); exit; }
$adminEmail = 'admin@safeflow.com.br';
if (strtolower($me['email']) === $adminEmail && $me['perfil'] === 'Administrador') { header('Location: admin.php'); exit; }
$pdo->exec("CREATE TABLE IF NOT EXISTS mensagens_admin (id INT AUTO_INCREMENT PRIMARY KEY, usuario_id INT NOT NULL, autor ENUM('admin','empresa') NOT NULL, mensagem TEXT NOT NULL, criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_mensagens_usuario_data (usuario_id, criado_em), CONSTRAINT fk_mensagens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
chatGarantirTabelaAnexos($pdo);
if (empty($_SESSION['csrf_chat'])) $_SESSION['csrf_chat'] = bin2hex(random_bytes(32));
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_chat'], $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Solicitacao invalida.');
    }
    try {
        $anexo = chatReceberAnexo($_FILES);
        $texto = trim($_POST['mensagem'] ?? '');
        if ($texto === '' && !$anexo) $erro = 'Escreva uma mensagem ou anexe um arquivo.';
        elseif (mb_strlen($texto) > 4000) $erro = 'A mensagem pode ter no maximo 4.000 caracteres.';
        else {
            $q = $pdo->prepare("INSERT INTO mensagens_admin(usuario_id,autor,mensagem) VALUES(?,'empresa',?)");
            $q->execute([(int)$me['id'], $texto]);
            $mensagemId = (int)$pdo->lastInsertId();
            try {
                if ($anexo) chatSalvarAnexo($pdo, $mensagemId, $anexo);
            } catch (Throwable $e) {
                $pdo->prepare('DELETE FROM mensagens_admin WHERE id=?')->execute([$mensagemId]);
                throw $e;
            }
            header('Location: atendimento.php');
            exit;
        }
    } catch (RuntimeException $e) {
        $erro = $e->getMessage();
    }
}
$q = $pdo->prepare('SELECT id,autor,mensagem,criado_em FROM mensagens_admin WHERE usuario_id=? ORDER BY id');
$q->execute([(int)$me['id']]);
$conversa = $q->fetchAll();
$anexosPorMensagem = chatBuscarAnexos($pdo, $conversa);
$titulo = 'Fale com a SafeFlow';
require __DIR__ . '/layout-top.php';
function ch($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>

<style>
.central-client-compose{display:grid;grid-template-columns:1fr;gap:10px}.chat-compose-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.chat-file-button{display:inline-flex;align-items:center;gap:7px;padding:10px 13px;border:1px solid #cbd5e1;border-radius:9px;background:#f8fafc;color:#0f172a;cursor:pointer}.chat-file-button input{display:none}.chat-selected-file{color:#64748b;font-size:13px}.chat-attachment-image img{display:block;max-width:min(260px,100%);max-height:220px;margin:8px 0;border-radius:10px}.chat-attachment-link{display:inline-flex;align-items:center;gap:6px;margin:6px 8px 0 0;color:#1d4ed8;overflow-wrap:anywhere}.chat-attachment-link small{color:#64748b}
</style>
<div class="client-chat">
    <section class="panel central-client-chat">
        <span class="eyebrow">ATENDIMENTO SAFEFLOW</span>
        <h1>Converse com nossa equipe</h1>
        <p class="central-muted">Envie uma mensagem sobre sua conta, operação ou solicitação de orçamento.</p>
        <?php if ($erro): ?><div class="central-error"><?= ch($erro) ?></div><?php endif; ?>
        <div class="central-client-messages" id="chatMsgs">
            <?php if (!$conversa): ?><p class="central-muted">Ainda nao ha mensagens. Envie a primeira para iniciar.</p><?php endif; ?>
            <?php foreach ($conversa as $mensagem): ?>
                <div class="central-client-message <?= $mensagem['autor'] === 'empresa' ? 'mine' : '' ?>">
                    <?php if (trim($mensagem['mensagem']) !== ''): ?><?= nl2br(ch($mensagem['mensagem'])) ?><?php endif; ?>
                    <?= chatHtmlAnexos($anexosPorMensagem[(int)$mensagem['id']] ?? []) ?>
                    <small><?= $mensagem['autor'] === 'empresa' ? 'Voce' : 'Equipe SafeFlow' ?> · <?= ch(date('d/m/Y H:i', strtotime($mensagem['criado_em']))) ?></small>
                </div>
            <?php endforeach; ?>
        </div>
        <form class="central-client-compose" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= ch($_SESSION['csrf_chat']) ?>">
            <textarea name="mensagem" maxlength="4000" placeholder="Digite uma mensagem (ou envie apenas um anexo)..."></textarea>
            <div class="chat-compose-actions">
                <label class="chat-file-button">📎 Anexar arquivo<input type="file" name="anexo" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv"></label>
                <label class="chat-file-button">📷 Tirar foto<input type="file" name="foto" accept="image/*" capture="environment"></label>
                <span class="chat-selected-file" id="chatFileName">Nenhum arquivo selecionado (max. 8 MB)</span>
                <button class="btn btn-primary" type="submit">Enviar</button>
            </div>
        </form>
    </section>
</div>
<script>
const c=document.getElementById('chatMsgs');if(c)c.scrollTop=c.scrollHeight;
const a=document.querySelector('input[name="anexo"]'),f=document.querySelector('input[name="foto"]'),n=document.getElementById('chatFileName');
function showChatFile(input,other){if(input.files.length){other.value='';n.textContent=input.files[0].name;}else if(!other.files.length)n.textContent='Nenhum arquivo selecionado (max. 8 MB)';}
if(a)a.addEventListener('change',()=>showChatFile(a,f));if(f)f.addEventListener('change',()=>showChatFile(f,a));
</script>
<?php require __DIR__ . '/layout-bottom.php'; ?>
