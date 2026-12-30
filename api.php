<?php
/**
 * 站外接入 API —— 供 WorkBuddy / 外部脚本推送文章与网址
 *
 * 入口：POST /api.php
 * 鉴权：Authorization: Bearer <token>  或  X-API-Token: <token>  或  请求体字段 token
 * 动作：action = ping | catalog | upload | post.create | post.update | post.delete | link.create | link.update | link.delete | link.batch | moment.create | moment.update | moment.delete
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

/* ---------------- 请求体与上传辅助 ---------------- */

/** 解析请求体：multipart 走 $_POST/$_FILES，JSON/表单编码读 php://input */
static $__api_input = null;
function api_input(): array
{
    global $__api_input;
    if ($__api_input !== null) return $__api_input;

    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $type = strtolower($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    // multipart 含文件上传：上限须覆盖文档承诺的最大单文件 8 MB（post）加表单字段/边界开销；
    // 非 multipart（JSON/表单字段）保持 2 MB。注意 PHP 的 post_max_size/upload_max_filesize
    // 是服务器配置，若小于此值仍会先被 PHP 拦截，需在主机面板/php.ini 调高。
    $isMultipart = str_contains($type, 'multipart/form-data');
    $maxBody = $isMultipart ? 9 * 1024 * 1024 : 2 * 1024 * 1024;
    if ($len > $maxBody) {
        throw new ApiError('请求体过大，最大 ' . ($isMultipart ? '9' : '2') . ' MB。', 413);
    }

    if (str_contains($type, 'multipart/form-data')) {
        // 文件上传（upload 动作 / 表单方式 update）：PHP 已解析到 $_POST 与 $_FILES
        return $__api_input = $_POST;
    }

    $raw  = file_get_contents('php://input');
    if (strlen($raw) > 2 * 1024 * 1024) {
        throw new ApiError('请求体过大，最大 2 MB。', 413);
    }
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
    return $__api_input = $data;
}

/** 字段是否显式传入（更新语义：没传的字段保持原值，可传 null/"" 清空） */
function api_has(array $data, string $key): bool
{
    return array_key_exists($key, $data);
}

/** 解析记录 id：支持顶层 id 或 <prefix>_id（如 post_id） */
function api_record_id(array $data, string $prefix, string $label): int
{
    $raw = $data['id'] ?? $data[$prefix . '_id'] ?? null;
    if (!is_scalar($raw) || !preg_match('/^\d+$/', trim((string)$raw)) || (int)$raw <= 0) {
        throw new ApiError($label . ' ID（' . $prefix . '_id 或 id）必须为正整数。');
    }
    return (int)$raw;
}

/** 上传文件字段：支持顶层 <字段>（如 file）或 files[字段] 形式 */
function api_upload_file(string $field): ?array
{
    if (!empty($_FILES[$field]) && is_array($_FILES[$field])) {
        return $_FILES[$field];
    }
    if (!empty($_FILES['file']) && is_array($_FILES['file'])) {
        return $_FILES['file'];
    }
    if (!empty($_FILES['files']) && is_array($_FILES['files'])) {
        foreach (['file', $field] as $key) {
            if (isset($_FILES['files'][$key]) && is_array($_FILES['files'][$key])) {
                return $_FILES['files'][$key];
            }
        }
    }
    return null;
}

/** 校验上传文件的基本错误并归一化为 save_uploaded_image 期望的 $_FILES 结构 */
function api_normalize_upload(array $file): array
{
    $norm = [
        'name'     => (string)($file['name'] ?? ''),
        'type'     => (string)($file['type'] ?? ''),
        'tmp_name' => (string)($file['tmp_name'] ?? ''),
        'error'    => (int)($file['error'] ?? UPLOAD_ERR_NO_FILE),
        'size'     => (int)($file['size'] ?? 0),
    ];
    if ($norm['error'] === UPLOAD_ERR_NO_FILE) throw new ApiError('请选择要上传的图片文件。');
    if ($norm['error'] === UPLOAD_ERR_INI_SIZE || $norm['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new ApiError('图片超过服务器允许的上传体积，请压缩后重试。', 413);
    }
    if ($norm['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($norm['tmp_name'])) {
        throw new ApiError('图片上传失败，请重试。');
    }
    return $norm;
}

/** 通过 save_uploaded_image 保存图片，返回相对路径（失败抛 ApiError） */
function api_save_upload(array $file, string $prefix, int $maxBytes): string
{
    $norm = api_normalize_upload($file);
    $_FILES['__api_upload'] = $norm;
    try {
        $res = save_uploaded_image('__api_upload', $prefix, $maxBytes);
    } finally {
        unset($_FILES['__api_upload']);
    }
    if ($res['status'] === 'error') throw new ApiError((string)$res['error']);
    if ($res['status'] !== 'ok' || empty($res['path'])) throw new ApiError('图片上传失败，请重试。');
    return (string)$res['path'];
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
    if (trim(preg_replace('/\s+/u', '', strip_tags($cleanContent))) === '') throw new ApiError('content（正文）不能为空。');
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

/** 生成用于 update 幂等键绑定的请求指纹：同一次更新重试字节一致，内容不同的请求不会被误判为重复 */
function api_fingerprint(array $data): string
{
    unset($data['client_id'], $data['token']);
    $walk = static function ($v) use (&$walk) {
        if (!is_array($v)) return $v;
        $out = [];
        foreach ($v as $k => $item) $out[$k] = $walk($item);
        ksort($out, SORT_STRING);
        return $out;
    };
    $json = json_encode($walk($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return substr(hash('sha256', $json === false ? serialize($data) : $json), 0, 40);
}

/** 更新/删除接口的幂等键：client_id + 请求指纹；最终键总长控制在 64 字符以内（与 api_idempotency.key 字段长度一致） */
function api_update_idempotency_key(string $clientId, array $data): string
{
    if ($clientId === '') return '';
    return substr($clientId, 0, 23) . ':' . substr(api_fingerprint($data), 0, 40);
}

/** 多表保存（文章/网址/说说）的统一事务执行：返回 ['result'=>..., 'old_cover'=>?, 'deleted_id'=>?] */
function api_with_transaction(callable $fn): array
{
    $pdo = DB::connect();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    try {
        $out = $fn($pdo);
        if ($ownTx) $pdo->commit();
        return $out;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** 解析文章分类入参：null/"" 视为未分类 */
function api_post_category_from_input(array $data): ?int
{
    $raw = $data['category'] ?? null;
    if ($raw === null || $raw === '') return null;
    return api_post_category_id($raw);
}

/** 解析文章标签入参：数组或逗号分隔字符串 */
function api_post_tags_from_input(array $data): array
{
    $raw = $data['tags'] ?? null;
    if ($raw === null || $raw === '') return [];
    if (is_string($raw)) $raw = preg_split('/[,，]/', $raw) ?: [];
    return api_tag_ids($raw);
}

/** 校验封面地址：空串表示清空；非法抛错 */
function api_cover_value($raw): string
{
    if ($raw === null) return '';
    if (!is_scalar($raw)) throw new ApiError('cover 必须是字符串。');
    $coverRaw = trim((string)$raw);
    if ($coverRaw === '') return '';
    api_check_len($coverRaw, 500, '封面地址');
    $cover = validate_media_src($coverRaw);
    if ($cover === '') throw new ApiError('cover 仅支持 http/https 地址或站点内相对路径。');
    return $cover;
}

/** 网址图标：图片地址或 emoji（与后台 link_save 同一规则） */
function api_link_icon_value($raw): string
{
    if ($raw === null) return '';
    if (!is_scalar($raw)) throw new ApiError('icon 必须是字符串。');
    $iconRaw = trim((string)$raw);
    if ($iconRaw !== '' && (preg_match('~^https?://~i', $iconRaw) || str_starts_with($iconRaw, '/'))) {
        api_check_len($iconRaw, 500, '图标地址');
        $icon = validate_media_src($iconRaw);
        if ($icon === '') throw new ApiError('icon 仅支持 http/https 图片地址、站点内路径或 emoji 图标。');
        return $icon;
    }
    return mb_substr($iconRaw, 0, 10, 'UTF-8');
}

/** 校验并规范化说说图片数组（最多 9 张） */
function api_moment_images($raw): array
{
    if ($raw === null) return [];
    if (!is_array($raw)) throw new ApiError('images 必须是图片地址数组（传 [] 可清空）。');
    $images = [];
    foreach ($raw as $img) {
        if (!is_scalar($img)) throw new ApiError('images 中存在不合法的图片地址。');
        $path = trim((string)$img);
        if ($path === '') continue;
        api_check_len($path, 500, '图片地址');
        if (validate_media_src($path) === '') throw new ApiError('images 中存在不合法的图片地址：' . $path);
        if (count($images) >= 9) throw new ApiError('images 最多 9 张。');
        $images[] = $path;
    }
    return $images;
}

/** 统一上传：multipart 文件字段 file（或 image）；返回 url 与相对路径 */
function api_upload(array $data): array
{
    $purpose = api_text($data, 'purpose', api_text($data, 'type', 'image'));
    $prefixByPurpose = [
        'image'       => ['img', 2 * 1024 * 1024],
        'post-cover'  => ['post-cover', 3 * 1024 * 1024],
        'post'        => ['post-img', 8 * 1024 * 1024],
        'moment'      => ['moment', 2 * 1024 * 1024],
        'moment-img'  => ['moment', 2 * 1024 * 1024],
        'link-icon'   => ['link-icon', 1 * 1024 * 1024],
        'avatar'      => ['avatar', 2 * 1024 * 1024],
    ];
    if (!isset($prefixByPurpose[$purpose])) {
        throw new ApiError('purpose 仅支持：image、post、post-cover、moment、link-icon、avatar。');
    }
    [$prefix, $maxBytes] = $prefixByPurpose[$purpose];
    $file = api_upload_file('file');
    if (!$file) throw new ApiError('缺少上传文件字段：请用 multipart/form-data 上传 file（或 image）。');
    $path = api_save_upload($file, $prefix, $maxBytes);
    $url = media_url($path);
    api_audit('upload', ['path' => $path, 'purpose' => $purpose]);
    return ['path' => $path, 'url' => $url, 'purpose' => $purpose, 'size' => (int)($file['size'] ?? 0)];
}

/** 更新文章：可传任意子集字段，未传字段保持原值；slug 仅在显式传入时变更 */
function api_update_post(array $data): array
{
    $id = api_record_id($data, 'post', '文章');
    $post = DB::fetch("SELECT * FROM posts WHERE id = ?", [$id]);
    if (!$post) throw new ApiError("文章 ID {$id} 不存在。", 404);

    $title = (string)$post['title'];
    if (api_has($data, 'title')) {
        if (!is_scalar($data['title'])) throw new ApiError('title（标题）必须是字符串。');
        $title = trim((string)$data['title']);
        if ($title === '') throw new ApiError('title（标题）不能为空。');
        api_check_len($title, 200, '标题');
    }
    $content = (string)$post['content'];
    if (api_has($data, 'content')) {
        if (!is_string($data['content'])) throw new ApiError('content（正文）必须是字符串。');
        $rawContent = $data['content'];
        api_check_len($rawContent, 200000, '正文');
        $content = sanitize_post_html($rawContent);
        if (trim(preg_replace('/\s+/u', '', strip_tags($content))) === '') throw new ApiError('content（正文）不能为空。');
    }
    $excerpt = (string)($post['excerpt'] ?? '');
    if (api_has($data, 'excerpt')) {
        if (!is_scalar($data['excerpt'])) throw new ApiError('excerpt（摘要）必须是字符串。');
        $excerpt = trim((string)$data['excerpt']);
        api_check_len($excerpt, 500, '摘要');
    }
    $slug = (string)$post['slug'];
    if (api_has($data, 'slug') && trim((string)$data['slug']) !== '') {
        $slugInput = api_text($data, 'slug');
        api_check_len($slugInput, 200, 'slug');
        $slug = unique_slug('posts', $slugInput, $id);
    }
    $cover = (string)($post['cover'] ?? '');
    $oldCover = $cover;
    $uploadedCover = '';
    if (api_has($data, 'cover') && is_string($data['cover']) && $data['cover'] !== '') {
        $cover = api_cover_value($data['cover']);
    } elseif (api_has($data, 'cover') && !is_string($data['cover'])) {
        $cover = api_cover_value($data['cover']);
    } elseif (($file = api_upload_file('cover')) !== null) {
        $uploadedCover = api_save_upload($file, 'post-cover', 3 * 1024 * 1024);
        $cover = $uploadedCover;
    }
    $catId = $post['category_id'] === null ? null : (int)$post['category_id'];
    if (api_has($data, 'category_id')) {
        $catId = api_post_category_from_input(['category' => $data['category_id']]);
    } elseif (api_has($data, 'category')) {
        $catId = api_post_category_from_input($data);
    }
    $status = (int)$post['status'];
    if (api_has($data, 'status')) {
        $s = $data['status'];
        $status = (is_bool($s) ? $s : (int)$s) ? 1 : 0;
    }
    $tagsChanged = api_has($data, 'tags');
    $tagIds = $tagsChanged ? api_post_tags_from_input($data) : [];

    $clientId = api_client_id($data);
    $idemKey = api_update_idempotency_key($clientId, $data);

    try {
        $out = api_with_transaction(function () use ($id, $title, $slug, $excerpt, $content, $cover, $catId, $status, $tagsChanged, $tagIds, $clientId, $idemKey) {
            if ($clientId !== '') {
                $existing = api_idempotent_get($idemKey, 'post.update');
                if ($existing !== null) return ['duplicate_id' => $existing];
                $claimRowId = api_idempotent_claim($idemKey, 'post.update');
                if ($claimRowId === 0) {
                    $dupId = api_idempotent_get_locked($idemKey, 'post.update');
                    if ($dupId !== null && $dupId > 0) return ['duplicate_id' => $dupId];
                    throw new ApiError('相同 client_id 的请求正在处理中，请稍后重试。', 409);
                }
            }
            $changed = DB::execute(
                "UPDATE posts SET title=?, slug=?, excerpt=?, content=?, cover=?, category_id=?, status=? WHERE id=?",
                [$title, $slug, $excerpt, $content, $cover, $catId, $status, $id]
            );
            if ($changed === 0) {
                // 值未变化时 MySQL 返回 0 行：再确认一次记录仍在（并发删除时返回 404）
                if (!DB::fetch("SELECT id FROM posts WHERE id = ?", [$id])) {
                    throw new ApiError("文章 ID {$id} 不存在。", 404);
                }
            }
            if ($tagsChanged) {
                DB::execute("DELETE FROM post_tags WHERE post_id = ?", [$id]);
                foreach ($tagIds as $tid) {
                    DB::execute("INSERT INTO post_tags (post_id, tag_id) VALUES (?, ?)", [$id, $tid]);
                }
            }
            if ($clientId !== '' && isset($claimRowId) && $claimRowId > 0) api_idempotent_fill($claimRowId, $id);
            return ['duplicate_id' => null];
        });
    } catch (Throwable $e) {
        if ($uploadedCover !== '') delete_uploaded_image($uploadedCover);
        throw $e;
    }

    if (!empty($out['duplicate_id'])) {
        $cached = api_post_result_by_id((int)$out['duplicate_id']);
        if ($cached) {
            $cached['duplicate'] = true;
            return $cached;
        }
    }
    // 旧封面是本系统上传的文件且与新封面不同：保存成功后再清理，避免误删外链/手填路径
    if ($oldCover !== '' && $oldCover !== $cover) delete_uploaded_image($oldCover);

    $result = [
        'id' => $id,
        'slug' => $slug,
        'status' => $status,
        'url' => url('post', ['slug' => $slug]),
        'title' => $title,
        'cover' => $cover,
    ];
    cache_flush();
    api_audit('post.update', ['id' => $id, 'title' => mb_substr($title, 0, 80, 'UTF-8')]);
    return $result;
}

/** 删除文章：同时清理标签关联；仅当封面是本系统 uploads 文件时删除该文件 */
function api_delete_post(array $data): array
{
    $id = api_record_id($data, 'post', '文章');
    // 先查幂等键再查记录：首次删除成功后同 client_id 重试时记录已不存在，
    // 须按幂等语义返回 duplicate，而不是 404。
    $clientId = api_client_id($data);
    $idemKey = api_update_idempotency_key($clientId, $data);
    if ($clientId !== '') {
        $existing = api_idempotent_get($idemKey, 'post.delete');
        if ($existing !== null && $existing > 0) return ['id' => $id, 'deleted' => true, 'duplicate' => true];
    }
    $post = DB::fetch("SELECT id, cover FROM posts WHERE id = ?", [$id]);
    if (!$post) throw new ApiError("文章 ID {$id} 不存在。", 404);

    $out = api_with_transaction(function () use ($id, $clientId, $idemKey) {
        $claimRowId = -1;
        if ($clientId !== '') {
            $claimRowId = api_idempotent_claim($idemKey, 'post.delete');
            if ($claimRowId === 0) {
                $dupId = api_idempotent_get_locked($idemKey, 'post.delete');
                return ['duplicate_id' => $dupId];
            }
        }
        DB::execute("DELETE FROM post_tags WHERE post_id = ?", [$id]);
        DB::execute("DELETE FROM posts WHERE id = ?", [$id]);
        if ($clientId !== '' && $claimRowId > 0) api_idempotent_fill($claimRowId, $id);
        return ['duplicate_id' => null];
    });
    if (!empty($out['duplicate_id'])) return ['id' => $id, 'deleted' => true, 'duplicate' => true];

    if (!empty($post['cover'])) delete_uploaded_image((string)$post['cover']);
    cache_flush();
    api_audit('post.delete', ['id' => $id]);
    return ['id' => $id, 'deleted' => true];
}

/** 更新网址：可传任意子集字段；URL 重复时与后台一致返回 409 及已有链接 ID */
function api_update_link(array $data): array
{
    $id = api_record_id($data, 'link', '网址');
    $link = DB::fetch("SELECT * FROM nav_links WHERE id = ?", [$id]);
    if (!$link) throw new ApiError("网址 ID {$id} 不存在。", 404);

    $name = (string)$link['name'];
    if (api_has($data, 'name')) {
        if (!is_scalar($data['name'])) throw new ApiError('name（网址名称）必须是字符串。');
        $name = trim((string)$data['name']);
        if ($name === '') throw new ApiError('name（网址名称）不能为空。');
        api_check_len($name, 100, '网址名称');
    }
    $url = (string)$link['url'];
    if (api_has($data, 'url')) {
        if (!is_scalar($data['url'])) throw new ApiError('url（网址）必须是字符串。');
        $url = trim((string)$data['url']);
        if ($url === '') throw new ApiError('url（网址）不能为空。');
        api_check_len($url, 500, '网址');
        if (!preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new ApiError("url 必须是合法的 http/https 地址：{$url}");
        }
        $dup = DB::fetch("SELECT id FROM nav_links WHERE url = ? AND id <> ? LIMIT 1", [$url, $id]);
        if ($dup) throw new ApiError('该网址已存在（链接 ID：' . (int)$dup['id'] . '），请勿重复添加。', 409);
    }
    $desc = (string)($link['description'] ?? '');
    if (api_has($data, 'description')) {
        if (!is_scalar($data['description'])) throw new ApiError('description（描述）必须是字符串。');
        $desc = trim((string)$data['description']);
        api_check_len($desc, 255, '网址描述');
    }
    $icon = (string)($link['icon'] ?? '');
    if (api_has($data, 'icon')) $icon = api_link_icon_value($data['icon']);
    $catId = (int)$link['category_id'];
    if (api_has($data, 'category_id')) {
        $catId = api_nav_category_id($data['category_id']);
    } elseif (api_has($data, 'category')) {
        $catId = api_nav_category_id($data['category']);
    }
    $sort = (int)$link['sort_order'];
    if (api_has($data, 'sort_order')) $sort = (int)$data['sort_order'];

    $clientId = api_client_id($data);
    $idemKey = api_update_idempotency_key($clientId, $data);
    $out = api_with_transaction(function () use ($id, $catId, $name, $url, $desc, $icon, $sort, $clientId, $idemKey) {
        $claimRowId = -1;
        if ($clientId !== '') {
            $existing = api_idempotent_get($idemKey, 'link.update');
            if ($existing !== null) return ['duplicate_id' => $existing];
            $claimRowId = api_idempotent_claim($idemKey, 'link.update');
            if ($claimRowId === 0) {
                $dupId = api_idempotent_get_locked($idemKey, 'link.update');
                return ['duplicate_id' => $dupId];
            }
        }
        $changed = DB::execute(
            "UPDATE nav_links SET category_id=?, name=?, url=?, description=?, icon=?, sort_order=? WHERE id=?",
            [$catId, $name, $url, $desc, $icon, $sort, $id]
        );
        if ($changed === 0 && !DB::fetch("SELECT id FROM nav_links WHERE id = ?", [$id])) {
            throw new ApiError("网址 ID {$id} 不存在。", 404);
        }
        if ($clientId !== '' && $claimRowId > 0) api_idempotent_fill($claimRowId, $id);
        return ['duplicate_id' => null];
    });
    if (!empty($out['duplicate_id'])) {
        $cached = api_link_result_by_id((int)$out['duplicate_id']);
        if ($cached) {
            $cached['duplicate'] = true;
            return $cached;
        }
    }
    $result = ['id' => $id, 'name' => $name, 'url' => $url, 'category_id' => $catId];
    cache_flush();
    api_audit('link.update', ['id' => $id, 'name' => $name]);
    return $result;
}

/** 删除网址 */
function api_delete_link(array $data): array
{
    $id = api_record_id($data, 'link', '网址');
    // 先查幂等键再查记录（理由同 post.delete）
    $clientId = api_client_id($data);
    $idemKey = api_update_idempotency_key($clientId, $data);
    if ($clientId !== '') {
        $existing = api_idempotent_get($idemKey, 'link.delete');
        if ($existing !== null && $existing > 0) return ['id' => $id, 'deleted' => true, 'duplicate' => true];
    }
    $link = DB::fetch("SELECT id FROM nav_links WHERE id = ?", [$id]);
    if (!$link) throw new ApiError("网址 ID {$id} 不存在。", 404);
    $out = api_with_transaction(function () use ($id, $clientId, $idemKey) {
        $claimRowId = -1;
        if ($clientId !== '') {
            $claimRowId = api_idempotent_claim($idemKey, 'link.delete');
            if ($claimRowId === 0) return ['duplicate_id' => api_idempotent_get_locked($idemKey, 'link.delete')];
        }
        DB::execute("DELETE FROM nav_links WHERE id = ?", [$id]);
        if ($clientId !== '' && $claimRowId > 0) api_idempotent_fill($claimRowId, $id);
        return ['duplicate_id' => null];
    });
    if (!empty($out['duplicate_id'])) return ['id' => $id, 'deleted' => true, 'duplicate' => true];
    cache_flush();
    api_audit('link.delete', ['id' => $id]);
    return ['id' => $id, 'deleted' => true];
}

/** 更新说说：可传任意子集字段；传 images: [] 清空图片，传 status 切换显示/隐藏 */
function api_update_moment(array $data): array
{
    ensure_schema();
    $id = api_record_id($data, 'moment', '说说');
    $moment = DB::fetch("SELECT * FROM moments WHERE id = ?", [$id]);
    if (!$moment) throw new ApiError("说说 ID {$id} 不存在。", 404);

    $content = (string)$moment['content'];
    if (api_has($data, 'content')) {
        if (!is_string($data['content'])) throw new ApiError('content（说说内容）必须是字符串。');
        $content = trim($data['content']);
        if ($content === '') throw new ApiError('content（说说内容）不能为空。');
        api_check_len($content, 2000, '说说内容');
    }
    $images = [];
    $curImages = json_decode((string)($moment['images'] ?? ''), true);
    if (is_array($curImages)) $images = array_values(array_filter($curImages, 'is_string'));
    if (api_has($data, 'images')) $images = api_moment_images($data['images']);
    $status = (int)$moment['status'];
    if (api_has($data, 'status')) $status = ((int)$data['status'] === 1 ? 1 : 0);

    $clientId = api_client_id($data);
    $idemKey = api_update_idempotency_key($clientId, $data);
    $out = api_with_transaction(function () use ($id, $content, $images, $status, $clientId, $idemKey) {
        $claimRowId = -1;
        if ($clientId !== '') {
            $existing = api_idempotent_get($idemKey, 'moment.update');
            if ($existing !== null) return ['duplicate_id' => $existing];
            $claimRowId = api_idempotent_claim($idemKey, 'moment.update');
            if ($claimRowId === 0) return ['duplicate_id' => api_idempotent_get_locked($idemKey, 'moment.update')];
        }
        $changed = DB::execute(
            "UPDATE moments SET content=?, images=?, status=? WHERE id=?",
            [$content, $images ? json_encode($images, JSON_UNESCAPED_SLASHES) : null, $status, $id]
        );
        if ($changed === 0 && !DB::fetch("SELECT id FROM moments WHERE id = ?", [$id])) {
            throw new ApiError("说说 ID {$id} 不存在。", 404);
        }
        if ($clientId !== '' && $claimRowId > 0) api_idempotent_fill($claimRowId, $id);
        return ['duplicate_id' => null];
    });
    if (!empty($out['duplicate_id'])) return ['id' => $id, 'duplicate' => true];
    cache_flush();
    api_audit('moment.update', ['id' => $id]);
    return ['id' => $id, 'status' => $status, 'images' => $images, 'url' => url('essay')];
}

/** 删除说说 */
function api_delete_moment(array $data): array
{
    ensure_schema();
    $id = api_record_id($data, 'moment', '说说');
    // 先查幂等键再查记录（理由同 post.delete）
    $clientId = api_client_id($data);
    $idemKey = api_update_idempotency_key($clientId, $data);
    if ($clientId !== '') {
        $existing = api_idempotent_get($idemKey, 'moment.delete');
        if ($existing !== null && $existing > 0) return ['id' => $id, 'deleted' => true, 'duplicate' => true];
    }
    $moment = DB::fetch("SELECT id FROM moments WHERE id = ?", [$id]);
    if (!$moment) throw new ApiError("说说 ID {$id} 不存在。", 404);
    $out = api_with_transaction(function () use ($id, $clientId, $idemKey) {
        $claimRowId = -1;
        if ($clientId !== '') {
            $claimRowId = api_idempotent_claim($idemKey, 'moment.delete');
            if ($claimRowId === 0) return ['duplicate_id' => api_idempotent_get_locked($idemKey, 'moment.delete')];
        }
        DB::execute("DELETE FROM moments WHERE id = ?", [$id]);
        if ($clientId !== '' && $claimRowId > 0) api_idempotent_fill($claimRowId, $id);
        return ['duplicate_id' => null];
    });
    if (!empty($out['duplicate_id'])) return ['id' => $id, 'deleted' => true, 'duplicate' => true];
    cache_flush();
    api_audit('moment.delete', ['id' => $id]);
    return ['id' => $id, 'deleted' => true];
}

/* ---------------- 主流程 ---------------- */
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        throw new ApiError('仅支持 POST 请求。', 405);
    }

    $input = api_input();   // multipart 返回 $_POST（文件在 $_FILES），JSON/表单读 php://input；同时校验请求体上限（multipart 9MB / 其余 2MB）
    // 显式启用开关：未启用时直接拒绝，不进入令牌校验
    if (setting('api_enabled', '0') !== '1') {
        throw new ApiError('站外接入已停用：请先在后台「站点设置 → 站外接入」开启并保存。', 503);
    }
    $hash  = setting('api_token_hash', '');
    if ($hash === '') {
        throw new ApiError('站外接入尚未配置令牌：请先在后台「站点设置 → 站外接入」生成 API 令牌。', 503);
    }
    // 令牌：Bearer / X-API-Token 优先，其次请求体 token（JSON 或表单字段）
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

        case 'upload':
            if (!str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
                throw new ApiError('upload 需使用 multipart/form-data 上传文件（字段 file）。');
            }
            $upload = api_upload($input);
            api_out(200, ['ok' => true, 'action' => $action, 'upload' => $upload, 'path' => $upload['path'], 'url' => $upload['url']]);
            break;

        case 'post.create':
            $post = api_create_post($input);
            api_out(200, ['ok' => true, 'action' => $action, 'post' => $post]);
            break;

        case 'post.update':
            $post = api_update_post($input);
            api_out(200, ['ok' => true, 'action' => $action, 'post' => $post]);
            break;

        case 'post.delete':
            api_out(200, ['ok' => true, 'action' => $action, 'post' => api_delete_post($input)]);
            break;

        case 'link.create':
            $link = api_create_link($input);
            api_out(200, ['ok' => true, 'action' => $action, 'link' => $link]);
            break;

        case 'link.update':
            $link = api_update_link($input);
            api_out(200, ['ok' => true, 'action' => $action, 'link' => $link]);
            break;

        case 'link.delete':
            api_out(200, ['ok' => true, 'action' => $action, 'link' => api_delete_link($input)]);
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

        case 'moment.update':
            $moment = api_update_moment($input);
            api_out(200, ['ok' => true, 'action' => $action, 'moment' => $moment]);
            break;

        case 'moment.delete':
            api_out(200, ['ok' => true, 'action' => $action, 'moment' => api_delete_moment($input)]);
            break;

        default:
            throw new ApiError('未知的 action：' . ($action === '' ? '(空)' : $action) . '。可用：ping、catalog、upload、post.create、post.update、post.delete、link.create、link.update、link.delete、link.batch、moment.create、moment.update、moment.delete');
    }
} catch (ApiError $e) {
    api_out($e->getCode() ?: 400, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[php-blog-nav] API 异常: ' . $e->getMessage());
    api_out(500, ['ok' => false, 'error' => '服务器错误，请稍后重试。']);
}
