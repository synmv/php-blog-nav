<?php
/** 后台公共布局 */

function admin_header(string $title): void
{
    $user = current_user();
    $cur = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $menu = [
        'index.php'      => '📊 仪表盘',
        'posts.php'      => '📝 文章管理',
        'categories.php' => '🗂 分类管理',
        'tags.php'       => '🏷 标签管理',
        'links.php'      => '🔗 网址导航',
        'moments.php'    => '💭 说说管理',
        'pages.php'      => '📄 自定义页',
        'comments.php'   => '💬 评论管理',
        'settings.php'   => '⚙️ 站点设置',
    ];
    ?>
    <!DOCTYPE html>
    <html lang="zh-CN">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title><?= e($title) ?> - 后台管理</title>
      <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
    </head>
    <body class="admin-body">
    <div class="admin-wrap">
      <aside class="admin-sidebar">
        <div class="admin-brand">管理后台</div>
        <nav>
          <?php foreach ($menu as $file => $label): ?>
            <a href="<?= admin_url($file) ?>" class="<?= $cur === $file ? 'active' : '' ?>"><?= $label ?></a>
          <?php endforeach; ?>
        </nav>
        <div class="admin-side-bottom">
          <a href="<?= url('home') ?>" target="_blank">🌐 查看前台</a>
          <a href="<?= admin_url('logout.php', ['csrf_token' => csrf_token()]) ?>">🚪 退出登录</a>
        </div>
      </aside>
      <div class="admin-main">
        <header class="admin-topbar">
          <strong><?= e($title) ?></strong>
          <span>欢迎，<?= e($user['nickname'] ?? $user['username'] ?? '') ?></span>
        </header>
        <div class="admin-content">
    <?php
}

function admin_footer(): void
{
    $flash = flash_get();
    if ($flash): ?>
        <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
        </div>
      </div>
    </div>
    <script src="<?= e(asset_url('assets/js/main.js')) ?>"></script>
    </body>
    </html>
    <?php
}

/**
 * 后台写操作按钮：统一走 POST + CSRF 令牌
 * 只读的「编辑 / 查看」继续使用普通链接，删除与状态变更必须用本函数。
 */
function admin_action_form(string $file, string $action, int $id, string $label, string $confirm = '', string $class = ''): void
{
    $attr = $confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '';
    echo '<form method="post" action="' . e(admin_url($file, ['action' => $action, 'id' => $id])) . '" class="action-form"' . $attr . '>';
    echo '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    echo '<button type="submit" class="link-btn' . ($class !== '' ? ' ' . e($class) : '') . '">' . e($label) . '</button>';
    echo '</form>';
}
