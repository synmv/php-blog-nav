<?php
/**
 * 后台登录
 */
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) redirect(admin_url());

/** 按 IP 的登录失败限流文件（存系统临时目录，避免清 Cookie 换 Session 即绕过限流） */
function login_ip_rate_file(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return rtrim(sys_get_temp_dir(), '/\\') . '/php_blog_nav_login_' . sha1(__DIR__ . '|' . $ip) . '.json';
}
function login_ip_state(int $now): array
{
    $f = login_ip_rate_file();
    $st = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
    if (!is_array($st) || $now - (int)($st['start'] ?? $now) >= 900) {
        return ['start' => $now, 'count' => 0, 'lock_until' => 0];
    }
    return ['start' => (int)$st['start'], 'count' => (int)($st['count'] ?? 0), 'lock_until' => (int)($st['lock_until'] ?? 0)];
}
function login_ip_save(array $st): void
{
    @file_put_contents(login_ip_rate_file(), json_encode($st), LOCK_EX);
}

$error = '';
$now = time();
$ipState = login_ip_state($now);
$lockUntil = max((int)($_SESSION['login_lock_until'] ?? 0), (int)$ipState['lock_until']);

if ($lockUntil > $now) {
    $error = '尝试次数过多，请 ' . ceil(($lockUntil - $now) / 60) . ' 分钟后再试。';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = '表单校验失败，请重新提交。';
    } else {
        $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $user = DB::fetch("SELECT * FROM users WHERE username = ?", [$username]);
        if ($user && password_verify($password, $user['password'])) {
            @unlink(login_ip_rate_file());
            unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            redirect(admin_url());
        }

        // 15 分钟内失败 5 次则锁定 10 分钟；失败时延时以减缓在线爆破
        $attempts = $_SESSION['login_attempts'] ?? ['start' => $now, 'count' => 0];
        if ($now - (int)($attempts['start'] ?? $now) >= 900) {
            $attempts = ['start' => $now, 'count' => 0];
        }
        $attempts['count'] = (int)$attempts['count'] + 1;
        if ($attempts['count'] >= 5) {
            $_SESSION['login_lock_until'] = $now + 600;
            unset($_SESSION['login_attempts']);
            $error = '尝试次数过多，账号已临时锁定 10 分钟。';
        } else {
            $_SESSION['login_attempts'] = $attempts;
            $error = '用户名或密码错误';
        }
        // 同步累计 IP 维度失败次数（清 Cookie 重建 Session 也不会清零）
        $ipState['count'] = (int)$ipState['count'] + 1;
        if ($ipState['count'] >= 5) {
            $ipState = ['start' => $now, 'count' => 0, 'lock_until' => $now + 600];
            $_SESSION['login_lock_until'] = $now + 600;
            unset($_SESSION['login_attempts']);
            $error = '尝试次数过多，账号已临时锁定 10 分钟。';
        }
        login_ip_save($ipState);
        usleep(300000);
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>后台登录</title>
<link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body class="login-body">
<div class="login-box">
  <h1>管理后台登录</h1>
  <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <label>用户名</label>
    <input name="username" value="<?= e(is_string($_POST['username'] ?? null) ? $_POST['username'] : '') ?>" required autofocus>
    <label>密码</label>
    <input type="password" name="password" required>
    <button type="submit">登 录</button>
  </form>
  <p class="muted center"><a href="<?= url('home') ?>">← 返回网站首页</a></p>
</div>
</body>
</html>
