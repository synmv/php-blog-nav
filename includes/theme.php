<?php
/**
 * 主题系统：发现、解析、渲染
 *
 * 目录约定
 *   themes/_base/            骨架：结构与组件模板，所有主题的兜底层
 *   themes/<slug>/theme.json 元信息（名称/版本/能力声明）
 *   themes/<slug>/tokens.css 设计令牌（颜色/圆角/字体），换肤主要改这里
 *   themes/<slug>/theme.css  可选：装饰性样式（渐变、纹理）
 *   themes/<slug>/layout/*   可选：覆盖 _base 中同名模板
 *   themes/<slug>/assets/*   主题私有资源
 *
 * 解析优先级（theme_current）
 *   1. 管理员预览 ?theme=xxx（仅登录态）
 *   2. 访客偏好 Cookie theme_pref（需后台开关 theme_user_switch=1）
 *   3. 站点默认 settings.theme
 *   4. 回退：第一个可用主题
 */

require_once __DIR__ . '/functions.php';

const THEME_BASE = '_base';

/** 扫描可用主题（读 theme.json，跳过骨架层） */
function theme_available(): array
{
    static $list = null;
    if ($list !== null) return $list;

    $list = [];
    $dir = dirname(__DIR__) . '/themes';
    foreach (glob($dir . '/*/theme.json') ?: [] as $jsonFile) {
        $slug = basename(dirname($jsonFile));
        if ($slug === THEME_BASE) continue;
        $meta = json_decode((string)@file_get_contents($jsonFile), true);
        if (!is_array($meta) || empty($meta['name'])) continue;
        $meta['slug'] = $slug;
        $list[$slug] = $meta;
    }
    // 稳定排序，避免目录顺序影响默认值
    ksort($list);
    return $list;
}

/** 当前生效主题 slug */
function theme_current(): string
{
    static $cur = null;
    if ($cur !== null) return $cur;

    $dirs = theme_available();

    // 1) 管理员预览：只对已登录用户生效，不影响访客
    if (is_string($_GET['theme'] ?? null) && $_GET['theme'] !== '' && !empty($_SESSION['user_id'])) {
        $slug = $_GET['theme'];
        if (isset($dirs[$slug])) {
            return $cur = $slug;
        }
    }

    // 2) 访客偏好
    if (setting('theme_user_switch', '0') === '1') {
        $pref = (string)($_COOKIE['theme_pref'] ?? '');
        if (isset($dirs[$pref])) {
            return $cur = $pref;
        }
    }

    // 3) 站点默认
    $site = setting('theme', '');
    if ($site !== '' && isset($dirs[$site])) {
        return $cur = $site;
    }

    // 4) 回退：优先内置默认主题，避免老站点未执行升级 SQL 时按字母序落到别的主题
    if (isset($dirs['naturalist'])) {
        return $cur = 'naturalist';
    }
    $first = array_key_first($dirs);
    return $cur = $first !== null ? (string)$first : THEME_BASE;
}

/** 主题目录绝对路径 */
function theme_dir(string $slug = ''): string
{
    $slug = $slug !== '' ? $slug : theme_current();
    return dirname(__DIR__) . '/themes/' . $slug;
}

/** 主题能力声明：用于骨架层按能力降级，避免主题缺能力时布局塌陷 */
/**
 * 主题声明的默认明暗模式（theme.json 的 default_mode: dark|light）。
 * 未声明时返回空串，表示跟随系统偏好。声明后，用户无手动偏好时
 * 按主题默认渲染，避免「主题本是暗色、切换按钮却以为当前是浅色」
 * 导致第一次点击无反应的错位。
 */
function theme_default_mode(): string
{
    $dirs = theme_available();
    $mode = $dirs[theme_current()]['default_mode'] ?? '';
    return in_array($mode, ['dark', 'light'], true) ? $mode : '';
}

/**
 * 页面 <title> 与 meta description：优先用控制器传入的
 * pageTitle/title/description（文章页用摘要），首页与无标题时
 * 回退为站名 + 站点描述。$suffix 为主题品牌后缀（如 FIRETECH）。
 *
 * @return array{title:string, description:string}
 */
function theme_head_meta(array $vars, string $siteName, string $suffix = ''): array
{
    $isHome = !empty($vars['showFeatured']);
    $page = '';
    foreach (['pageTitle', 'title'] as $key) {
        if (!empty($vars[$key]) && is_string($vars[$key])) { $page = trim($vars[$key]); break; }
    }
    $brand = $siteName . ($suffix !== '' ? ' ' . $suffix : '');
    $title = (!$isHome && $page !== '' && $page !== $siteName)
        ? $page . ' - ' . $brand
        : $brand . ' - 博客与网址导航';

    $desc = '';
    if (!empty($vars['description']) && is_string($vars['description'])) {
        $desc = trim($vars['description']);
    } elseif (!empty($vars['post']) && is_array($vars['post'])) {
        $desc = trim((string)($vars['post']['excerpt'] ?? ''));
        if ($desc === '') $desc = excerpt((string)($vars['post']['content'] ?? ''), 120);
    }
    if ($desc === '') $desc = setting('site_desc', '');
    return ['title' => $title, 'description' => $desc];
}

function theme_supports(string $cap): bool
{
    $dirs = theme_available();
    $cur  = theme_current();
    if ($cur === THEME_BASE) return true;
    $supports = $dirs[$cur]['supports'] ?? [];
    return !empty($supports[$cap]);
}

/**
 * 渲染主题模板：当前主题优先，_base 兜底。
 * 因此主题只需覆盖想改的部分，未覆盖的自动继承骨架——
 * 这也是「主题写一半也不会白屏」的保证。
 */
function theme_view(string $name, array $vars = []): void
{
    $candidates = [];
    if (theme_current() !== THEME_BASE) {
        $candidates[] = theme_dir() . '/layout/' . $name . '.php';
    }
    $candidates[] = theme_dir(THEME_BASE) . '/layout/' . $name . '.php';

    foreach ($candidates as $file) {
        if (is_file($file)) {
            extract($vars, EXTR_SKIP);
            include $file;
            return;
        }
    }
    // 模板缺失时的兜底提示（不应出现在正常部署中）
    if (!headers_sent()) http_response_code(500);
    echo '<div style="padding:24px;font:15px/1.7 system-ui;color:#9c4a43">'
        . '主题模板缺失：' . e($name) . '（请检查 themes/' . e(theme_current()) . '/layout/ 与 themes/_base/layout/）</div>';
}

/** 主题资源 URL：当前主题优先、_base 兜底，附带 mtime 版本号 */
function theme_asset(string $rel): string
{
    $rel = ltrim($rel, '/');
    $cur = theme_dir() . '/' . $rel;
    $abs = is_file($cur) ? $cur : theme_dir(THEME_BASE) . '/' . $rel;

    $root = str_replace('\\', '/', dirname(__DIR__));
    $path = str_replace('\\', '/', $abs);
    if (str_starts_with($path, $root)) {
        $path = substr($path, strlen($root));
    }
    $ver = is_file($abs) ? filemtime($abs) : 0;
    return base_url() . $path . ($ver ? '?v=' . $ver : '');
}

/** 前台需要的三个样式表（骨架 → 令牌 → 皮肤），按层叠顺序返回 */
function theme_stylesheets(): array
{
    $links = [asset_url('assets/css/style.css')];
    $links[] = theme_asset('tokens.css');
    if (is_file(theme_dir() . '/theme.css')) {
        $links[] = theme_asset('theme.css');
    }
    return $links;
}

/** 主题私有资源 URL（不存在时返回空串，供模板判断） */
function theme_media(string $rel): string
{
    $rel = ltrim($rel, '/');
    $abs = theme_dir() . '/' . $rel;
    if (!is_file($abs)) return '';
    return theme_asset($rel);
}

/**
 * 主题选项（第 2 期）：主题在 theme.json 的 options 中声明字段，
 * 值存 settings 表（键带主题前缀如 az_，切回旧主题不污染）。
 * 后台设置页按声明自动渲染表单；模板侧用本函数读取。
 */
function theme_options_declared(string $slug = ''): array
{
    $dirs = theme_available();
    $slug = $slug !== '' ? $slug : theme_current();
    $opts = $dirs[$slug]['options'] ?? [];
    return is_array($opts) ? $opts : [];
}

function theme_option(string $key, string $default = ''): string
{
    $declared = theme_options_declared();
    if ($default === '' && isset($declared[$key]['default'])) {
        $default = (string)$declared[$key]['default'];
    }
    return setting($key, $default);
}

/** JSON 型选项（菜单/社交链接）：解析失败返回空数组，绝不抛错 */
function theme_option_json(string $key): array
{
    $raw = trim(theme_option($key));
    if ($raw === '') return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}
