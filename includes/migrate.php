<?php
/**
 * 增量建表（第 2 期）：moments（说说）、pages（自定义页）、
 * nav_links 增加 status/contact（友链申请审核）。
 *
 * 幂等：以 settings.schema_v2 标记完成状态，完成后每请求只查一次
 * 已缓存的 settings 数组，不再访问 information_schema。
 * 老站点无需手动跑 SQL，首次访问前台/后台/API 时自动升级；
 * 新装站点由 install.sql 直接建好，标记同样会被补上。
 */

require_once __DIR__ . '/functions.php';

function ensure_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    if (setting('schema_v2', '') === '1') return;

    try {
        $driver = DB::connect()->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            DB::execute("CREATE TABLE IF NOT EXISTS moments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                content TEXT NOT NULL,
                images TEXT,
                status INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            DB::execute("CREATE TABLE IF NOT EXISTS pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug VARCHAR(100) NOT NULL UNIQUE,
                title VARCHAR(200) NOT NULL,
                content TEXT NOT NULL,
                status INTEGER NOT NULL DEFAULT 1,
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            $cols = array_column(DB::fetchAll("PRAGMA table_info(nav_links)"), 'name');
            if (!in_array('status', $cols, true)) {
                DB::execute("ALTER TABLE nav_links ADD COLUMN status INTEGER NOT NULL DEFAULT 1");
            }
            if (!in_array('contact', $cols, true)) {
                DB::execute("ALTER TABLE nav_links ADD COLUMN contact VARCHAR(100)");
            }
            DB::execute("INSERT OR REPLACE INTO settings (`key`, `value`) VALUES ('schema_v2', '1')");
        } else {
            DB::execute("CREATE TABLE IF NOT EXISTS `moments` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `content` TEXT NOT NULL COMMENT '说说正文（Markdown/HTML）',
                `images` TEXT DEFAULT NULL COMMENT '图片地址 JSON 数组',
                `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1=显示 0=隐藏',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_status_time` (`status`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='说说'");
            DB::execute("CREATE TABLE IF NOT EXISTS `pages` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `slug` VARCHAR(100) NOT NULL,
                `title` VARCHAR(200) NOT NULL,
                `content` LONGTEXT NOT NULL,
                `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1=发布 0=草稿',
                `sort_order` INT NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_slug` (`slug`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自定义页面'");
            $cols = array_column(DB::fetchAll(
                "SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nav_links'"
            ), 'name');
            if (!in_array('status', $cols, true)) {
                DB::execute("ALTER TABLE `nav_links` ADD COLUMN `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1=通过 0=待审' AFTER `clicks`");
            }
            if (!in_array('contact', $cols, true)) {
                DB::execute("ALTER TABLE `nav_links` ADD COLUMN `contact` VARCHAR(100) DEFAULT NULL COMMENT '申请者联系方式' AFTER `status`");
            }
            DB::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('schema_v2', '1')
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)"
            );
        }
        cache_flush();
    } catch (Throwable $e) {
        // 升级失败不阻断站点：新页面会报错，但原有页面照常可用
        error_log('[php-blog-nav] schema 升级失败: ' . $e->getMessage());
    }
}
