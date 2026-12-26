<?php
/**
 * 站外接入 API —— 供 WorkBuddy / 外部脚本推送文章与网址
 *
 * 入口：POST /api.php
 * 鉴权：Authorization: Bearer <token>  或  X-API-Token: <token>  或  请求体字段 token
 * 动作：action = ping | catalog | post.create | link.create | link.batch | moment.create
 * 响应：JSON  { "ok": true, ... }  /  { "ok": false, "error": "..." }
 *
 * 设计要点：令牌只以哈希形式入库，明文仅在后台生成时展示一次。
 */
define('API_REQUEST', true);
ini_set('display_errors', '0');   // 防止意外 Warning 输出到响应体并导致后续状态码设置失败（错误仍写 error_log）
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/migrate.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

/** API 可预期的业务错误（携带 HTTP 状态码） */
final class ApiError extends RuntimeException
{
    public function __construct(string $message, int $status = 400)
    {
        parent::__construct($message, $status);
    }
}

/** 统一 JSON 输出 */
function api_out(int $status, array $payload): void
{
    if (!headers_sent()) http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 读取请求体：兼容 JSON 与表单编码；限制单次请求体大小 */
function api_input(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;

    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($len > 2 * 1024 * 1024) {
        throw new ApiError('请求体过大，最大 2 MB。', 413);
    }

    $raw  = file_get_contents('php://input');
    if (strlen($raw) > 2 * 1024 * 1024) {
        throw new ApiError('请求体过大，最大 2 MB。', 413);
    }
    $type = strtolower($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    if (str_contains($type, 'application/json')) {
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new ApiError('请求体不是合法的 JSON。');
        }
        $data = is_array($decoded) ? $decoded : [];
    } elseif (!empty($_POST)) {
        $data = $_POST;
    } elseif ($raw !== '') {
        parse_str($raw, $parsed);
        $data = $parsed;
    } else {
        $data = [];
    }
    return $cache = $data;
}

/** 从请求头或请求体提取令牌 */
function api_token_from_request(): string
{
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (stripos($auth, 'Bearer ') === 0) {
        return trim(substr($auth, 7));
    }
    if (!empty($_SERVER['HTTP_X_API_TOKEN'])) {
        return trim($_SERVER['HTTP_X_API_TOKEN']);
    }
    $bodyToken = api_input()['token'] ?? '';
    return is_scalar($bodyToken) ? trim((string)$bodyToken) : '';
}

/** 取字符串字段 */
function api_text(array $data, string $key, string $default = ''): string
{
    $value = $data[$key] ?? $default;
    return is_scalar($value) ? trim((string)$value) : '';
}

/** 取幂等键：仅接受安全字符，长度受限 */
function api_client_id(array $data): string
{
    $cid = api_text($data, 'client_id');
    if ($cid === '') return '';
    if (mb_strlen($cid, 'UTF-8') > 64 || !preg_match('/^[A-Za-z0-9._:-]+$/', $cid)) {
        throw new ApiError('client_id 仅支持字母、数字及 . _ : -，最长 64 字符。');
    }
    return $cid;
}

/** 幂等表是否可用（老库缺表时先自动补建，补建失败才临时降级为不启用幂等） */
function api_idempotency_enabled(): bool
{
    static $enabled = null;
    if ($enabled !== null) return $enabled;
    try {
        DB::fetch("SELECT 1 FROM api_idempotency LIMIT 1");
        $enabled = true;
    } catch (Throwable $e) {
        // 老站只覆盖代码文件未重跑安装向导时，自动执行 CREATE TABLE IF NOT EXISTS 补齐（安全幂等）
        try {
            $driver = DB::connect()->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                DB::execute("CREATE TABLE IF NOT EXISTS api_idempotency (id INTEGER PRIMARY KEY AUTOINCREMENT, `key` VARCHAR(64) NOT NULL, action VARCHAR(32) NOT NULL, record_id INTEGER NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(`key`, action))");
            } else {
                DB::execute("CREATE TABLE IF NOT EXISTS `api_idempotency` (
                  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `key` VARCHAR(64) NOT NULL COMMENT '客户端幂等键',
                  `action` VARCHAR(32) NOT NULL COMMENT '动作名',
                  `record_id` INT UNSIGNED NOT NULL COMMENT '对应业务记录 id',
                  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_key_action` (`key`, `action`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='站外写入幂等记录'");
            }
            DB::fetch("SELECT 1 FROM api_idempotency LIMIT 1");
            $enabled = true;
            return $enabled;
        } catch (Throwable $e2) {
            $enabled = false;
            error_log('[php-blog-nav] api_idempotency 自动补表失败，临时降级为不启用幂等：' . $e2->getMessage());
        }
    }
    return $enabled;
}

/** 幂等记录：有记录返回其 id，无记录返回 null */
function api_idempotent_get(string $key, string $action): ?int
{
    if (!api_idempotency_enabled()) return null;
    $row = DB::fetch(
        "SELECT record_id FROM api_idempotency WHERE `key` = ? AND action = ? LIMIT 1",
        [$key, $action]
    );
    return $row ? (int)$row['record_id'] : null;
}

/** 记录幂等键（仅首次成功时调用；唯一键冲突表示并发重复，返回已有记录） */
function api_idempotent_set(string $key, string $action, int $recordId): int
{
    if (!api_idempotency_enabled()) return $recordId;
    try {
        DB::execute(
            "INSERT INTO api_idempotency (`key`, action, record_id) VALUES (?, ?, ?)",
            [$key, $action, $recordId]
        );
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) === 1062) {
            $existing = api_idempotent_get($key, $action);
            return $existing ?? $recordId;
        }
        throw $e;
    }
    return $recordId;
}

/** 判断是否为唯一键冲突（兼容 MySQL 1062 与 SQLSTATE 23000 唯一约束报错，不误判 23000 外键错误） */
function api_is_duplicate_key(Throwable $e): bool
{
    if (!$e instanceof PDOException) return false;
    $info = $e->errorInfo;
    if (is_array($info) && (int)($info[1] ?? 0) === 1062) return true;
    $msg = $e->getMessage();
    return (string)$e->getCode() === '23000'
        && (stripos($msg, 'Duplicate entry') !== false || stripos($msg, 'UNIQUE constraint failed') !== false);
}

/**
 * 在当前事务内抢占幂等占位行：
 * 返回占位行主键 id（>0）表示本请求抢到执行权；返回 0 表示键已被占用（直接返回已有结果）；返回 -1 表示幂等未启用。
 */
function api_idempotent_claim(string $key, string $action): int
{
    if (!api_idempotency_enabled()) return -1;
    try {
        DB::execute("INSERT INTO api_idempotency (`key`, action, record_id) VALUES (?, ?, 0)", [$key, $action]);
        return (int)DB::lastId();
    } catch (Throwable $e) {
        if (api_is_duplicate_key($e)) return 0;
        throw $e;
    }
}

/** 在同一事务内把占位行回填为真实业务记录 ID，随业务数据一起提交或回滚 */
function api_idempotent_fill(int $claimRowId, int $recordId): void
{
    if ($claimRowId > 0) {
        DB::execute("UPDATE api_idempotency SET record_id = ? WHERE id = ?", [$recordId, $claimRowId]);
    }
}

/** 读取已提交的幂等记录 ID（事务内用锁定读绕过 RR 快照，确保读到并发事务刚提交的占位记录） */
function api_idempotent_get_locked(string $key, string $action): ?int
{
    if (!api_idempotency_enabled()) return null;
    $sql = "SELECT record_id FROM api_idempotency WHERE `key` = ? AND action = ? LIMIT 1";
    if (DB::connect()->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
        $sql .= ' FOR UPDATE';
    }
    $row = DB::fetch($sql, [$key, $action]);
    return $row ? (int)$row['record_id'] : null;
}

/** 按真实记录组装文章响应（供幂等重试返回与首次一致的完整字段） */
function api_post_result_by_id(int $postId): ?array
{
    $row = DB::fetch("SELECT id, slug, status FROM posts WHERE id = ? LIMIT 1", [$postId]);
    if (!$row) return null;
    $slug = (string)$row['slug'];
    return ['id' => (int)$row['id'], 'slug' => $slug, 'status' => (int)$row['status'], 'url' => url('post', ['slug' => $slug])];
}

/** 按真实记录组装链接响应（供幂等重试返回与首次一致的完整字段） */
function api_link_result_by_id(int $linkId): ?array
{
    $row = DB::fetch("SELECT id, name, url, category_id FROM nav_links WHERE id = ? LIMIT 1", [$linkId]);
    if (!$row) return null;
    return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'url' => (string)$row['url'], 'category_id' => (int)$row['category_id']];
}

/** 字段长度校验：超出上限抛业务错误 */
function api_check_len(string $value, int $max, string $label): void
{
    if (mb_strlen($value, 'UTF-8') > $max) {
        throw new ApiError($label . ' 不能超过 ' . $max . ' 字符。');
    }
}

/** 写审计日志（结构化为 JSON 便于检索） */
function api_audit(string $action, array $detail): void
{
    error_log(json_encode([
        't'     => date('c'),
        'ip'    => $_SERVER['REMOTE_ADDR'] ?? '',
        'action'=> $action,
        'detail'=> $detail,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** 生成不重复的 slug（复用公共助手，按表字段长度截断） */
function api_unique_slug(string $table, string $base): string
{
    return unique_slug($table, $base, 0, $table === 'posts' ? 200 : 50);
}

/** 文章分类：支持传 ID 或名称，名称不存在时自动创建（原子 upsert 防并发撞唯一键） */
function api_post_category_id($value): ?int
{
    if ($value === null || $value === '') return null;
    if (is_numeric($value)) {
        $id = (int)$value;
        if (!DB::fetch("SELECT id FROM categories WHERE id = ?", [$id])) {
            throw new ApiError("文章分类 ID {$id} 不存在。");
        }
        return $id;
    }
    if (!is_scalar($value)) throw new ApiError('category 必须是分类 ID 或名称字符串。');
    $name = trim((string)$value);
    if ($name === '') return null;
    api_check_len($name, 50, '分类名称');
    // 先按名称查：categories 只有 slug 唯一索引，而 slug 每次都会生成新的，
    // 直接 INSERT 永远撞不到唯一键，会导致每调用一次就多一个同名分类。
    $hit = DB::fetch("SELECT id FROM categories WHERE name = ? ORDER BY id LIMIT 1", [$name]);
    if ($hit) return (int)$hit['id'];
    $slug = api_unique_slug('categories', $name);
    DB::execute(
        "INSERT INTO categories (name, slug, description, sort_order) VALUES (?, ?, NULL, 99)
         ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
        [$name, $slug]
    );
    return DB::lastId();
}

/** 标签：支持 ID 或名称（数组或逗号分隔），名称不存在时自动创建（原子 upsert） */
function api_tag_ids($value): array
{
    if ($value === null || $value === '') return [];
    if (is_string($value)) $value = preg_split('/[,，]/', $value) ?: [];
    if (!is_array($value)) throw new ApiError('tags 必须是数组或以逗号分隔的字符串。');
    if (count($value) > 20) throw new ApiError('单篇文章标签最多 20 个。');

    $ids = [];
    foreach ($value as $item) {
        if (!is_scalar($item)) throw new ApiError('tags 中的每一项必须是标签 ID 或名称字符串。');
        if (is_numeric($item)) {
            $tid = (int)$item;
            if (!DB::fetch("SELECT id FROM tags WHERE id = ?", [$tid])) {
                throw new ApiError("标签 ID {$tid} 不存在。");
            }
        } else {
            $name = trim((string)$item);
            if ($name === '') continue;
            api_check_len($name, 50, '标签名');
            $slug = api_unique_slug('tags', $name);
            DB::execute(
                "INSERT INTO tags (name, slug) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
                [$name, $slug]
            );
            $tid = DB::lastId();
        }
        $ids[$tid] = $tid;
    }
    return array_values($ids);
}

/** 导航分类：支持 ID 或名称，不存在时自动创建（原子 upsert）；未指定则取第一个分类 */
function api_nav_category_id($value): int
{
    if ($value !== null && $value !== '') {
        if (!is_scalar($value)) throw new ApiError('category 必须是导航分类 ID 或名称字符串。');
        if (is_numeric($value)) {
            $id = (int)$value;
            if (!DB::fetch("SELECT id FROM nav_categories WHERE id = ?", [$id])) {
                throw new ApiError("导航分类 ID {$id} 不存在。");
            }
            return $id;
        }
        $name = trim((string)$value);
        if ($name !== '') {
            api_check_len($name, 50, '导航分类名');
            // 并发安全：nav_categories.name 有唯一索引 uk_name，
            // 用 INSERT ... ON DUPLICATE KEY UPDATE 原子 upsert，避免并发下重复建分类。
            // 若表中已有同名分类（可能因老数据未加唯一索引而残留多个），取最小 id 复用。
            $hit = DB::fetch("SELECT id FROM nav_categories WHERE name = ? ORDER BY id LIMIT 1", [$name]);
            if ($hit) return (int)$hit['id'];
            DB::execute(
                "INSERT INTO nav_categories (name, description, sort_order) VALUES (?, NULL, 99)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
                [$name]
            );
            return DB::lastId();
        }
    }
    $row = DB::fetch("SELECT id FROM nav_categories ORDER BY sort_order, id LIMIT 1");
    if (!$row) {
        DB::execute("INSERT INTO nav_categories (name, description, sort_order) VALUES ('未分类', NULL, 99)");
        return DB::lastId();
    }
    return (int)$row['id'];
}

/** 创建文章（事务 + 幂等） */
function api_create_post(array $data): array
{
    $title   = api_text($data, 'title');
    if (isset($data['content']) && !is_string($data['content'])) {
        throw new ApiError('content（正文）必须是字符串。');
    }
    $content = (string)($data['content'] ?? '');
    if ($title === '') throw new ApiError('title（标题）不能为空。');
    $cleanContent = sanitize_post_html($content);
    if (trim(strip_tags($cleanContent)) === '') throw new ApiError('content（正文）不能为空。');
    api_check_len($title, 200, '标题');
    api_check_len($content, 200000, '正文');
    api_check_len(api_text($data, 'slug'), 200, 'slug');
    api_check_len(api_text($data, 'excerpt'), 500, '摘要');

    $clientId = api_client_id($data);
    if ($clientId !== '') {
        $existing = api_idempotent_get($clientId, 'post.create');
        if ($existing !== null) {
            $cached = api_post_result_by_id($existing);
            if ($cached) {
                $cached['duplicate'] = true;
                return $cached;
            }
            return ['id' => $existing, 'slug' => '', 'status' => 0, 'url' => '', 'duplicate' => true];
        }
    }

    $slugInput = api_text($data, 'slug');
    $slug      = api_unique_slug('posts', $slugInput !== '' ? $slugInput : $title);

    $excerpt = api_text($data, 'excerpt');
    if ($excerpt === '') $excerpt = excerpt($content, 160);

    $catId   = api_post_category_id($data['category'] ?? null);
    $tagIds  = api_tag_ids($data['tags'] ?? null);
    $coverRaw = api_text($data, 'cover');
    $cover   = '';
    if ($coverRaw !== '') {
        api_check_len($coverRaw, 500, '封面地址');
        $cover = validate_media_src($coverRaw);
        if ($cover === '') {
            throw new ApiError('cover 仅支持 http/https 地址或站点内相对路径。');
        }
    }
    $statusRaw = $data['status'] ?? 1;
    $status  = (is_bool($statusRaw) ? $statusRaw : (int)$statusRaw) ? 1 : 0;

    $author = DB::fetch("SELECT id FROM users ORDER BY id LIMIT 1");
    if (!$author) throw new ApiError('站点尚无管理员账号，请先完成安装。', 503);

    $pdo = DB::connect();
    $pdo->beginTransaction();
    try {
        $claimRowId = -1;
        if ($clientId !== '') {
            $claimRowId = api_idempotent_claim($clientId, 'post.create');
            if ($claimRowId === 0) {
                $dupId = api_idempotent_get_locked($clientId, 'post.create');
                $pdo->rollBack();
                $cached = ($dupId !== null && $dupId > 0) ? api_post_result_by_id($dupId) : null;
                if ($cached) {
                    $cached['duplicate'] = true;
                    return $cached;
                }
                throw new ApiError('相同 client_id 的请求正在处理中，请稍后重试。', 409);
            }
        }
        DB::execute(
            "INSERT INTO posts (title, slug, excerpt, content, cover, category_id, author_id, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$title, $slug, $excerpt, $cleanContent, $cover, $catId, (int)$author['id'], $status]
        );
        $id = DB::lastId();
        foreach ($tagIds as $tid) {
            DB::execute("INSERT INTO post_tags (post_id, tag_id) VALUES (?, ?)", [$id, $tid]);
        }
        if ($clientId !== '') api_idempotent_fill($claimRowId, $id);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $result = [
        'id' => $id,
        'slug' => $slug,
        'status' => $status,
        'url' => url('post', ['slug' => $slug]),
    ];
    cache_flush();
    api_audit('post.create', ['id' => $id, 'title' => mb_substr($title, 0, 80, 'UTF-8')]);
    return $result;
}

/** 创建单条网址（事务 + 幂等） */
function api_create_link(array $data): array
{
    $name = api_text($data, 'name');
    $url  = api_text($data, 'url');
    if ($name === '') throw new ApiError('name（网址名称）不能为空。');
    if ($url === '') throw new ApiError('url（网址）不能为空。');
    api_check_len($name, 100, '网址名称');
    api_check_len($url, 500, '网址');
    api_check_len(api_text($data, 'description'), 255, '网址描述');
    if (!preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
        throw new ApiError("url 必须是合法的 http/https 地址：{$url}");
    }

    $clientId = api_client_id($data);
    if ($clientId !== '') {
        $existing = api_idempotent_get($clientId, 'link.create');
        if ($existing !== null) {
            $cached = api_link_result_by_id($existing);
            if ($cached) {
                $cached['duplicate'] = true;
                return $cached;
            }
            return ['id' => $existing, 'name' => $name, 'url' => $url, 'category_id' => 0, 'duplicate' => true];
        }
    }

    $catId = api_nav_category_id($data['category'] ?? null);
    $desc  = api_text($data, 'description');
    // 图标：图片地址（favicon）或 emoji 短图标；留空由前台自动取站点 favicon
    $iconRaw = api_text($data, 'icon');
    if ($iconRaw !== '' && (preg_match('~^https?://~i', $iconRaw) || str_starts_with($iconRaw, '/'))) {
        api_check_len($iconRaw, 500, '图标地址');
        $icon = validate_media_src($iconRaw);
        if ($icon === '') {
            throw new ApiError('icon 仅支持 http/https 图片地址、站点内路径或 emoji 图标。');
        }
    } else {
        $icon = mb_substr($iconRaw, 0, 10, 'UTF-8');
    }
    $sort  = (int)($data['sort_order'] ?? 0);

    // 复用外层 link.batch 事务或自建事务；claim/fill 均在事务内完成，防止并发重复落库
    $pdo = DB::connect();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    try {
        $claimRowId = -1;
        if ($clientId !== '') {
            $claimRowId = api_idempotent_claim($clientId, 'link.create');
            if ($claimRowId === 0) {
                $dupId = api_idempotent_get_locked($clientId, 'link.create');
                if ($ownTx && $pdo->inTransaction()) $pdo->commit();   // 本事务未写业务数据，提交空事务释放锁
                $cached = ($dupId !== null && $dupId > 0) ? api_link_result_by_id($dupId) : null;
                if ($cached) {
                    $cached['duplicate'] = true;
                    return $cached;
                }
                throw new ApiError('相同 client_id 的请求正在处理中，请稍后重试。', 409);
            }
        }
        DB::execute(
            "INSERT INTO nav_links (category_id, name, url, description, icon, sort_order) VALUES (?, ?, ?, ?, ?, ?)",
            [$catId, $name, $url, $desc, $icon, $sort]
        );
        $id = DB::lastId();
        if ($clientId !== '') api_idempotent_fill($claimRowId, $id);
        if ($ownTx) $pdo->commit();
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $result = ['id' => $id, 'name' => $name, 'url' => $url, 'category_id' => $catId];
    if ($ownTx) {
        cache_flush();
        api_audit('link.create', ['id' => $id, 'name' => $name]);
    }
    return $result;
}

/** 创建说说（幂等） */
function api_create_moment(array $data): array
{
    ensure_schema();
    $content = api_text($data, 'content');
    if ($content === '') throw new ApiError('content（说说内容）不能为空。');
    api_check_len($content, 2000, '说说内容');

    $images = [];
    $rawImages = $data['images'] ?? [];
    if ($rawImages !== [] && !is_array($rawImages)) throw new ApiError('images 必须是图片地址数组。');
    foreach ((array)$rawImages as $img) {
        if (!is_string($img) || validate_media_src(trim($img)) === '') {
            throw new ApiError('images 中存在不合法的图片地址。');
        }
        $images[] = trim($img);
        if (count($images) >= 9) break;
    }
    $status = isset($data['status']) ? ((int)$data['status'] === 1 ? 1 : 0) : 1;

    $clientId = api_client_id($data);
    if ($clientId !== '') {
        $existing = api_idempotent_get($clientId, 'moment.create');
        if ($existing !== null) {
            return ['id' => $existing, 'duplicate' => true];
        }
    }
    $pdo = DB::connect();
    $pdo->beginTransaction();
    try {
        $claimRowId = -1;
        if ($clientId !== '') {
            $claimRowId = api_idempotent_claim($clientId, 'moment.create');
            if ($claimRowId === 0) {
                $dupId = api_idempotent_get_locked($clientId, 'moment.create');
                $pdo->rollBack();
                if ($dupId !== null && $dupId > 0) {
                    return ['id' => $dupId, 'duplicate' => true];
                }
                throw new ApiError('相同 client_id 的请求正在处理中，请稍后重试。', 409);
            }
        }
        DB::execute(
            "INSERT INTO moments (content, images, status) VALUES (?, ?, ?)",
            [$content, $images ? json_encode($images, JSON_UNESCAPED_SLASHES) : null, $status]
        );
        $id = DB::lastId();
        if ($clientId !== '') api_idempotent_fill($claimRowId, $id);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    cache_flush();
    api_audit('moment.create', ['id' => $id]);
    return ['id' => $id, 'url' => url('essay')];
}

/* ---------------- 主流程 ---------------- */
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        throw new ApiError('仅支持 POST 请求。', 405);
    }

    $input = api_input();
    // 显式启用开关：未启用时直接拒绝，不进入令牌校验
    if (setting('api_enabled', '0') !== '1') {
        throw new ApiError('站外接入已停用：请先在后台「站点设置 → 站外接入」开启并保存。', 503);
    }
    $hash  = setting('api_token_hash', '');
    if ($hash === '') {
        throw new ApiError('站外接入尚未配置令牌：请先在后台「站点设置 → 站外接入」生成 API 令牌。', 503);
    }
    $token = api_token_from_request();
    if ($token === '' || !password_verify($token, $hash)) {
        throw new ApiError('API 令牌无效或缺失。', 401);
    }

    $actionRaw = $input['action'] ?? $_GET['action'] ?? '';
    if (!is_scalar($actionRaw)) throw new ApiError('action 必须是字符串。');
    $action = (string)$actionRaw;

    switch ($action) {
        case 'ping':
            api_out(200, [
                'ok' => true,
                'action' => 'ping',
                'site' => setting('site_name', ''),
                'message' => '令牌有效，站外接入可用。',
            ]);
            break;

        case 'catalog':
            api_out(200, [
                'ok' => true,
                'action' => 'catalog',
                'categories' => DB::fetchAll("SELECT id, name, slug FROM categories ORDER BY sort_order, id"),
                'tags' => DB::fetchAll("SELECT id, name, slug FROM tags ORDER BY id"),
                'nav_categories' => DB::fetchAll("SELECT id, name FROM nav_categories ORDER BY sort_order, id"),
                'tip' => '分类与标签既可用 id，也可直接传名称；名称不存在时会自动创建。',
            ]);
            break;

        case 'post.create':
            $post = api_create_post($input);
            api_out(200, ['ok' => true, 'action' => $action, 'post' => $post]);
            break;

        case 'link.create':
            $link = api_create_link($input);
            api_out(200, ['ok' => true, 'action' => $action, 'link' => $link]);
            break;

        case 'link.batch':
            $items = $input['links'] ?? null;
            if (!is_array($items) || $items === []) throw new ApiError('links 必须是非空数组。');
            if (count($items) > 50) throw new ApiError('单次批量最多 50 条网址。');
            api_idempotency_enabled();   // 在开启批量事务前先探测/补建幂等表，避免 MySQL CREATE 隐式提交外层事务
            $pdo = DB::connect();
            $pdo->beginTransaction();
            try {
                $created = [];
                foreach ($items as $item) {
                    if (!is_array($item)) throw new ApiError('links 中的每一项都必须是对象。');
                    $created[] = api_create_link($item);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            // 审计与清缓存放到外层事务提交成功之后，避免回滚批次留下假成功记录
            cache_flush();
            foreach ($created as $l) {
                if (empty($l['duplicate'])) {
                    api_audit('link.create', ['id' => (int)$l['id'], 'name' => (string)$l['name']]);
                }
            }
            api_out(200, [
                'ok' => true,
                'action' => $action,
                'count' => count($created),
                'links' => $created,
            ]);
            break;

        case 'moment.create':
            $moment = api_create_moment($input);
            api_out(200, ['ok' => true, 'action' => $action, 'moment' => $moment]);
            break;

        default:
            throw new ApiError('未知的 action：' . ($action === '' ? '(空)' : $action) . '。可用：ping、catalog、post.create、link.create、link.batch、moment.create');
    }
} catch (ApiError $e) {
    api_out($e->getCode() ?: 400, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[php-blog-nav] API 异常: ' . $e->getMessage());
    api_out(500, ['ok' => false, 'error' => '服务器错误，请稍后重试。']);
}
