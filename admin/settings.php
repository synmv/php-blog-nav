<?php
/**
 * 站点设置（含站外接入 API 令牌管理）
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';
require_once __DIR__ . '/_layout.php';
require_login();

$keys = [
    'site_name'     => '站点名称',
    'site_url'      => '站点主域名',
    'site_desc'     => '站点描述',
    'about_title'   => '关于页标题',
    'about_content' => '关于页正文（支持 HTML / Markdown）',
    'keywords'      => '关键词',
    'footer_text'   => '页脚文字',
    'home_cover'    => '首页封面图片 URL',
];

// 各设置项的服务端长度上限（字符）：与 settings.value 的 TEXT 容量（65535 字节）匹配，
// 防止超长内容在 MySQL 严格模式下写库报错；about_content 按最坏 4 字节/字符留足余量。
$keyLimits = [
    'site_name'     => 100,
    'site_url'      => 200,
    'site_desc'     => 255,
    'about_title'   => 200,
    'about_content' => 15000,
    'keywords'      => 255,
    'footer_text'   => 500,
    'home_cover'    => 500,
];

$formAction = is_string($_POST['form_action'] ?? null) ? $_POST['form_action'] : 'save_settings';
$newToken   = '';   // 仅在本次生成后展示一次

/**
 * 上传首页封面：逻辑复用 includes/functions.php 的 save_uploaded_image()。
 * 成功返回相对路径；未上传返回 null；失败时提示并跳转。
 */
function settings_upload_home_cover(): ?string
{
    $res = save_uploaded_image('home_cover_file', 'home-cover', 2 * 1024 * 1024);
    if ($res['status'] === 'error') {
        flash($res['error'], 'error');
        redirect(admin_url('settings.php'));
    }
    return $res['status'] === 'ok' ? $res['path'] : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash('表单校验失败。', 'error');
        redirect(admin_url('settings.php'));
    }

    // 动作白名单：未知 form_action 直接拒绝，绝不 fallthrough 到通用保存
    // （旧实现会把全部站点设置用空串覆盖，还提示保存成功）。
    $knownActions = ['save_settings', 'token_generate', 'token_revoke', 'api_save', 'theme_save', 'theme_options_save'];
    if (!in_array($formAction, $knownActions, true)) {
        flash('未知的操作，已取消。', 'error');
        redirect(admin_url('settings.php'));
    }

    if ($formAction === 'save_settings') {
        $uploaded = settings_upload_home_cover();
        if ($uploaded !== null) {
            $_POST['home_cover'] = $uploaded;
        }
        // 先收集并全部校验，再统一写入（事务），避免校验失败时部分保存
        $values = [];
        foreach ($keys as $key => $label) {
            $raw = $_POST[$key] ?? '';
            if (!is_string($raw)) {
                flash('提交内容格式不正确，已取消保存。', 'error');
                redirect(admin_url('settings.php'));
            }
            $val = trim($raw);
            if (isset($keyLimits[$key])) {
                $lenErr = text_len_error($val, (int)$keyLimits[$key], $label);
                if ($lenErr !== '') {
                    flash($lenErr, 'error');
                    redirect(admin_url('settings.php'));
                }
            }
            if ($key === 'site_url' && $val !== '') {
                $val = validate_site_domain($val);
                if ($val === '') {
                    flash('站点主域名格式无效，请输入合法的 http(s) 地址（例如 https://www.example.com）。', 'error');
                    redirect(admin_url('settings.php'));
                }
            }
            if ($key === 'home_cover' && $val !== '' && validate_media_src($val) === '') {
                flash('首页封面图片地址不合法，请使用 http(s) 地址或站内相对路径。', 'error');
                redirect(admin_url('settings.php'));
            }
            $values[$key] = $val;
        }
        DB::begin();
        try {
            foreach ($values as $key => $val) {
                DB::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                    [$key, $val]
                );
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            error_log('[php-blog-nav] 站点设置保存失败: ' . $e->getMessage());
            flash('站点设置保存失败，请稍后重试。', 'error');
            redirect(admin_url('settings.php'));
        }
        flash('站点设置已保存。');
        cache_flush();
        redirect(admin_url('settings.php'));
    }

    if ($formAction === 'token_generate') {
        // 令牌只存哈希，明文仅本次展示
        $plain = bin2hex(random_bytes(24));
        DB::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('api_token_hash', ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [password_hash($plain, PASSWORD_DEFAULT)]
        );
        // 明文存入一次性 session，重定向后展示，随即销毁
        $_SESSION['api_token_plain'] = $plain;
        flash('API 令牌已生成，请立即复制保存（页面刷新后不再显示）。');
        redirect(admin_url('settings.php', ['new_token' => '1']));
    }

    if ($formAction === 'token_revoke') {
        DB::execute("DELETE FROM settings WHERE `key` = 'api_token_hash'");
        DB::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('api_enabled', '0')
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)"
        );
        flash('API 令牌已撤销，站外接入已同时停用。重新生成令牌后需手动启用。', 'success');
        redirect(admin_url('settings.php'));
    }

    // 站外接入配置：启用开关 + 接入名称（保存后立即生效）
    if ($formAction === 'api_save') {
        $apiName = trim(is_string($_POST['api_name'] ?? null) ? $_POST['api_name'] : '');
        if (mb_strlen($apiName, 'UTF-8') > 50) {
            flash('接入名称不能超过 50 个字符。', 'error');
            redirect(admin_url('settings.php'));
        }
        $enabled = (($_POST['api_enabled'] ?? '') === '1') ? '1' : '0';
        if ($enabled === '1' && setting('api_token_hash', '') === '') {
            flash('启用站外接入前，请先生成 API 令牌。', 'error');
            redirect(admin_url('settings.php'));
        }
        DB::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('api_enabled', ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [$enabled]
        );
        DB::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('api_name', ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [$apiName]
        );
        flash($enabled === '1' ? '站外接入已启用，配置已生效。' : '站外接入已停用，配置已保存。');
        redirect(admin_url('settings.php'));
    }

    // 外观：切换主题 + 是否允许访客自选
    if ($formAction === 'theme_save') {
        $themes = theme_available();
        $slug   = is_string($_POST['theme'] ?? null) ? $_POST['theme'] : '';
        if (!isset($themes[$slug])) {
            flash('所选主题不存在或已被移除，请重新选择。', 'error');
            redirect(admin_url('settings.php'));
        }
        $switch = (($_POST['theme_user_switch'] ?? '') === '1') ? '1' : '0';
        foreach (['theme' => $slug, 'theme_user_switch' => $switch] as $k => $v) {
            DB::execute(
                "INSERT INTO settings (`key`, `value`) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                [$k, $v]
            );
        }
        cache_flush();   // 主题变了，清掉侧栏/统计等缓存
        flash('外观已更新为「' . $themes[$slug]['name'] . '」。');
        redirect(admin_url('settings.php'));
    }

    // 主题选项：按当前主题 theme.json 的 options 声明校验并保存（az_ 等前缀键）
    if ($formAction === 'theme_options_save') {
        $declared = theme_options_declared(setting('theme', ''));
        if (!$declared) {
            flash('当前主题没有可配置的选项。', 'error');
            redirect(admin_url('settings.php'));
        }
        $values = [];
        foreach ($declared as $key => $opt) {
            $type = (string)($opt['type'] ?? 'text');
            if ($type === 'switch') {
                $values[$key] = (($_POST[$key] ?? '') === '1') ? '1' : '0';
                continue;
            }
            $raw = $_POST[$key] ?? '';
            if (!is_string($raw)) {
                flash('提交内容格式不正确，已取消保存。', 'error');
                redirect(admin_url('settings.php'));
            }
            $val = trim($raw);
            if ($type === 'url' && $val !== '' && validate_media_src($val) === '') {
                flash('「' . ($opt['label'] ?? $key) . '」地址不合法，请使用 http(s) 地址或站内相对路径。', 'error');
                redirect(admin_url('settings.php'));
            }
            if ($type === 'json' && $val !== '') {
                $data = json_decode($val, true);
                if (!is_array($data)) {
                    flash('「' . ($opt['label'] ?? $key) . '」不是合法 JSON，已取消保存。', 'error');
                    redirect(admin_url('settings.php'));
                }
                foreach ($data as $item) {
                    $itemUrl = is_array($item) && is_string($item['url'] ?? null) ? trim($item['url']) : '';
                    $itemLabel = is_array($item) && is_string($item['label'] ?? null) ? trim($item['label']) : '';
                    $okUrl = $itemUrl !== '' && (validate_url($itemUrl) !== ''
                        || (str_starts_with($itemUrl, '/') && !str_starts_with($itemUrl, '//'))
                        || str_starts_with($itemUrl, '?'));
                    if ($itemLabel === '' || !$okUrl) {
                        flash('「' . ($opt['label'] ?? $key) . '」每项需包含 label 与合法 url，已取消保存。', 'error');
                        redirect(admin_url('settings.php'));
                    }
                }
                $val = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $maxLen = $type === 'textarea' || $type === 'json' ? 4000 : 500;
            if (mb_strlen($val, 'UTF-8') > $maxLen) {
                flash('「' . ($opt['label'] ?? $key) . '」内容过长。', 'error');
                redirect(admin_url('settings.php'));
            }
            $values[$key] = $val;
        }
        DB::begin();
        try {
            foreach ($values as $key => $val) {
                DB::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                    [$key, $val]
                );
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            error_log('[php-blog-nav] 主题选项保存失败: ' . $e->getMessage());
            flash('主题选项保存失败，请稍后重试。', 'error');
            redirect(admin_url('settings.php'));
        }
        cache_flush();
        flash('主题选项已保存。');
        redirect(admin_url('settings.php'));
    }

    // 已知动作均在上方分支内 redirect 结束；走到这里说明逻辑遗漏，安全拒绝
    flash('未知的操作，已取消。', 'error');
    redirect(admin_url('settings.php'));
}

$defaults = about_defaults();
$values = [];
foreach ($keys as $key => $label) {
    // 关于页两个新 key 在老站点数据库中不存在，用共享默认值回填表单，
    // 避免用户一保存就把空串写进去（前台虽有兜底，但后台应显示一致）。
    $values[$key] = setting($key, $defaults[$key] ?? '');
}
$coverSrc = media_url($values['home_cover'] ?? '');
$hasToken = setting('api_token_hash', '') !== '';
$apiEnabled = setting('api_enabled', '0') === '1';
$apiName = setting('api_name', '');
$endpoint = base_url() . '/api.php';

// 外观：可用主题与当前选择
$themes       = theme_available();
$currentTheme = setting('theme', '');
if (!isset($themes[$currentTheme])) {
    $currentTheme = theme_current();
}
$userSwitch = setting('theme_user_switch', '0') === '1';

// 生成后重定向携带标识，从 session 取出一次性明文
$flash = flash_get();
if (!empty($_GET['new_token']) && !empty($_SESSION['api_token_plain'])) {
    $newToken = $_SESSION['api_token_plain'];
    unset($_SESSION['api_token_plain']);
}

admin_header('站点设置');
?>
<?php if ($flash): ?>
  <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>

<div class="panel" style="max-width:760px">
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="form_action" value="save_settings">
    <?php foreach ($keys as $key => $label): ?>
      <?php $maxLen = (int)($keyLimits[$key] ?? 0); ?>
      <label><?= e($label) ?></label>
      <?php if ($key === 'about_content'): ?>
        <textarea name="<?= $key ?>" rows="18" spellcheck="false"<?= $maxLen > 0 ? ' maxlength="' . $maxLen . '"' : '' ?> style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13px;line-height:1.6"><?= e($values[$key]) ?></textarea>
        <p class="muted">与文章正文同一套渲染逻辑：可直接写 HTML，也可用 Markdown（<code>## 标题</code>、<code>- 列表</code>、<code>**粗体**</code>、<code>[链接](url)</code>、<code>`行内代码`</code>）。目录树与流程图请放进三个反引号围栏的代码块内，以保持等宽对齐、边框不被折行破坏。</p>
      <?php elseif ($key === 'site_desc' || $key === 'footer_text'): ?>
        <textarea name="<?= $key ?>" rows="3"<?= $maxLen > 0 ? ' maxlength="' . $maxLen . '"' : '' ?>><?= e($values[$key]) ?></textarea>
      <?php else: ?>
        <input name="<?= $key ?>" value="<?= e($values[$key]) ?>"<?= $maxLen > 0 ? ' maxlength="' . $maxLen . '"' : '' ?>>
      <?php endif; ?>
      <?php endforeach; ?>
      <label>或上传封面图片</label>
      <input type="file" name="home_cover_file" accept="image/jpeg,image/png,image/gif,image/webp">
      <p class="muted">支持 JPG / PNG / GIF / WebP，最大 2 MB。清空上方 URL 并保存即可恢复内置插画。</p>
      <?php if ($coverSrc !== ''): ?>
        <p class="muted">当前封面预览：</p>
        <img src="<?= e($coverSrc) ?>" alt="首页封面预览" style="max-width:260px;max-height:140px;border:1px solid var(--line);border-radius:4px;display:block;margin-top:8px">
      <?php else: ?>
        <p class="muted">当前使用内置图鉴插画（首页右上角）。</p>
      <?php endif; ?>
    <div class="form-actions"><button type="submit" class="btn-primary">保存设置</button></div>
  </form>
</div>

<div class="panel" style="max-width:760px;margin-top:20px">
  <h3 style="margin-top:0;color:var(--green)">🎨 外观主题</h3>
  <p class="muted">选择前台主题。主题只作用于显示层，不修改文章、分类、网址等任何数据，切换后可随时换回。</p>

  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="form_action" value="theme_save">

    <?php if (!$themes): ?>
      <p class="muted">未检测到任何主题，请检查 <code>themes/</code> 目录。</p>
    <?php else: ?>
      <div class="theme-grid">
        <?php foreach ($themes as $slug => $t): ?>
          <label class="theme-card <?= $slug === $currentTheme ? 'is-active' : '' ?>">
            <input type="radio" name="theme" value="<?= e($slug) ?>" <?= $slug === $currentTheme ? 'checked' : '' ?>>
            <span class="theme-name"><?= e($t['name']) ?></span>
            <span class="theme-ver">v<?= e($t['version'] ?? '1.0.0') ?></span>
            <span class="theme-desc"><?= e($t['description'] ?? '') ?></span>
            <span class="theme-caps">
              <?php if (!empty($t['supports']['dark_mode'])): ?><em>暗色</em><?php endif; ?>
              <?php if (!empty($t['supports']['sidebar'])): ?><em>侧栏</em><?php endif; ?>
              <?php if (!empty($t['supports']['featured_nav'])): ?><em>精选导航</em><?php endif; ?>
              <?php if (empty($t['supports']['home_cover'])): ?><em>无封面</em><?php endif; ?>
            </span>
          </label>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <label style="display:flex;align-items:flex-start;gap:8px;font-weight:400;margin-top:16px">
      <input type="checkbox" name="theme_user_switch" value="1" style="width:auto;margin-top:4px" <?= $userSwitch ? 'checked' : '' ?>>
      <span>允许访客自选主题<br><span class="muted" style="font-size:12.5px">开启后按 Cookie 记住 30 天；关闭则所有访客统一使用上方所选主题。</span></span>
    </label>

    <div class="form-actions">
      <button type="submit" class="btn-primary btn-sm">保存外观</button>
      <a class="btn-ghost btn-sm" href="<?= e(url('home', ['theme' => $currentTheme])) ?>" target="_blank" rel="noopener">预览前台</a>
    </div>
  </form>
</div>

<?php $declaredOptions = theme_options_declared($currentTheme); ?>
<?php if ($declaredOptions): ?>
<div class="panel" style="max-width:760px;margin-top:20px">
  <h3 style="margin-top:0;color:var(--green)">🧩 主题选项 · <?= e($themes[$currentTheme]['name'] ?? $currentTheme) ?></h3>
  <p class="muted">以下选项由当前主题声明，保存在站点设置中；切换到其他主题不会丢失。</p>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="form_action" value="theme_options_save">
    <?php foreach ($declaredOptions as $key => $opt): ?>
      <?php $type = (string)($opt['type'] ?? 'text'); $val = setting($key, (string)($opt['default'] ?? '')); ?>
      <?php if ($type === 'switch'): ?>
        <label style="display:flex;align-items:flex-start;gap:8px;font-weight:400;margin-top:14px">
          <input type="checkbox" name="<?= e($key) ?>" value="1" style="width:auto;margin-top:4px" <?= $val === '1' ? 'checked' : '' ?>>
          <span><?= e($opt['label'] ?? $key) ?><?php if (!empty($opt['help'])): ?><br><span class="muted" style="font-size:12.5px"><?= e($opt['help']) ?></span><?php endif; ?></span>
        </label>
      <?php else: ?>
        <label><?= e($opt['label'] ?? $key) ?></label>
        <?php if ($type === 'textarea' || $type === 'json'): ?>
          <textarea name="<?= e($key) ?>" rows="<?= $type === 'json' ? 4 : 3 ?>" spellcheck="false"<?= $type === 'json' ? ' style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px"' : '' ?>><?= e($val) ?></textarea>
        <?php else: ?>
          <input name="<?= e($key) ?>" value="<?= e($val) ?>">
        <?php endif; ?>
        <?php if (!empty($opt['help'])): ?><p class="muted"><?= e($opt['help']) ?></p><?php endif; ?>
      <?php endif; ?>
    <?php endforeach; ?>
    <div class="form-actions"><button type="submit" class="btn-primary btn-sm">保存主题选项</button></div>
  </form>
</div>
<?php endif; ?>

<div class="panel" style="max-width:760px;margin-top:20px">
  <h3 style="margin-top:0;color:var(--green)">🔌 站外接入</h3>
  <p class="muted">允许 WorkBuddy 或其他外部工具，通过令牌向本站推送文章与网址。令牌仅以哈希形式保存，明文不会再次显示。</p>

  <div class="api-endpoint">
    <span>接口地址</span>
    <code id="api-endpoint"><?= e($endpoint) ?></code>
  </div>

  <form method="post" style="margin-top:16px">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="form_action" value="api_save">
    <div class="row">
      <div>
        <label>接入名称（备注，选填）</label>
        <input name="api_name" value="<?= e($apiName) ?>" placeholder="例如：WorkBuddy 内容推送" maxlength="50">
      </div>
      <div>
        <label>启用状态</label>
        <select name="api_enabled">
          <option value="0" <?= $apiEnabled ? '' : 'selected' ?>>停用</option>
          <option value="1" <?= $apiEnabled ? 'selected' : '' ?>>启用</option>
        </select>
      </div>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn-primary btn-sm">保存接入配置</button>
    </div>
  </form>

  <div class="api-status-bar" style="margin-top:16px">
    <div class="token-status <?= $apiEnabled ? 'ok' : 'off' ?>"><?= $apiEnabled ? '● 已启用' : '○ 已停用' ?> · <?= $hasToken ? '令牌已配置' : '尚未生成令牌' ?></div>
    <?php if ($apiName !== ''): ?><p class="muted" style="margin:6px 0 0">当前接入：<?= e($apiName) ?></p><?php endif; ?>
  </div>

  <?php if ($newToken !== ''): ?>
    <div class="token-view">
      <div class="token-label">✅ 新令牌（仅显示一次，请立即复制）</div>
      <code id="api-token"><?= e($newToken) ?></code>
      <button type="button" class="btn-ghost btn-sm" onclick="copyApiToken(this)">复制令牌</button>
    </div>
  <?php endif; ?>

  <div class="api-actions">
    <form method="post" class="action-form" data-confirm="重新生成会使旧令牌立即失效，确定吗？">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="form_action" value="token_generate">
      <button type="submit" class="btn-primary btn-sm"><?= $hasToken ? '重新生成令牌' : '生成 API 令牌' ?></button>
    </form>
    <?php if ($hasToken): ?>
      <form method="post" class="action-form" data-confirm="撤销后所有站外接入将立即失效，确定吗？">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="form_action" value="token_revoke">
        <button type="submit" class="btn-ghost btn-sm danger">撤销令牌</button>
      </form>
    <?php endif; ?>
  </div>

  <details class="api-docs" <?= $newToken !== '' ? 'open' : '' ?>>
    <summary>接口说明与调用示例</summary>
    <h4>鉴权</h4>
    <p>在请求头带 <code>Authorization: Bearer &lt;令牌&gt;</code>，或 <code>X-API-Token: &lt;令牌&gt;</code>，也可在 JSON 请求体里放 <code>token</code> 字段。仅接受 POST。</p>

    <h4>可用动作（action）</h4>
    <table class="data-table" data-plain>
      <thead><tr><th>action</th><th>作用</th><th>主要参数</th></tr></thead>
      <tbody>
        <tr><td><code>ping</code></td><td>测试令牌是否有效</td><td>无</td></tr>
        <tr><td><code>catalog</code></td><td>获取分类、标签、导航分类 ID</td><td>无</td></tr>
        <tr><td><code>post.create</code></td><td>新建文章</td><td>title、content、category、tags、excerpt、slug、cover、status、client_id</td></tr>
        <tr><td><code>link.create</code></td><td>新增单条网址</td><td>name、url、category、description、icon、sort_order、client_id</td></tr>
        <tr><td><code>link.batch</code></td><td>批量新增网址（≤50）</td><td>links: [{name, url, category, ...}]</td></tr>
        <tr><td><code>moment.create</code></td><td>发布说说</td><td>content、images（图片地址数组）、status、client_id</td></tr>
        <tr><td><code>post.update</code></td><td>更新文章（传任意子集字段，未传字段保持原值）</td><td>id（或 post_id）+ title、content、excerpt、category、tags、slug、cover、status</td></tr>
        <tr><td><code>post.delete</code></td><td>删除文章（同时删除标签关联）</td><td>id（或 post_id）、client_id</td></tr>
        <tr><td><code>link.update</code></td><td>更新网址（传任意子集字段）</td><td>id（或 link_id）+ name、url、category、description、icon、sort_order、client_id</td></tr>
        <tr><td><code>link.delete</code></td><td>删除网址</td><td>id（或 link_id）、client_id</td></tr>
        <tr><td><code>moment.update</code></td><td>更新说说（可传 images: [] 清空图片）</td><td>id（或 moment_id）+ content、images、status、client_id</td></tr>
        <tr><td><code>moment.delete</code></td><td>删除说说</td><td>id（或 moment_id）、client_id</td></tr>
        <tr><td><code>upload</code></td><td>上传图片到 uploads/ 并返回可访问地址</td><td>multipart/form-data：file（或 image）、purpose</td></tr>
      </tbody>
    </table>
    <p class="muted">分类与标签可直接传名称，不存在时会自动创建；<code>status=0</code> 表示草稿，默认发布。写操作支持 <code>client_id</code> 幂等键，重复提交不会重复写入（返回 <code>duplicate:true</code>）。更新与删除通过 <code>id</code>（也接受 <code>post_id</code> / <code>link_id</code> / <code>moment_id</code>）定位记录。</p>
    <p class="muted"><code>upload</code> 的 <code>purpose</code> 可选值：<code>image</code>（默认，≤2MB）、<code>post</code>（正文图片，≤8MB）、<code>post-cover</code>（文章封面，≤3MB）、<code>moment</code>（说说图片，≤2MB）、<code>link-icon</code>（网址图标，≤1MB）、<code>avatar</code>（头像，≤2MB）；支持 jpg/png/gif/webp，返回的 <code>url</code> 可直接填入 cover / icon / images 字段。</p>

    <h4>示例：让 WorkBuddy 新建文章</h4>
    <pre class="code-block">curl -X POST "<?= e($endpoint) ?>" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer 你的令牌" \
  -d '{
    "action": "post.create",
    "title": "文章标题",
    "content": "&lt;p&gt;正文 HTML&lt;/p&gt;",
    "category": "技术随笔",
    "tags": ["PHP", "AI"],
    "status": 1
  }'</pre>

    <h4>示例：批量收录网址</h4>
    <pre class="code-block">curl -X POST "<?= e($endpoint) ?>" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer 你的令牌" \
  -d '{
    "action": "link.batch",
    "links": [
      {"name": "示例站", "url": "https://example.com", "category": "设计资源"}
    ]
  }'</pre>

    <h4>示例：更新 / 删除文章、网址、说说</h4>
    <pre class="code-block"># 更新文章（只需传要改的字段）
curl -X POST "<?= e($endpoint) ?>" -H "Content-Type: application/json" -H "Authorization: Bearer 你的令牌" \
  -d '{"action":"post.update","id":12,"title":"新标题","status":1}'

# 删除文章（也可用于 link.delete / moment.delete）
curl -X POST "<?= e($endpoint) ?>" -H "Content-Type: application/json" -H "Authorization: Bearer 你的令牌" \
  -d '{"action":"post.delete","id":12,"client_id":"del-post-12"}'

# 更新网址（url 与已有其他网址重复时返回 409）
curl -X POST "<?= e($endpoint) ?>" -H "Content-Type: application/json" -H "Authorization: Bearer 你的令牌" \
  -d '{"action":"link.update","link_id":5,"name":"新名称","category":"设计资源"}'

# 更新说说（images 传 [] 清空图片，status=0 隐藏）
curl -X POST "<?= e($endpoint) ?>" -H "Content-Type: application/json" -H "Authorization: Bearer 你的令牌" \
  -d '{"action":"moment.update","id":3,"content":"更新后的内容","images":[]}'</pre>

    <h4>示例：上传图片</h4>
    <pre class="code-block">curl -X POST "<?= e($endpoint) ?>" \
  -H "Authorization: Bearer 你的令牌" \
  -F "action=upload" \
  -F "purpose=post" \
  -F "file=@D:/images/demo.png"
# 或先上传再填地址：
curl -X POST "<?= e($endpoint) ?>" \
  -H "Authorization: Bearer 你的令牌" \
  -F "action=post.update" -F "id=12" -F "cover=@D:/images/cover.jpg"</pre>
    <p class="muted">成功返回 <code>{"ok": true, ...}</code>，失败返回 <code>{"ok": false, "error": "..."}</code> 并附带相应 HTTP 状态码。</p>
  </details>
</div>

<script>
function copyApiToken(btn) {
  var el = document.getElementById('api-token');
  if (!el) return;
  var text = el.textContent;
  if (navigator.clipboard) {
    navigator.clipboard.writeText(text);
  } else {
    var ta = document.createElement('textarea');
    ta.value = text; document.body.appendChild(ta); ta.select();
    document.execCommand('copy'); document.body.removeChild(ta);
  }
  if (btn) { btn.textContent = '已复制 ✓'; }
}
</script>
<?php
admin_footer();
