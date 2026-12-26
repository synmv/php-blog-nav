<?php
/**
 * 可视化安装向导
 *
 * 流程（两步）：
 *   1) 首次访问：输入主域名（站点对外访问地址）
 *   2) 提交主域名（校验通过后同页直接进入）→ 安装向导：建库 → 建表 → 写配置 → 创建管理员
 *
 * 主域名通过 Session 在两步之间传递，最终写入 config.php 与 settings 表（site_url），
 * 供后续生成绝对链接（API 地址、sitemap 等）使用。
 */
error_reporting(E_ALL);

require_once __DIR__ . '/includes/installer.php';
define('INSTALL_CONTEXT', true);   // 安装进程内不做任何自动跳转

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** HTML 转义：本页不加载 functions.php，单独提供，避免成功页调用 e() 时报未定义函数 */
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$configFile = install_config_file();
$configState = install_state();
$alreadyInstalled = ($configState === INSTALL_STATE_OK);      // 本体已装好
$configBroken = ($configState === INSTALL_STATE_INVALID);     // 配置文件损坏/不完整
$errors = [];
$done = false;

// 安装异常通过页面提示与服务器 error_log 呈现，不在页面直接回显原始 PHP 错误（防绝对路径/内部细节外泄）
ini_set('display_errors', '0');

/** 读取字符串表单字段（数组/非标量统一回退默认值，避免 trim/strlen/htmlspecialchars TypeError） */
function install_post_val(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? null;
    return is_string($v) ? $v : $default;
}
function install_csrf_token(): string
{
    if (empty($_SESSION['install_csrf']) || !is_string($_SESSION['install_csrf'])) {
        $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['install_csrf'];
}
function install_csrf_check(): bool
{
    $t = is_string($_POST['install_csrf'] ?? null) ? $_POST['install_csrf'] : '';
    return !empty($_SESSION['install_csrf']) && hash_equals($_SESSION['install_csrf'], $t);
}

// 当前步骤：未安装且尚未提交过主域名 → 主域名输入；否则 → 安装向导
$siteUrl = trim((string)($_SESSION['install_site_url'] ?? ''));

/**
 * 校验主域名：仅接受合法 http/https 地址。
 * 返回规范化后的地址（去尾斜杠）；非法返回空字符串。
 */
function install_validate_domain(string $url): string
{
    $url = trim($url);
    if ($url === '') return '';
    // 必须 http/https 且能通过 FILTER_VALIDATE_URL
    if (!preg_match('~^https?://~i', $url)) return '';
    if (filter_var($url, FILTER_VALIDATE_URL) === false) return '';
    // 仅接受纯域名（含端口），不允许路径/查询/锚点
    $parts = parse_url($url);
    if ($parts === false) return '';
    if (($parts['scheme'] ?? '') !== 'http' && ($parts['scheme'] ?? '') !== 'https') return '';
    if (empty($parts['host'])) return '';
    if (!empty($parts['path']) && $parts['path'] !== '/') return '';
    if (!empty($parts['query']) || isset($parts['fragment'])) return '';
    return rtrim($url, '/');
}

// 区分两种提交：form_action = domain_submit（主域名） | install_submit（安装）
$formAction = install_post_val('form_action');

// 主域名步骤：提交域名
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyInstalled && !$configBroken && $formAction === 'domain_submit') {
    $inputUrl = install_post_val('site_url');
    $normalized = install_validate_domain($inputUrl);
    if (!install_csrf_check()) {
        $errors[] = '表单校验失败，请刷新页面后重试。';
    } elseif ($normalized === '') {
        $errors[] = '主域名不能为空，且必须是合法的 http(s) 地址（例如 https://www.example.com）。';
    } else {
        $_SESSION['install_site_url'] = $normalized;
        $siteUrl = $normalized;
    }
}

// 已安装：锁定（不再往 $errors 里塞，模板有独立的锁定分支）
// 安装向导步骤：提交安装信息
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyInstalled && !$configBroken && $formAction === 'install_submit') {
    if (!install_csrf_check()) {
        $errors[] = '表单校验失败，请刷新页面后重试。';
    }
    // 若用户刷新/回到向导但 session 域名丢失，兜底从表单重取
    if (($postUrl = install_validate_domain(install_post_val('site_url'))) !== '') {
        $siteUrl = $postUrl;
        $_SESSION['install_site_url'] = $siteUrl;
    }

    // 主域名缺失时拒绝继续（session 丢失且表单未带回）
    if ($siteUrl === '') {
        $errors[] = '主域名缺失，请返回上一步重新填写主域名。';
    }

    $dbHost = trim(install_post_val('db_host', '127.0.0.1'));
    $dbPort = trim(install_post_val('db_port', '3306'));
    $dbName = trim(install_post_val('db_name', 'blog_nav'));
    $dbUser = trim(install_post_val('db_user', 'root'));
    $dbPass = install_post_val('db_pass');
    $adminUser = trim(install_post_val('admin_user', 'admin'));
    $adminPass = install_post_val('admin_pass');
    $adminNick = trim(install_post_val('admin_nick', '管理员'));
    $autoCreate = isset($_POST['db_autocreate']); // 是否由脚本自动创建数据库
    $dbReset    = isset($_POST['db_reset']);      // 是否清空并重建数据表（会删数据）

    if ($dbName === '' || $adminUser === '' || strlen($adminPass) < 6) {
        $errors[] = '数据库名、管理员用户名不能为空，密码至少 6 位。';
    }
    // 预检写权限：先确认 includes/ 可写，再去动数据库，避免「库建好了、配置写不进」的半成品状态
    if (!is_dir(dirname($configFile)) || !is_writable(dirname($configFile))) {
        $errors[] = 'includes 目录不可写，无法生成 includes/config.php。请把该目录权限改为 755（或 775）后重试。';
    }

    $reusedTables  = false;   // 目标库里是否已存在本程序的数据表（复用而非新建）
    $schemaChanges = [];      // 本次补建/放宽的字段

    if (!$errors) {
        try {
            $safeName = str_replace('`', '', $dbName);

            if ($autoCreate) {
                // 1a) 需要建库：连接服务器（不指定库），创建数据库后再连入库
                $pdo = new PDO(
                    "mysql:host={$dbHost};port={$dbPort};charset=utf8mb4",
                    $dbUser, $dbPass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeName}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo->exec("USE `{$safeName}`");
            } else {
                // 1b) 共享主机常见场景：数据库已由主机商创建，账号只有该库权限
                //     直接连入库，不做任何 CREATE DATABASE / USE 操作
                $pdo = new PDO(
                    "mysql:host={$dbHost};port={$dbPort};dbname={$safeName};charset=utf8mb4",
                    $dbUser, $dbPass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
            }
            // 3) 执行建表 SQL
            //    默认「可重复执行」：CREATE ... IF NOT EXISTS + INSERT IGNORE，
            //    已存在的表与示例数据自动跳过 —— 上次装到一半（1050）也能直接续上。
            //    勾选「清空并重建」时才保留 DROP TABLE，先把库清空。
            $sql = @file_get_contents(__DIR__ . '/install.sql');
            if ($sql === false || trim((string)$sql) === '') {
                throw new RuntimeException('install.sql 缺失或为空，无法创建数据表。请确认该文件已上传到项目根目录。');
            }
            // 记下这次是「新建」还是「复用已有表」，用于成功页提示
            try {
                $reusedTables = (bool)$pdo->query("SHOW TABLES LIKE 'users'")->fetch();
            } catch (Throwable $e) {
                $reusedTables = false;
            }
            foreach (install_sql_statements((string)$sql, $dbReset) as $statement) {
                $pdo->exec($statement);
            }
            // 3b) 兼容历史表结构：补建/放宽 cover、icon 字段（失败不影响安装，仅记录）
            try {
                $schemaChanges = install_upgrade_schema($pdo);
            } catch (Throwable $e) {
                error_log('[php-blog-nav] 表结构兼容处理失败: ' . $e->getMessage());
            }
            // 4) 写入主域名到 settings 表（覆盖示例数据里的空值）
            $pdo->prepare("UPDATE `settings` SET `value` = ? WHERE `key` = 'site_url'")
                ->execute([$siteUrl]);
            // 5) 创建管理员（密码哈希）
            //    放在写配置之前：config.php 是「已安装」的唯一标志，
            //    它必须最后落地，否则会出现「配置已写但管理员没建成」的死局。
            //    用 ON DUPLICATE KEY UPDATE 兼容「上次卡在写配置、这次重装」的重试。
            $stmt = $pdo->prepare(
                "INSERT INTO users (username, password, nickname, email) VALUES (?, ?, ?, '')
                 ON DUPLICATE KEY UPDATE password = VALUES(password), nickname = VALUES(nickname)"
            );
            $stmt->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT), $adminNick]);
            // 6) 写入 config.php（含主域名）
            //    先写临时文件再 rename：避免「写了一半」的配置被前台读到；
            //    写完必须校验，写入失败却报成功会让前台永远跳回安装页（伪循环）。
            $config = "<?php\n// 由安装向导生成于 " . date('Y-m-d H:i:s') . "\nreturn "
                . var_export([
                    'host' => $dbHost, 'port' => $dbPort, 'name' => $safeName,
                    'user' => $dbUser, 'pass' => $dbPass, 'prefix' => '',
                    'site_url' => $siteUrl,
                ], true) . ";\n";
            $tmpFile = $configFile . '.tmp';
            if (@file_put_contents($tmpFile, $config, LOCK_EX) === false) {
                throw new RuntimeException('无法写入 includes/config.php，' .
                    '请将 includes 目录权限调整为 755（或 775）后重试。');
            }
            if (!@rename($tmpFile, $configFile)) {
                @unlink($tmpFile);
                throw new RuntimeException('无法生成 includes/config.php，请检查 includes 目录权限。');
            }
            if (!is_file($configFile) || (int)@filesize($configFile) < 20) {
                throw new RuntimeException('includes/config.php 写入不完整，请重试。');
            }
            // 部分主机开启了 OPcache：新写入的配置必须让缓存失效，否则回到首页仍按「未安装」处理
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($configFile, true);
            }
            // 清理安装态 session
            unset($_SESSION['install_site_url']);
            $done = true;
        } catch (Throwable $e) {
            error_log('[php-blog-nav] 安装失败: ' . $e->getMessage());
            // 自有 RuntimeException 的提示语为代码内固定文案可安全展示；PDO 原始异常不回显（防库名/主机/路径外泄）
            $ownSafeMsg = ($e instanceof RuntimeException && (string)$e->getCode() === '0') ? $e->getMessage() : '';
            $errors[] = '安装失败：' . ($ownSafeMsg !== '' ? $ownSafeMsg : '数据库或文件操作异常，请核对连接信息与目录权限后重试（详见服务器错误日志）。');
            // 针对常见权限错误给出可操作的修复建议
            if (strpos($e->getMessage(), '1044') !== false) {
                $errors[] = '提示：数据库访问被拒绝（错误码 1044）。请确认填写的「数据库名」是主机商分配给你的库，'
                    . '并确保该数据库账号拥有对该库的读写权限；共享主机下请勿勾选「自动创建数据库」。';
            } elseif (strpos($e->getMessage(), '1045') !== false) {
                $errors[] = '提示：数据库账号或密码错误（错误码 1045），请核对用户名与密码。';
            } elseif (strpos($e->getMessage(), '42S01') !== false || strpos($e->getMessage(), '1050') !== false) {
                $errors[] = '提示：该数据库里已经存在同名的表（错误码 1050），说明这个库之前装过本程序。'
                    . '① 如果是上次安装中断留下的残留：直接再点一次「开始安装」即可，向导会跳过已存在的表并保留原有数据；'
                    . '② 如果确认要彻底重来：勾选「清空并重建数据表」后再提交。';
            } elseif (stripos($e->getMessage(), 'already exists') !== false) {
                $errors[] = '提示：目标对象已存在。若要沿用现有数据，请直接重新提交；若要彻底重来，请勾选「清空并重建数据表」。';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装向导 - 博客与网址导航</title>
<style>
  body{font:15px/1.8 -apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft YaHei",sans-serif;background:#f7f5ee;color:#2b2a25;margin:0;padding:40px 16px}
  .box{max-width:640px;margin:auto;background:#fffdf7;border:1px solid #d8d2c3;border-top:4px solid #b07d28;border-radius:4px;padding:32px;box-shadow:0 2px 14px rgba(60,58,45,.08)}
  h1{margin:0 0 6px;font-size:24px;font-family:"Songti SC","STSong",serif;color:#3d6647}
  .sub{color:#5c5a50;margin-bottom:24px}
  h3{font-family:"Songti SC","STSong",serif;color:#3d6647;margin-top:24px}
  label{display:block;margin:14px 0 6px;font-weight:600;font-size:14px}
  input{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #d8d2c3;border-radius:3px;font:inherit;background:#fffdf7;color:#2b2a25}
  .row{display:flex;gap:12px}.row>div{flex:1}
  button{margin-top:24px;width:100%;padding:12px;border:1px solid #3d6647;border-radius:3px;background:#3d6647;color:#fff;font:inherit;font-weight:600;cursor:pointer}
  button:hover{background:#2f5138}
  .err{background:#f6e6e3;color:#9c4a43;border-left:3px solid #9c4a43;padding:12px;border-radius:3px;margin-bottom:16px}
  .ok{background:#e8eee3;color:#3d6647;border-left:3px solid #3d6647;padding:16px;border-radius:3px}
  code{background:#eef2e8;padding:2px 6px;border-radius:3px}
  a{color:#3d6647}
  .step-hint{display:inline-block;background:#eef2e8;color:#3d6647;padding:2px 10px;border-radius:20px;font-size:12px;margin-bottom:12px}
  .domain-summary{background:#eef2e8;padding:10px 12px;border-radius:3px;margin:14px 0;font-size:13px;color:#3d6647}
  .domain-summary code{font-weight:600}
</style>
</head>
<body>
<div class="box">
  <h1>博客 + 网址导航 · 安装向导</h1>

  <?php if ($done): ?>
    <div class="ok">
      <strong>✅ 安装完成！</strong>
      <p>配置文件 <code>includes/config.php</code> 已生成，数据表与示例内容已写入。</p>
      <p>主域名已设置为 <code><?= e($siteUrl) ?></code>。</p>
      <?php if ($reusedTables): ?>
        <p style="color:#8a6d3b">库中原有数据表：本次以「复用」方式完成，已存在的表与数据未被清空，管理员账号已按本次填写更新。</p>
      <?php endif; ?>
      <?php if ($schemaChanges): ?>
        <p style="color:#8a6d3b">表结构兼容处理：<?= e(implode('；', $schemaChanges)) ?>。</p>
      <?php endif; ?>
      <p>现在访问主域名会直接进入网站首页，<strong>不会再跳回安装向导</strong>。</p>
      <p>请立即删除根目录下的 <code>install.php</code> 与 <code>install.sql</code> 以保证安全。</p>
      <p><a href="<?= e(install_home_url()) ?>">→ 访问网站首页</a>　<a href="<?= e(install_root_path()) ?>/admin/login.php">→ 进入后台管理</a></p>
    </div>
  <?php elseif ($alreadyInstalled): ?>
    <div class="err">检测到 <code>includes/config.php</code> 已存在，安装向导已锁定。如需重装，请先做好数据备份并手动移除配置文件。</div>
    <p><a href="<?= e(install_home_url()) ?>">→ 返回网站首页</a>　<a href="<?= e(install_root_path()) ?>/admin/login.php">→ 进入后台管理</a></p>
    <p style="color:#5c5a50;font-size:13px">提示：安装向导已不再影响前台访问，若首页出现白屏或 500，请检查数据库连接而不是重装。</p>
  <?php elseif ($configBroken): ?>
    <!-- 配置文件损坏：不覆盖、不清库，给出明确的人工处理路径，避免反复安装造成数据混乱 -->
    <div class="err">
      <div><strong>检测到 includes/config.php 存在但内容不完整或格式错误。</strong></div>
      <div>这种情况通常是上传中断、磁盘写满或手工编辑出错造成的。安装向导不会自动覆盖它，以免误删正在使用的数据库配置。</div>
    </div>
    <p>处理方式：</p>
    <ol style="color:#5c5a50;font-size:14px">
      <li>下载并检查 <code>includes/config.php</code>，确认它是一个完整的 <code>return [ ... ];</code> 数组；</li>
      <li>若确认可以重装，先备份数据库，再删除该文件；</li>
      <li>删除后刷新本页即可重新进入安装流程。</li>
    </ol>
    <p><a href="<?= e(install_root_path()) ?>/install.php">→ 重新检测安装状态</a></p>
  <?php elseif ($siteUrl === ''): ?>
    <!-- 步骤一：主域名输入 -->
    <p class="sub">首次使用，请先填写本站对外访问的主域名。</p>
    <span class="step-hint">第 1 步 · 主域名</span>
    <?php if ($errors): ?>
      <div class="err"><?php foreach ($errors as $err) echo '<div>' . htmlspecialchars($err) . '</div>'; ?></div>
    <?php endif; ?>
    <form method="post">
      <input type="hidden" name="form_action" value="domain_submit">
      <input type="hidden" name="install_csrf" value="<?= e(install_csrf_token()) ?>">
      <label>主域名（站点对外访问地址）</label>
      <input name="site_url" value="<?= e(install_post_val('site_url')) ?>" placeholder="https://www.example.com" autofocus>
      <p style="color:#5c5a50;font-size:13px;margin:8px 0 0">必须是合法的 http(s) 地址，例如 <code>https://blog.example.com</code>，用于生成绝对链接与 API 地址。</p>
      <button type="submit">下一步：进入安装向导</button>
    </form>
  <?php else: ?>
    <!-- 步骤二：安装向导 -->
    <p class="sub">填写数据库信息和管理员账号，一键完成初始化。</p>
    <span class="step-hint">第 2 步 · 安装向导</span>
    <div class="domain-summary">主域名：<code><?= e($siteUrl) ?></code></div>
    <?php if ($errors): ?>
      <div class="err"><?php foreach ($errors as $err) echo '<div>' . htmlspecialchars($err) . '</div>'; ?></div>
    <?php endif; ?>
    <form method="post">
      <input type="hidden" name="form_action" value="install_submit">
      <input type="hidden" name="install_csrf" value="<?= e(install_csrf_token()) ?>">
      <input type="hidden" name="site_url" value="<?= e($siteUrl) ?>">
      <h3>数据库配置</h3>
      <div class="row">
        <div><label>主机地址</label><input name="db_host" value="<?= htmlspecialchars(install_post_val('db_host', '127.0.0.1')) ?>"></div>
        <div><label>端口</label><input name="db_port" value="<?= htmlspecialchars(install_post_val('db_port', '3306')) ?>"></div>
      </div>
      <label>数据库名</label>
      <input name="db_name" value="<?= htmlspecialchars(install_post_val('db_name', 'blog_nav')) ?>">
      <div class="row">
        <div><label>数据库用户</label><input name="db_user" value="<?= htmlspecialchars(install_post_val('db_user', 'root')) ?>"></div>
        <div><label>数据库密码</label><input type="password" name="db_pass" value=""></div>
      </div>
      <label style="display:flex;align-items:center;gap:8px;font-weight:400;cursor:pointer">
        <input type="checkbox" name="db_autocreate" value="1" style="width:auto" <?= isset($_POST['db_autocreate']) ? 'checked' : '' ?>>
        <span>数据库不存在，由安装向导自动创建（需要账号有建库权限）</span>
      </label>
      <p style="color:#5c5a50;font-size:13px;margin:8px 0 0">共享主机（虚拟主机）通常已由主机商创建好固定的库，请<strong>不要勾选</strong>，直接填写主机商提供的库名即可。</p>
      <label style="display:flex;align-items:center;gap:8px;font-weight:400;cursor:pointer">
        <input type="checkbox" name="db_reset" value="1" style="width:auto" <?= isset($_POST['db_reset']) ? 'checked' : '' ?>>
        <span style="color:#9c4a43">清空并重建数据表（<strong>会删除</strong>该库中本程序的文章、评论、导航链接）</span>
      </label>
      <p style="color:#5c5a50;font-size:13px;margin:8px 0 0">
        <strong>不勾选</strong>时向导可安全重复执行：库里已存在的表与示例数据会自动跳过，
        上次装到一半（例如报 <code>1050 Table already exists</code>）直接再点一次即可续上，不会丢数据。
      </p>
      <h3>管理员账号</h3>
      <div class="row">
        <div><label>用户名</label><input name="admin_user" value="<?= htmlspecialchars(install_post_val('admin_user', 'admin')) ?>"></div>
        <div><label>昵称</label><input name="admin_nick" value="<?= htmlspecialchars(install_post_val('admin_nick', '管理员')) ?>"></div>
      </div>
      <label>密码（至少 6 位）</label>
      <input type="password" name="admin_pass">
      <button type="submit">开始安装</button>
    </form>
  <?php endif; ?>
</div>
</body>
</html>
