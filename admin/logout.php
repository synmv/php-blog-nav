<?php
require_once __DIR__ . '/../includes/functions.php';
// 防 CSRF 强制登出：POST 或带 token 的 GET 链接均可，无有效 token 不销毁会话
$t = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token']
    : (is_string($_GET['csrf_token'] ?? null) ? $_GET['csrf_token'] : null);
if (!csrf_check($t)) {
    redirect(admin_url());
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
redirect(admin_url('login.php'));
