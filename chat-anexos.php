<?php
function chatGarantirTabelaAnexos(PDO $pdo)
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS mensagens_admin_anexos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        mensagem_id INT NOT NULL,
        nome_original VARCHAR(255) NOT NULL,
        nome_arquivo VARCHAR(100) NOT NULL UNIQUE,
        mime VARCHAR(100) NOT NULL,
        tamanho INT UNSIGNED NOT NULL,
        criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_anexos_mensagem (mensagem_id),
        CONSTRAINT fk_anexos_mensagem FOREIGN KEY (mensagem_id) REFERENCES mensagens_admin(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function chatReceberAnexo(array $arquivos)
{
    $selecionados = [];
    foreach (['anexo', 'foto'] as $campo) {
        if (isset($arquivos[$campo]) && ($arquivos[$campo]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $selecionados[] = $arquivos[$campo];
        }
    }
    if (count($selecionados) > 1) {
        throw new RuntimeException('Escolha um arquivo ou uma foto por mensagem.');
    }
    if (!$selecionados) return null;

    $arquivo = $selecionados[0];
    if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('O envio do arquivo falhou. Tente novamente.');
    }
    if (($arquivo['size'] ?? 0) < 1 || $arquivo['size'] > 8 * 1024 * 1024) {
        throw new RuntimeException('O arquivo deve ter no maximo 8 MB.');
    }
    if (!is_uploaded_file($arquivo['tmp_name'] ?? '')) {
        throw new RuntimeException('Arquivo enviado invalido.');
    }
    if (!class_exists('finfo')) {
        throw new RuntimeException('A validacao de arquivos nao esta disponivel no servidor.');
    }

    $tiposPermitidos = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'application/csv' => 'csv',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx'
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($arquivo['tmp_name']);
    if (!isset($tiposPermitidos[$mime])) {
        throw new RuntimeException('Tipo de arquivo nao permitido. Envie uma imagem, PDF ou documento Office.');
    }

    $nomeOriginal = str_replace('\\', '/', (string)($arquivo['name'] ?? 'arquivo'));
    $nomeOriginal = basename($nomeOriginal);
    $nomeOriginal = preg_replace('/[\x00-\x1F\x7F]/', '', $nomeOriginal);
    $nomeOriginal = mb_substr($nomeOriginal ?: 'arquivo', 0, 240);

    return [
        'tmp_name' => $arquivo['tmp_name'],
        'nome_original' => $nomeOriginal,
        'mime' => $mime,
        'extensao' => $tiposPermitidos[$mime],
        'tamanho' => (int)$arquivo['size']
    ];
}

function chatSalvarAnexo(PDO $pdo, int $mensagemId, array $anexo)
{
    $pasta = __DIR__ . '/../uploads/chat';
    if (!is_dir($pasta) && !mkdir($pasta, 0755, true) && !is_dir($pasta)) {
        throw new RuntimeException('Nao foi possivel preparar o armazenamento de arquivos.');
    }
    $nomeArquivo = bin2hex(random_bytes(24)) . '.' . $anexo['extensao'];
    $destino = $pasta . '/' . $nomeArquivo;
    if (!move_uploaded_file($anexo['tmp_name'], $destino)) {
        throw new RuntimeException('Nao foi possivel salvar o arquivo enviado.');
    }

    try {
        $q = $pdo->prepare('INSERT INTO mensagens_admin_anexos (mensagem_id,nome_original,nome_arquivo,mime,tamanho) VALUES (?,?,?,?,?)');
        $q->execute([$mensagemId, $anexo['nome_original'], $nomeArquivo, $anexo['mime'], $anexo['tamanho']]);
    } catch (Throwable $e) {
        @unlink($destino);
        throw $e;
    }
}

function chatBuscarAnexos(PDO $pdo, array $mensagens)
{
    $ids = array_map('intval', array_column($mensagens, 'id'));
    if (!$ids) return [];
    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $q = $pdo->prepare("SELECT id,mensagem_id,nome_original,mime,tamanho FROM mensagens_admin_anexos WHERE mensagem_id IN ($marcadores) ORDER BY id");
    $q->execute($ids);
    $porMensagem = [];
    foreach ($q->fetchAll() as $anexo) $porMensagem[(int)$anexo['mensagem_id']][] = $anexo;
    return $porMensagem;
}

function chatArquivosDaEmpresa(PDO $pdo, int $usuarioId)
{
    $q = $pdo->prepare('SELECT a.nome_arquivo FROM mensagens_admin_anexos a JOIN mensagens_admin m ON m.id=a.mensagem_id WHERE m.usuario_id=?');
    $q->execute([$usuarioId]);
    return $q->fetchAll(PDO::FETCH_COLUMN);
}

function chatRemoverArquivos(array $nomes)
{
    $pasta = __DIR__ . '/../uploads/chat/';
    foreach ($nomes as $nome) {
        $nome = basename((string)$nome);
        $caminho = $pasta . $nome;
        if (is_file($caminho)) @unlink($caminho);
    }
}

function chatHtmlAnexos(array $anexos)
{
    $html = '';
    foreach ($anexos as $anexo) {
        $url = 'baixar-anexo.php?id=' . (int)$anexo['id'];
        $nome = htmlspecialchars($anexo['nome_original'], ENT_QUOTES, 'UTF-8');
        if (strpos($anexo['mime'], 'image/') === 0) {
            $html .= '<a class="chat-attachment-image" href="' . $url . '" target="_blank" rel="noopener"><img src="' . $url . '" alt="Anexo: ' . $nome . '"></a>';
        }
        $tamanho = $anexo['tamanho'] >= 1048576
            ? number_format($anexo['tamanho'] / 1048576, 1, ',', '.') . ' MB'
            : max(1, (int)ceil($anexo['tamanho'] / 1024)) . ' KB';
        $html .= '<a class="chat-attachment-link" href="' . $url . '">📎 ' . $nome . ' <small>' . $tamanho . '</small></a>';
    }
    return $html;
}
