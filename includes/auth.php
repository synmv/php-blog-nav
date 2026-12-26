<?php
/**
 * 登录鉴权
 */
require_once __DIR__ . '/functions.php';

/** 是否已登录 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/** 当前登录用户 */
function current_user(): ?array
{
    if (!is_logged_in()) return null;
    static $user = null;
    if ($user === null) {
        $user = DB::fetch("SELECT id, username, nickname, email FROM users WHERE id = ?", [$_SESSION['user_id']]);
    }
    return $user;
}

/** 要求登录，否则跳转登录页 */
function require_login(): void
{
    if (!is_logged_in()) {
        redirect(admin_url('login.php'));
    }
}
