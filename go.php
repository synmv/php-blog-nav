<?php
/**
 * 导航链接跳转页：统计点击次数后 302 到目标网址
 */
require_once __DIR__ . '/includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
$link = DB::fetch("SELECT url FROM nav_links WHERE id = ? AND status = 1", [$id]);

if (!$link) {
    redirect(url('nav'));
}

// 先校验协议：非法链接不计数、不跳转，避免对脏数据产生无效计数
$target = validate_url($link['url']);
if ($target === '') {
    error_log('[php-blog-nav] go.php 拦截非法链接 id=' . $id);
    redirect(url('nav'));
}

// 原子自增：InnoDB 行锁保证并发下计数不丢失（clicks = clicks + 1 是原子的）
DB::execute("UPDATE nav_links SET clicks = clicks + 1 WHERE id = ?", [$id]);

redirect($target);
