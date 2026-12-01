<?php

require_once __DIR__ . '/config/config.php';
$usuarioAutenticado = safeflowRequireLogin($pdo);
$userId = (int)$usuarioAutenticado['id'];
$documentoId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT arquivo, tipo
     FROM documentos
     WHERE id = ? AND user_id = ?
     LIMIT 1"
);
$stmt->execute([$documentoId, $userId]);
$documento = $stmt->fetch();

if (!$documento) {
    http_response_code(404);
    exit('Documento nao encontrado.');
}

$nome = basename($documento['arquivo']);
$caminho = safeflowPrivateDocumentDirectory($userId) . DIRECTORY_SEPARATOR . $nome;

if (!is_file($caminho)) {
    http_response_code(404);
    exit('Documento nao encontrado.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($caminho) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($caminho));
header('Content-Disposition: attachment; filename="documento-' . $documentoId . '"');
header('X-Content-Type-Options: nosniff');
readfile($caminho);
