<?php
/**
 * 数据库访问层：基于 PDO 的轻量封装
 */
require_once __DIR__ . '/installer.php';

// 安装状态前置检查：config.php 缺失/损坏时 302 到 install.php。
// 必须放在读取配置之前——否则缺文件会直接致命错误（白屏），连跳转的机会都没有。
require_installed();

// 配置只 include 一次（installer.php 内部缓存），避免同一请求重复执行配置文件。
// 不用 require_once：它在文件已被 include 过时返回 true，会把 DB_CONFIG 变成布尔值。
$GLOBALS['DB_CONFIG'] = install_config();

if (!is_array($GLOBALS['DB_CONFIG'])) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    die('<div style="font:16px/1.8 system-ui;padding:40px;max-width:760px;margin:auto">'
        . '<h2>配置文件格式错误</h2>'
        . '<p><code>includes/config.php</code> 必须 <code>return</code> 一个数组。'
        . '可参考 <code>includes/config.example.php</code> 修正，或删除该文件后重新运行 '
        . '<a href="' . htmlspecialchars(install_url(), ENT_QUOTES, 'UTF-8') . '">安装向导</a>。</p></div>');
}

class DB
{
    private static ?PDO $pdo = null;

    /** 获取 PDO 连接（单例） */
    public static function connect(): PDO
    {
        if (self::$pdo === null) {
            $cfg = $GLOBALS['DB_CONFIG'];
            $dsn = "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['name']};charset=utf8mb4";
            try {
                self::$pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
            } catch (PDOException $e) {
                // 原始错误只写服务器日志，不回显给客户端
                error_log('[php-blog-nav] 数据库连接失败: ' . $e->getMessage());
                http_response_code(503);
                // 站外 API 场景返回 JSON，避免 HTML 混入响应体
                if (defined('API_REQUEST')) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => false, 'error' => '数据库连接失败，请稍后重试。'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                // 这里刻意不再自动跳安装向导：配置已存在但连不上库时跳回去，
                // 会与「已安装即锁定」的安装页组成 首页 ⇄ 安装页 的死循环。
                die('<div style="font:16px/1.8 system-ui;padding:40px;max-width:760px;margin:auto">'
                    . '<h2>数据库连接失败</h2>'
                    . '<p>请检查 <code>includes/config.php</code> 中的数据库地址与账号密码，'
                    . '并确认数据库服务已启动。</p>'
                    . '<p style="color:#666;font-size:14px">若这是全新部署、尚未安装，请访问 '
                    . '<a href="' . htmlspecialchars(install_url(), ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars(install_url(), ENT_QUOTES, 'UTF-8') . '</a> 完成安装；'
                    . '若之前装到一半留下了旧的 <code>config.php</code>，删除它再访问该地址即可重新安装。</p></div>');
            }
        }
        return self::$pdo;
    }

    /** 执行预处理语句 */
    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::connect()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** 取单行 */
    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** 取多行 */
    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /** 执行 INSERT/UPDATE/DELETE，返回受影响行数 */
    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    /** 最后插入的 ID（整型） */
    public static function lastId(): int
    {
        return (int)self::connect()->lastInsertId();
    }

    /** 开启事务 */
    public static function begin(): void
    {
        self::connect()->beginTransaction();
    }

    /** 提交事务 */
    public static function commit(): void
    {
        self::connect()->commit();
    }

    /** 回滚事务 */
    public static function rollBack(): void
    {
        self::connect()->rollBack();
    }
}
