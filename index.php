<?php
/**
 * 前台入口（控制器）
 *
 * 职责只有两件事：解析路由、取数据。页面长什么样全部交给主题模板：
 *   themes/<当前主题>/layout/*  优先，缺失时回退 themes/_base/layout/*
 *
 * 路由：?p=home|post|category|tag|nav|search|about|comment|archive|categories|tags|essay|page|link-apply|search-index
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/theme.php';
require_once __DIR__ . '/includes/migrate.php';
ensure_schema();

$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';

// 首页简洁地址：把「直接访问 index.php 且等价于首页」的 URL 统一 301 到站点根 /，
// 隐藏查询参数、避免与根路径形成重复内容，同时保持 SEO 唯一入口。
// 仅当请求 URI 明确以 /index.php 开头（而非根路径 / 或 /?p=home 等）才跳转，
// 这样根路径自身绝不会命中此处，从根本上杜绝跳转循环。
// 同时限制：GET 且无 page/theme 等其他参数，防止打断分页、主题预览或表单提交。
$reqUri = $_SERVER['REQUEST_URI'] ?? '/';
$reqPath = parse_url($reqUri, PHP_URL_PATH) ?? '/';
$isIndexPath = (bool)preg_match('~^/index\.php/?$~', $reqPath);
$isHome      = $p === 'home';
$isGetOnly   = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
// 只允许「无任何查询参数」或「仅含 p=home」：排除 theme/page 等其他参数，
// 防止主题预览、分页被 301 吞掉参数。
$others      = $_GET;
unset($others['p']);
$noExtraArgs = $others === [];

if ($isIndexPath && $isHome && $isGetOnly && $noExtraArgs) {
    $base = base_url();
    header('Location: ' . ($base === '' ? '/' : $base . '/'), true, 301);
    exit;
}

/**
 * 取文章列表数据。
 * $where 由本文件内的固定片段拼接，不接受用户输入，配合参数化查询防注入。
 */
function post_list_data(string $where, array $params = [], int $per = 6): array
{
    $page  = max(1, (int)($_GET['page'] ?? 1));
    $total = (int)(DB::fetch("SELECT COUNT(*) AS c FROM posts p WHERE $where", $params)['c'] ?? 0);
    $pg    = paginate($total, $per, $page);
    $posts = DB::fetchAll(
        "SELECT p.*, c.name AS cat_name FROM posts p
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE $where ORDER BY p.created_at DESC LIMIT $per OFFSET " . (int)$pg['offset'],
        $params
    );
    return [$posts, $pg];
}

/** 渲染整页：layout 内部再按 $view 调用具体页面模板 */
function render_page(string $view, array $vars = []): void
{
    $vars['view'] = $view;
    theme_view('layout', $vars);
}

switch ($p) {

    /* ---------------- 访客自选主题（后台开启 theme_user_switch 后生效） ---------------- */
    case 'theme':
        $slug = is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '';
        if (setting('theme_user_switch', '0') === '1' && isset(theme_available()[$slug])) {
            $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            setcookie('theme_pref', $slug, [
                'expires'  => time() + 30 * 86400,
                'path'     => base_url() === '' ? '/' : base_url() . '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        // 只回跳本站路径，拒绝外部 Referer 造成的开放重定向
        $back = url('home');
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $refPath = is_string($referer) ? (string)(parse_url($referer, PHP_URL_PATH) ?? '') : '';
        $refQuery = is_string($referer) ? (string)(parse_url($referer, PHP_URL_QUERY) ?? '') : '';
        if ($refPath !== '' && str_starts_with($refPath, '/') && !str_starts_with($refPath, '//')) {
            $back = $refPath . ($refQuery !== '' ? '?' . $refQuery : '');
        }
        redirect($back);
        break;

    /* ---------------- 提交评论 ---------------- */
    case 'comment':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('home'));

        $pid  = (int)($_POST['post_id'] ?? 0);
        $back = $pid > 0 ? url('post', ['id' => $pid]) : url('home');

        if (!csrf_check()) {
            flash('表单校验失败，请重新提交。', 'error');
            redirect($back);
        }

        $targetPost = $pid > 0
            ? DB::fetch("SELECT id FROM posts WHERE id = ? AND status = 1", [$pid])
            : null;
        if (!$targetPost) {
            flash('文章不存在或未发布，无法评论。', 'error');
            redirect(url('home'));
        }

        // 同一会话 60 秒内最多成功提交 3 条
        $now   = time();
        $times = $_SESSION['comment_times'] ?? [];
        $times = array_values(array_filter((array)$times, static fn($t) => ($now - (int)$t) < 60));
        if (count($times) >= 3) {
            flash('评论提交过于频繁，请一分钟后再试。', 'error');
            redirect($back);
        }

        $author  = trim(is_string($_POST['author'] ?? null) ? $_POST['author'] : '');
        $email   = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
        $content = trim(is_string($_POST['content'] ?? null) ? $_POST['content'] : '');

        if ($author === '' || $content === '') {
            flash('昵称和评论内容不能为空。', 'error');
            redirect($back);
        }
        if (mb_strlen($author, 'UTF-8') > 50 || mb_strlen($content, 'UTF-8') > 1000) {
            flash('昵称最多 50 字，评论内容最多 1000 字。', 'error');
            redirect($back);
        }
        if ($email !== '' && (mb_strlen($email, 'UTF-8') > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            flash('邮箱格式不正确。', 'error');
            redirect($back);
        }
        // 蜜罐字段：真实用户看不到，机器人会填 —— 静默丢弃，不提示
        if (trim(is_string($_POST['website'] ?? null) ? $_POST['website'] : '') !== '') {
            flash('评论已提交，审核通过后显示。');
            redirect($back);
        }

        try {
            DB::execute(
                "INSERT INTO comments (post_id, author, email, content, status) VALUES (?, ?, ?, ?, 0)",
                [$pid, mb_substr($author, 0, 50, 'UTF-8'), $email, $content]
            );
        } catch (Throwable $e) {
            error_log('[php-blog-nav] 评论提交失败: ' . $e->getMessage());
            flash('评论提交失败，请稍后重试。', 'error');
            redirect($back);
        }

        $_SESSION['comment_times'] = array_merge($times, [$now]);
        flash('评论已提交，审核通过后显示。');
        redirect($back);
        break;

    /* ---------------- 文章详情 ---------------- */
    case 'post':
        $slug = trim(is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '');
        $id   = (int)($_GET['id'] ?? 0);

        $key   = $slug !== '' ? 'p.slug' : 'p.id';
        $value = $slug !== '' ? $slug : $id;

        $post = DB::fetch(
            "SELECT p.*, c.name AS cat_name, u.nickname AS author
             FROM posts p
             LEFT JOIN categories c ON c.id = p.category_id
             LEFT JOIN users u ON u.id = p.author_id
             WHERE $key = ? AND p.status = 1",
            [$value]
        );

        if (!$post) {
            http_response_code(404);
            render_page('notfound', [
                'title'       => '文章不存在',
                'description' => '这篇文章可能已被删除，或链接有误。',
            ]);
            break;
        }

        $id = (int)$post['id'];
        DB::execute("UPDATE posts SET views = views + 1 WHERE id = ?", [$id]);
        $post['views'] = (int)$post['views'] + 1;   // 与刚写入的自增保持一致

        $tags = DB::fetchAll(
            "SELECT t.* FROM tags t JOIN post_tags pt ON pt.tag_id = t.id WHERE pt.post_id = ?",
            [$id]
        );
        $comments = DB::fetchAll(
            "SELECT * FROM comments WHERE post_id = ? AND status = 1 ORDER BY created_at DESC",
            [$id]
        );

        render_page('post', [
            'post'     => $post,
            'postId'   => $id,
            'tags'     => $tags,
            'comments' => $comments,
            'pageTitle'=> $post['title'],
        ]);
        break;

    /* ---------------- 分类 ---------------- */
    case 'category':
        $cid = (int)($_GET['id'] ?? 0);
        $cat = DB::fetch("SELECT * FROM categories WHERE id = ?", [$cid]);
        if (!$cat) {
            http_response_code(404);
            render_page('notfound', ['title' => '分类不存在', 'description' => '该分类可能已被删除。']);
            break;
        }
        [$posts, $pg] = post_list_data('p.status = 1 AND p.category_id = ?', [$cid]);
        render_page('list', [
            'title' => '分类：' . $cat['name'],
            'posts' => $posts,
            'pg'    => $pg,
        ]);
        break;

    /* ---------------- 标签 ---------------- */
    case 'tag':
        $tid = (int)($_GET['id'] ?? 0);
        $tag = DB::fetch("SELECT * FROM tags WHERE id = ?", [$tid]);
        if (!$tag) {
            http_response_code(404);
            render_page('notfound', ['title' => '标签不存在', 'description' => '该标签可能已被删除。']);
            break;
        }
        [$posts, $pg] = post_list_data(
            'p.status = 1 AND EXISTS (SELECT 1 FROM post_tags pt WHERE pt.post_id = p.id AND pt.tag_id = ?)',
            [$tid]
        );
        render_page('list', [
            'title' => '标签：' . $tag['name'],
            'posts' => $posts,
            'pg'    => $pg,
        ]);
        break;

    /* ---------------- 搜索 ---------------- */
    case 'search':
        $q = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');

        if ($q === '') {
            [$posts, $pg] = post_list_data('p.status = 1');
            render_page('list', ['title' => '搜索', 'posts' => $posts, 'pg' => $pg]);
            break;
        }

        $like = '%' . $q . '%';
        [$posts, $pg] = post_list_data(
            'p.status = 1 AND (p.title LIKE ? OR p.content LIKE ?)',
            [$like, $like]
        );
        $searchLinks = DB::fetchAll(
            "SELECT l.id, l.name, l.url, l.icon, l.description, c.name AS cat_name
             FROM nav_links l LEFT JOIN nav_categories c ON c.id = l.category_id
             WHERE l.status = 1 AND (l.name LIKE ? OR l.description LIKE ?)
             ORDER BY l.clicks DESC LIMIT 12",
            [$like, $like]
        );

        render_page('list', [
            'title'       => '搜索结果：' . $q,
            'posts'       => $posts,
            'pg'          => $pg,
            'searchLinks' => $searchLinks,
            'query'       => $q,
        ]);
        break;

    /* ---------------- 网址导航 ---------------- */
    case 'nav':
        $groups = DB::fetchAll("SELECT * FROM nav_categories ORDER BY sort_order, id");
        // 一次取回全部链接后在内存分组，替代「每个分类查一次」的 N+1
        $allItems = DB::fetchAll("SELECT * FROM nav_links WHERE status = 1 ORDER BY sort_order, id");
        $byCat = [];
        foreach ($allItems as $item) {
            $byCat[(int)$item['category_id']][] = $item;
        }
        render_page('nav', ['groups' => $groups, 'byCat' => $byCat, 'title' => '网址导航']);
        break;

    /* ---------------- 归档（按年月） ---------------- */
    case 'archive':
        $rows = DB::fetchAll(
            "SELECT p.id, p.title, p.slug, p.created_at, p.views, c.name AS cat_name
             FROM posts p LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.status = 1 ORDER BY p.created_at DESC"
        );
        $archive = [];
        foreach ($rows as $row) {
            $archive[substr((string)$row['created_at'], 0, 7)][] = $row;
        }
        render_page('archive', ['title' => '文章归档', 'archive' => $archive, 'total' => count($rows)]);
        break;

    /* ---------------- 分类索引 ---------------- */
    case 'categories':
        $cats = DB::fetchAll(
            "SELECT c.*, COALESCE(pc.cnt, 0) AS cnt FROM categories c
             LEFT JOIN (SELECT category_id, COUNT(*) AS cnt FROM posts WHERE status = 1 GROUP BY category_id) pc
                    ON pc.category_id = c.id
             ORDER BY c.sort_order, c.id"
        );
        render_page('categories', ['title' => '分类', 'cats' => $cats]);
        break;

    /* ---------------- 标签索引 ---------------- */
    case 'tags':
        $tags = DB::fetchAll(
            "SELECT t.*, COUNT(p.id) AS cnt FROM tags t
             LEFT JOIN post_tags pt ON pt.tag_id = t.id
             LEFT JOIN posts p ON p.id = pt.post_id AND p.status = 1
             GROUP BY t.id ORDER BY cnt DESC, t.id"
        );
        render_page('tags', ['title' => '标签', 'tags' => $tags]);
        break;

    /* ---------------- 说说 ---------------- */
    case 'essay':
        $page  = max(1, (int)($_GET['page'] ?? 1));
        $per   = 20;
        $total = (int)(DB::fetch("SELECT COUNT(*) AS c FROM moments WHERE status = 1")['c'] ?? 0);
        $pg    = paginate($total, $per, $page);
        $moments = DB::fetchAll(
            "SELECT * FROM moments WHERE status = 1 ORDER BY created_at DESC, id DESC LIMIT $per OFFSET " . (int)$pg['offset']
        );
        render_page('essay', ['title' => '说说', 'moments' => $moments, 'pg' => $pg]);
        break;

    /* ---------------- 自定义页 ---------------- */
    case 'page':
        $slug = trim(is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '');
        $customPage = $slug !== ''
            ? DB::fetch("SELECT * FROM pages WHERE slug = ? AND status = 1", [$slug])
            : null;
        if (!$customPage) {
            http_response_code(404);
            render_page('notfound', ['title' => '页面不存在', 'description' => '这个页面可能已被删除，或链接有误。']);
            break;
        }
        render_page('page', ['title' => $customPage['title'], 'customPage' => $customPage]);
        break;

    /* ---------------- 友链申请（提交后待审） ---------------- */
    case 'link-apply':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('nav'));
        if (!csrf_check()) {
            flash('表单校验失败，请重新提交。', 'error');
            redirect(url('nav'));
        }
        if (setting('az_friend_apply', '1') !== '1') {
            flash('友链申请暂未开放。', 'error');
            redirect(url('nav'));
        }
        $now   = time();
        $times = array_values(array_filter((array)($_SESSION['link_apply_times'] ?? []),
            static fn($t) => ($now - (int)$t) < 3600));
        if (count($times) >= 3) {
            flash('申请提交过于频繁，请一小时后再试。', 'error');
            redirect(url('nav'));
        }
        $name    = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
        $linkUrl = trim(is_string($_POST['url'] ?? null) ? $_POST['url'] : '');
        $desc    = trim(is_string($_POST['description'] ?? null) ? $_POST['description'] : '');
        $contact = trim(is_string($_POST['contact'] ?? null) ? $_POST['contact'] : '');
        $catId   = (int)($_POST['category_id'] ?? 0);
        // 蜜罐：静默丢弃
        if (trim(is_string($_POST['website'] ?? null) ? $_POST['website'] : '') !== '') {
            flash('申请已提交，审核通过后显示。');
            redirect(url('nav'));
        }
        if ($name === '' || mb_strlen($name, 'UTF-8') > 100
            || mb_strlen($linkUrl, 'UTF-8') > 500
            || validate_url($linkUrl) === ''
            || mb_strlen($desc, 'UTF-8') > 255 || mb_strlen($contact, 'UTF-8') > 100) {
            flash('请填写站点名称与合法的 http(s) 地址（不超过 500 字），简介不超过 255 字。', 'error');
            redirect(url('nav'));
        }
        $cat = $catId > 0 ? DB::fetch("SELECT id FROM nav_categories WHERE id = ?", [$catId]) : null;
        if (!$cat) {
            $cat = DB::fetch("SELECT id FROM nav_categories ORDER BY sort_order, id LIMIT 1");
        }
        if (!$cat) {
            flash('暂无可申请的分类，请联系站长。', 'error');
            redirect(url('nav'));
        }
        $dup = DB::fetch("SELECT id FROM nav_links WHERE url = ?", [$linkUrl]);
        if ($dup) {
            flash('该网址已在导航中或正在审核。', 'error');
            redirect(url('nav'));
        }
        try {
            DB::execute(
                "INSERT INTO nav_links (category_id, name, url, description, icon, sort_order, status, contact)
                 VALUES (?, ?, ?, ?, '', 999, 0, ?)",
                [(int)$cat['id'], $name, $linkUrl, $desc, $contact]
            );
        } catch (Throwable $e) {
            error_log('[php-blog-nav] 友链申请失败: ' . $e->getMessage());
            flash('申请提交失败，请稍后重试。', 'error');
            redirect(url('nav'));
        }
        $_SESSION['link_apply_times'] = array_merge($times, [$now]);
        cache_flush();
        flash('申请已提交，审核通过后显示。');
        redirect(url('nav'));
        break;

    /* ---------------- 本地搜索索引（JSON，前端即时过滤） ---------------- */
    case 'search-index':
        $items = cache_remember('search-index:v1', 300, function () {
            $posts = DB::fetchAll(
                "SELECT p.title, p.slug, p.excerpt, p.created_at, c.name AS cat_name
                 FROM posts p LEFT JOIN categories c ON c.id = p.category_id
                 WHERE p.status = 1 ORDER BY p.created_at DESC LIMIT 500"
            );
            $out = [];
            foreach ($posts as $post) {
                $out[] = [
                    'title' => $post['title'],
                    'url'   => url('post', ['slug' => $post['slug']]),
                    'desc'  => trim((string)($post['excerpt'] ?? '')),
                    'cat'   => (string)($post['cat_name'] ?? ''),
                    'date'  => substr((string)$post['created_at'], 0, 10),
                ];
            }
            return $out;
        });
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        break;

    /* ---------------- 关于 ---------------- */
    case 'about':
        render_page('about', ['title' => '关于本站']);
        break;

    /* ---------------- 首页 ---------------- */
    case 'home':
    default:
        [$posts, $pg] = post_list_data('p.status = 1');
        render_page('list', [
            'title'        => '最新文章',
            'posts'        => $posts,
            'pg'           => $pg,
            'showFeatured' => true,
        ]);
        break;
}
