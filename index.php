<?php
require_once __DIR__ . '/../config/config.php';
if (!isset($_SESSION['usuario'])) { header('Location: ../login.php'); exit; }
if (strtolower($_SESSION['usuario']['email'] ?? '') === 'admin@safeflow.com.br' && ($_SESSION['usuario']['perfil'] ?? '') === 'Administrador') { header('Location: admin.php'); exit; }
header('Location: chat.php'); exit;