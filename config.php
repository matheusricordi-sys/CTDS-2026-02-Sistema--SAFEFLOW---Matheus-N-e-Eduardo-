
<?php

$host = 'sql104.infinityfree.com';
$db   = 'if0_43344822_safeflow';
$user = 'if0_43344822';
$pass = 'ISABELLEM';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    die('Erro ao conectar ao banco de dados.');
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

function safeflowEndSession(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function safeflowCurrentUser(PDO $pdo): ?array
{
    $userId = (int)($_SESSION['usuario']['id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT id, nome, email, perfil, status, phone, avatar
         FROM usuarios
         WHERE id = ? AND status = 'Ativo'
         LIMIT 1"
    );
    $stmt->execute([$userId]);
    $usuario = $stmt->fetch();

    if (!$usuario) {
        safeflowEndSession();
        return null;
    }

    $_SESSION['usuario'] = $usuario;
    return $usuario;
}

function safeflowRequireLogin(PDO $pdo, string $loginPath = 'login.php'): array
{
    $usuario = safeflowCurrentUser($pdo);
    if (!$usuario) {
        header('Location: ' . $loginPath);
        exit;
    }

    return $usuario;
}

function safeflowRequireAdmin(PDO $pdo, string $loginPath = '../login.php'): array
{
    $usuario = safeflowRequireLogin($pdo, $loginPath);
    if (
        strtolower($usuario['email']) !== 'admin@safeflow.com.br'
        || $usuario['perfil'] !== 'Administrador'
    ) {
        http_response_code(403);
        exit('Acesso restrito ao administrador.');
    }

    return $usuario;
}

function safeflowPrivateDocumentDirectory(int $userId): string
{
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__);
    return dirname($documentRoot) . DIRECTORY_SEPARATOR
        . 'safeflow_private_documents' . DIRECTORY_SEPARATOR . $userId;
}
