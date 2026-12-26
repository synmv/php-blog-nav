<?php
/**
 * 安装状态检测与引导跳转
 *
 * 本文件是「最早期的依赖」：不引用 functions.php、不连数据库，
 * 因此可以在任何入口（前台 / 后台 / api / go）的最前面安全执行。
 *
 * 判定规则（唯一依据）
 *   includes/config.php 存在、可解析、且包含 host/name/user 三个必需字段 → 已安装
 *
 * 为什么要这样判定
 *   1) 只有配置文件就绪才算装好——安装向导的最后一步就是写这个文件，
 *      写成功即代表数据表、管理员、settings 都已就绪；
 *   2) 已安装后即使数据库连不上也绝不再跳安装向导——
 *      这是避免「首页 ⇄ 安装页」重定向死循环的关键：跳与不跳只看文件，不看数据库。
 *
 * 跳转使用 302（不是 301），避免浏览器把「去安装」永久缓存，
 * 导致装好之后仍然被缓存强制送回安装页。
 */

const INSTALL_STATE_MISSING = 'missing';   // config.php 不存在
const INSTALL_STATE_INVALID = 'invalid';   // 文件存在但内容损坏/不完整
const INSTALL_STATE_OK      = 'ok';        // 已安装

/** 配置文件绝对路径 */
function install_config_file(): string
{
    return dirname(__DIR__) . '/includes/config.php';
}

/**
 * 项目根相对 Web 根的路径，例如 ''（根目录部署）或 '/php-blog-nav'（子目录部署）。
 * 与 functions.php 的 base_url() 同源实现，但不能依赖它（guard 跑得更早）。
 */
function install_root_path(): string
{
    static $base = null;
    if ($base !== null) return $base;
    $base = '';

    $docRoot  = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $projRoot = realpath(dirname(__DIR__));

    if ($docRoot !== false && $projRoot !== false) {
        $docRoot  = rtrim(str_replace('\\', '/', $docRoot), '/');
        $projRoot = str_replace('\\', '/', $projRoot);
        // 必须落在 DOCUMENT_ROOT 之内（边界要判断，否则 /var/www 会误匹配 /var/www2）
        if ($docRoot !== '' && ($projRoot === $docRoot || str_starts_with($projRoot, $docRoot . '/'))) {
            $base = rtrim(substr($projRoot, strlen($docRoot)), '/');
            return $base;
        }
    }

    // 回退：按入口脚本推断，去掉末级 /includes 或 /admin 目录
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    if (substr($dir, -9) === '/includes') $dir = substr($dir, 0, -9);
    if (substr($dir, -6) === '/admin')    $dir = substr($dir, 0, -6);
    $base = rtrim($dir === '/' ? '' : $dir, '/');
    return $base;
}

/** 安装向导地址（自动适配根目录/子目录部署） */
function install_url(): string
{
    return install_root_path() . '/install.php';
}

/** 站点首页地址（自动适配根目录/子目录部署） */
function install_home_url(): string
{
    return install_root_path() . '/index.php';
}

/**
 * 读取配置数组（一次请求只 include 一次，结果静态缓存）。
 * 未安装、文件被截断或内容不是数组时返回 null。
 */
function install_config(): ?array
{
    static $loaded = false;
    static $cfg = null;
    if ($loaded) return $cfg;
    $loaded = true;

    $file = install_config_file();
    // 空文件/被截断的写入（磁盘满、上传中断）直接判为无效，不必尝试 include
    if (!is_file($file) || (int)@filesize($file) < 20) {
        return $cfg = null;
    }

    $data = @include $file;
    return $cfg = is_array($data) ? $data : null;
}

/**
 * 安装状态。结果静态缓存，配置文件只在一次请求里被解析一次。
 */
function install_state(): string
{
    static $state = null;
    if ($state !== null) return $state;

    if (!is_file(install_config_file())) {
        return $state = INSTALL_STATE_MISSING;
    }

    $cfg = install_config();
    if ($cfg === null || empty($cfg['host']) || empty($cfg['name']) || !isset($cfg['user'])) {
        return $state = INSTALL_STATE_INVALID;
    }
    return $state = INSTALL_STATE_OK;
}

/** 是否已安装（供模板/后台复用） */
function install_is_installed(): bool
{
    return install_state() === INSTALL_STATE_OK;
}

/**
 * 未安装则跳转安装向导；已安装则立即返回，后续代码照常执行。
 * 任何入口只要在加载数据库层之前调用它，就不会再出现「白屏 500」。
 */
function require_installed(): void
{
    if (install_state() === INSTALL_STATE_OK) return;

    // 命令行（cron/脚本）不做 HTTP 跳转
    if (PHP_SAPI === 'cli') return;
    if (defined('INSTALL_CONTEXT')) return;   // 安装脚本自身的上下文

    $installerFile = dirname(__DIR__) . '/install.php';
    $url           = install_url();

    // 安装脚本被误删：不能跳（会 404 或循环），直接给出可操作的提示
    if (!is_file($installerFile)) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><meta charset="UTF-8"><title>站点尚未安装</title>'
            . '<div style="font:16px/1.9 system-ui,sans-serif;padding:48px;max-width:720px;margin:auto">'
            . '<h2>站点尚未安装</h2>'
            . '<p>未找到 <code>includes/config.php</code>，且安装脚本 <code>install.php</code> 不存在。</p>'
            . '<p>请上传 <code>install.php</code> 与 <code>install.sql</code> 后重新访问，'
            . '或手动将 <code>includes/config.example.php</code> 复制为 <code>includes/config.php</code> 并填写数据库信息。</p>'
            . '</div>';
        exit;
    }

    // 站外 API：返回 JSON，避免把 302 当成成功响应
    if (defined('API_REQUEST')) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'          => false,
            'error'       => '站点尚未安装，请先访问 ' . $url . ' 完成安装。',
            'install_url' => $url,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // 302 临时跳转 + 禁缓存，避免浏览器把跳转结果固化
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Location: ' . $url, true, 302);
    exit;
}

/* ───────────────────────── 建表 SQL 处理（安装向导专用） ───────────────────────── */

/**
 * 把 install.sql 拆成一条条可执行的语句。
 *
 * 背景：早期版本直接原样执行 install.sql，而文件里带 `DROP TABLE`，
 * 于是「重装 = 清库」；后来为了保留数据把 DROP 去掉，结果变成
 * 「重装 = 1050 Table already exists」——两头都不对。
 *
 * 现在按两种模式处理，默认**可重复执行且不动数据**：
 *   $reset = false（默认）：去掉 DROP；CREATE 加 IF NOT EXISTS；INSERT 加 IGNORE
 *                           —— 已存在的表/示例数据自动跳过，上次装到一半也能续上
 *   $reset = true          ：保留 DROP TABLE，先清空再重建（由调用方二次确认）
 *
 * @return string[] 可直接 $pdo->exec() 的语句数组
 */
function install_sql_statements(string $sql, bool $reset = false): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);   // 去注释行

    // CREATE 一律加 IF NOT EXISTS：即使 DROP 因权限失败也不会撞 1050
    $sql = preg_replace('/^(\s*)CREATE TABLE\s+(?!IF NOT EXISTS)/mi', '$1CREATE TABLE IF NOT EXISTS ', $sql);

    if ($reset) {
        // 重建模式：保留 DROP TABLE IF EXISTS
    } else {
        // 复用模式：保留已有表与数据
        $sql = preg_replace('/^\s*DROP TABLE IF EXISTS.*$/m', '', $sql);
        $sql = preg_replace('/^(\s*)INSERT INTO\s+/mi', '$1INSERT IGNORE INTO ', $sql);
    }

    $out = [];
    foreach (explode(';', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement !== '') $out[] = $statement;
    }
    return $out;
}

/**
 * 兼容旧表结构：把历史版本缺的/短的字段补齐。
 * 只做「加列 / 放宽长度」两类安全操作，绝不删列、不改类型、不动数据。
 * 返回已执行的变更说明；失败时抛异常由调用方决定是否忽略。
 *
 * @return string[]
 */
function install_upgrade_schema(PDO $pdo): array
{
    $columns = [
        ['posts',     'cover', "VARCHAR(500) DEFAULT NULL COMMENT '封面图：外链或 uploads/ 路径'"],
        ['nav_links', 'icon',  "VARCHAR(500) DEFAULT NULL COMMENT '站点图标：favicon 地址或 emoji'"],
    ];

    $applied = [];
    foreach ($columns as [$table, $column, $definition]) {
        $row = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column))->fetch();
        if ($row === false) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            $applied[] = "补建字段 `{$table}.{$column}`";
            continue;
        }
        // 旧版 icon 只有 VARCHAR(10)，放不下 favicon 地址
        $length = (int)preg_replace('/\D+/', '', (string)($row['Type'] ?? ''));
        if ($length > 0 && $length < 255) {
            $pdo->exec("ALTER TABLE `{$table}` MODIFY `{$column}` {$definition}");
            $applied[] = "放宽字段 `{$table}.{$column}` 到 VARCHAR(500)";
        }
    }
    return $applied;
}
