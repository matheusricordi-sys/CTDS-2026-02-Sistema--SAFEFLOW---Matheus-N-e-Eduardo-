<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/chat-anexos.php';
if (!isset($_SESSION['usuario'])) {
    http_response_code(401);
    exit('Acesso negado.');
}
$usuarioId = (int)($_SESSION['usuario']['id'] ?? 0);
$emailAdmin = 'admin@safeflow.com.br';
$ehAdmin = strtolower($_SESSION['usuario']['email'] ?? '') === $emailAdmin && ($_SESSION['usuario']['perfil'] ?? '') === 'Administrador';
chatGarantirTabelaAnexos($pdo);
$anexoId = (int)($_GET['id'] ?? 0);
$q = $pdo->prepare('SELECT a.nome_original,a.nome_arquivo,a.mime,a.tamanho,m.usuario_id FROM mensagens_admin_anexos a JOIN mensagens_admin m ON m.id=a.mensagem_id WHERE a.id=? LIMIT 1');
$q->execute([$anexoId]);
$anexo = $q->fetch();
if (!$anexo || (!$ehAdmin && (int)$anexo['usuario_id'] !== $usuarioId)) {
    http_response_code(404);
    exit('Arquivo nao encontrado.');
}
$nomeArquivo = basename($anexo['nome_arquivo']);
$caminho = __DIR__ . '/../uploads/chat/' . $nomeArquivo;
if (!is_file($caminho)) {
    http_response_code(404);
    exit('Arquivo nao encontrado.');
}
$nomeOriginal = str_replace(["\r", "\n", '"'], ['', '', '_'], $anexo['nome_original']);
$disposicao = strpos($anexo['mime'], 'image/') === 0 ? 'inline' : 'attachment';
header('Content-Type: ' . $anexo['mime']);
header('Content-Length: ' . filesize($caminho));
header('Content-Disposition: ' . $disposicao . '; filename="' . addcslashes($nomeOriginal, '\\') . '"; filename*=UTF-8\'\'' . rawurlencode($nomeOriginal));
header('X-Content-Type-Options: nosniff');
readfile($caminho);
