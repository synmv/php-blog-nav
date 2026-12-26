<?php
/**
 * 网址导航管理：分类 + 链接
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/migrate.php';
require_once __DIR__ . '/_layout.php';
require_login();
ensure_schema();

$action = $_GET['action'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

/* ---------- 删除分类 ---------- */
if ($action === 'cat_delete' && $id) {
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect(admin_url('links.php'));
    }
    DB::execute("DELETE FROM nav_categories WHERE id = ?", [$id]);
    flash('分类及其下链接已删除。');
    redirect(admin_url('links.php'));
}

/* ---------- 删除链接 ---------- */
if ($action === 'link_delete' && $id) {
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect(admin_url('links.php'));
    }
    DB::execute("DELETE FROM nav_links WHERE id = ?", [$id]);
    flash('链接已删除。');
    redirect(admin_url('links.php'));
}

/* ---------- 友链申请审核 ---------- */
if ($action === 'link_approve' && $id) {
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect(admin_url('links.php'));
    }
    DB::execute("UPDATE nav_links SET status = 1 WHERE id = ?", [$id]);
    cache_flush();
    flash('友链申请已通过，前台可见。');
    redirect(admin_url('links.php'));
}

/* ---------- 保存分类（新增 / 编辑） ---------- */
if ($action === 'cat_save') {
    if (!csrf_check()) {
        flash('表单校验失败。', 'error');
        redirect(admin_url('links.php'));
    }
    $back = $id ? admin_url('links.php', ['action' => 'cat_edit', 'id' => $id]) : admin_url('links.php');
    $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
    if ($name === '') {
        flash('分类名不能为空。', 'error');
        redirect($back);
    }
    if (($lenErr = text_len_error($name, 50, '分类名')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    $desc = trim(is_string($_POST['description'] ?? null) ? $_POST['description'] : '');
    if (($lenErr = text_len_error($desc, 255, '分类描述')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    // 重名校验：nav_categories.name 有唯一索引，同名校验避免撞唯一键报错
    $dup = DB::fetch("SELECT id FROM nav_categories WHERE name = ? AND id <> ? LIMIT 1", [$name, $id]);
    if ($dup) {
        flash('分类名已存在。', 'error');
        redirect($back);
    }
    $sort = (int)($_POST['sort_order'] ?? 0);
    if ($id) {
        DB::execute(
            "UPDATE nav_categories SET name=?, description=?, sort_order=? WHERE id=?",
            [$name, $desc, $sort, $id]
        );
        flash('导航分类已更新。');
    } else {
        DB::execute(
            "INSERT INTO nav_categories (name, description, sort_order) VALUES (?, ?, ?)",
            [$name, $desc, $sort]
        );
        flash('导航分类已添加。');
    }
    redirect(admin_url('links.php'));
}

/* ---------- 保存链接 ---------- */
if ($action === 'link_save') {
    if (!csrf_check()) {
        flash('表单校验失败。', 'error');
        redirect(admin_url('links.php'));
    }
    $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
    $url = trim(is_string($_POST['url'] ?? null) ? $_POST['url'] : '');
    if ($name === '' || $url === '') {
        flash('链接名称和网址不能为空。', 'error');
        redirect(admin_url('links.php'));
    }
    if (($lenErr = text_len_error($name, 100, '链接名称')) !== '') {
        flash($lenErr, 'error');
        redirect(admin_url('links.php'));
    }
    if (($lenErr = text_len_error($url, 500, '网址')) !== '') {
        flash($lenErr, 'error');
        redirect(admin_url('links.php'));
    }
    $url = validate_url($url);
    if ($url === '') {
        flash('网址格式不正确，请输入合法的 http/https 地址。', 'error');
        redirect(admin_url('links.php'));
    }
    $icon = trim(is_string($_POST['icon'] ?? null) ? $_POST['icon'] : '');
    if ($icon !== '' && (preg_match('~^https?://~i', $icon) || str_starts_with($icon, '/'))) {
        // 图片地址：必须合法（挡掉 javascript: 等），留空表示交给前台自动取 favicon
        $icon = validate_media_src($icon);
        if ($icon === '') {
            flash('图标地址不合法，请填写 http/https 图片地址或站点内路径。', 'error');
            redirect(admin_url('links.php'));
        }
        if (($lenErr = text_len_error($icon, 500, '图标地址')) !== '') {
            flash($lenErr, 'error');
            redirect(admin_url('links.php'));
        }
    } else {
        $icon = mb_substr($icon, 0, 10, 'UTF-8');   // emoji / 短图标
    }
    $desc = trim(is_string($_POST['description'] ?? null) ? $_POST['description'] : '');
    if (($lenErr = text_len_error($desc, 255, '链接描述')) !== '') {
        flash($lenErr, 'error');
        redirect(admin_url('links.php'));
    }
    // URL 去重（排除自身），避免连点或重复提交产生多条相同链接
    $dup = DB::fetch("SELECT id FROM nav_links WHERE url = ? AND id <> ? LIMIT 1", [$url, $id]);
    if ($dup) {
        flash('该网址已存在（链接 ID：' . (int)$dup['id'] . '），请勿重复添加。', 'error');
        redirect(admin_url('links.php'));
    }
    $catId = (int)($_POST['category_id'] ?? 0);
    if ($catId <= 0) {
        // 未提交分类（如分类被删空后下拉框无选项）时归入首个分类，没有分类则自动补建默认分类
        $firstCat = DB::fetch("SELECT id FROM nav_categories ORDER BY sort_order, id LIMIT 1");
        if ($firstCat) {
            $catId = (int)$firstCat['id'];
        } else {
            try {
                DB::execute("INSERT INTO nav_categories (name, description, sort_order) VALUES ('未分类', NULL, 99)");
                $catId = (int)DB::lastId();
            } catch (Throwable $e) {
                $catId = (int)(DB::fetch("SELECT id FROM nav_categories ORDER BY sort_order, id LIMIT 1")['id'] ?? 0);
            }
        }
    }
    $data = [
        $catId, $name, $url,
        $desc, $icon,
        (int)($_POST['sort_order'] ?? 0),
    ];
    try {
        if ($id) {
            DB::execute(
                "UPDATE nav_links SET category_id=?, name=?, url=?, description=?, icon=?, sort_order=? WHERE id=?",
                array_merge($data, [$id])
            );
        } else {
            DB::execute(
                "INSERT INTO nav_links (category_id, name, url, description, icon, sort_order) VALUES (?, ?, ?, ?, ?, ?)",
                $data
            );
        }
    } catch (Throwable $e) {
        error_log('[php-blog-nav] 链接保存失败: ' . $e->getMessage());
        flash('链接保存失败：所属分类不存在或数据异常，请刷新后重试。', 'error');
        redirect(admin_url('links.php'));
    }
    flash('链接已保存。');
    redirect(admin_url('links.php'));
}

/* ---------- 自动获取站点图标（只回填表单，不写库） ---------- */
$iconNotice = null;
if ($action === 'icon_fetch') {
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect(admin_url('links.php'));
    }
    $fetchUrl = validate_url(is_string($_POST['url'] ?? null) ? $_POST['url'] : '');
    if ($fetchUrl === '') {
        $iconNotice = ['ok' => false, 'msg' => '请先填写合法的网址（http/https），再获取图标。'];
    } else {
        $fetched = favicon_fetch($fetchUrl);
        if ($fetched !== '') {
            $_POST['icon'] = $fetched;
            $iconNotice = ['ok' => true, 'msg' => '已读取站点图标：' . $fetched];
        } else {
            $iconNotice = ['ok' => false, 'msg' => '没能读到该站点的图标（可能被对方防火墙拦截，或服务器不允许对外连接）。可手填 emoji；留空则前台自动使用该网址的 /favicon.ico。'];
        }
    }
}

$cats = DB::fetchAll("SELECT * FROM nav_categories ORDER BY sort_order, id");
$editCat = $action === 'cat_edit' ? DB::fetch("SELECT * FROM nav_categories WHERE id = ?", [$id]) : null;
$editLink = $action === 'link_edit' ? DB::fetch("SELECT * FROM nav_links WHERE id = ?", [$id]) : null;
if ($action === 'icon_fetch') {
    $editLink = array_merge($_POST, ['id' => $id]);   // 回填用户已填的内容
}
$formTitle = $action === 'link_edit' ? '编辑链接' : '新增链接';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;
$linkTotal = (int)(DB::fetch("SELECT COUNT(*) c FROM nav_links")['c'] ?? 0);
$linkPg = paginate($linkTotal, $perPage, $page);
$pendingLinks = DB::fetchAll("SELECT l.*, c.name AS cat_name FROM nav_links l LEFT JOIN nav_categories c ON c.id = l.category_id WHERE l.status = 0 ORDER BY l.created_at, l.id");
$links = DB::fetchAll(
    "SELECT l.*, c.name AS cat_name FROM nav_links l
     LEFT JOIN nav_categories c ON c.id = l.category_id
     ORDER BY c.sort_order, l.sort_order, l.id LIMIT $perPage OFFSET " . $linkPg['offset']
);

/**
 * 描述字段：长描述默认缩略，一键展开/收起。
 * 由前端 JS（main.js）处理交互，此处只输出结构；
 * 无 JS 时展示完整描述，不丢失信息。
 */
function desc_collapsible(string $desc): string
{
    $desc = trim($desc);
    if ($desc === '') return '<span class="desc-empty">—</span>';
    return '<span class="desc-text is-collapsed" data-full="' . e($desc) . '">'
        . '<span class="desc-full">' . e($desc) . '</span>'
        . '<button type="button" class="desc-toggle link-btn" aria-expanded="false">展开</button>'
        . '</span>';
}

admin_header('网址导航管理');
?>
<div class="panel">
  <h2><?= $editCat ? '编辑导航分类' : '新增导航分类' ?></h2>
  <form method="post" class="inline-form" action="<?= admin_url('links.php', ['action' => 'cat_save', 'id' => $id]) ?>">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input name="name" placeholder="分类名" value="<?= e($editCat['name'] ?? '') ?>" maxlength="50" required>
    <input name="description" placeholder="分类描述" value="<?= e($editCat['description'] ?? '') ?>" maxlength="255">
    <input name="sort_order" type="number" placeholder="排序" value="<?= e($editCat['sort_order'] ?? 0) ?>" style="width:90px">
    <button type="submit" class="btn-primary btn-sm"><?= $editCat ? '更新分类' : '添加分类' ?></button>
    <?php if ($editCat): ?><a class="btn-ghost btn-sm" href="<?= admin_url('links.php') ?>">取消</a><?php endif; ?>
  </form>
  <table class="data-table compact">
    <thead><tr><th>ID</th><th>分类名</th><th>描述</th><th>排序</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($cats as $c): ?>
      <tr>
        <td><?= (int)$c['id'] ?></td><td><?= e($c['name']) ?></td>
        <td><?= e($c['description'] ?? '') ?></td><td><?= (int)$c['sort_order'] ?></td>
        <td class="actions">
          <a href="<?= admin_url('links.php', ['action' => 'cat_edit', 'id' => $c['id']]) ?>">编辑</a>
          <?php admin_action_form('links.php', 'cat_delete', (int)$c['id'], '删除', '删除该分类会同时删除其下所有链接，确定吗？', 'danger'); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel">
  <h2><?= e($formTitle) ?></h2>
  <?php if ($iconNotice): ?>
    <div class="flash flash-<?= $iconNotice['ok'] ? 'success' : 'error' ?>"><?= e($iconNotice['msg']) ?></div>
  <?php endif; ?>
  <form method="post" action="<?= admin_url('links.php', ['action' => 'link_save', 'id' => $id]) ?>">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <div class="row">
      <div><label>网站名称</label><input name="name" value="<?= e($editLink['name'] ?? '') ?>" maxlength="100" required></div>
      <div><label>网址</label><input name="url" value="<?= e($editLink['url'] ?? '') ?>" maxlength="500" placeholder="https://example.com" required></div>
    </div>
    <div class="row">
      <div>
        <label>所属分类</label>
        <select name="category_id">
          <?php foreach ($cats as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= ($editLink['category_id'] ?? 0) == $c['id'] ? 'selected' : '' ?>>
              <?= e($c['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>图标</label>
        <div class="icon-field">
          <span class="icon-preview" data-icon-preview><?= nav_icon_html($editLink['icon'] ?? '', $editLink['url'] ?? '', $editLink['name'] ?? '') ?></span>
          <input name="icon" value="<?= e($editLink['icon'] ?? '') ?>" maxlength="500" placeholder="🔗 或 https://example.com/favicon.ico" data-icon-input>
        </div>
        <div class="icon-actions">
          <button type="submit" class="btn-ghost btn-sm" formnovalidate
                  formaction="<?= admin_url('links.php', ['action' => 'icon_fetch', 'id' => $id]) ?>">↻ 自动获取图标</button>
          <span class="field-hint">留空则前台自动使用该网址的 favicon</span>
        </div>
      </div>
    </div>
    <div class="row">
      <div><label>描述</label><input name="description" value="<?= e($editLink['description'] ?? '') ?>" maxlength="255"></div>
      <div><label>排序</label><input name="sort_order" type="number" value="<?= e($editLink['sort_order'] ?? 0) ?>" style="width:120px"></div>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn-primary"><?= $action === 'link_edit' ? '更新链接' : '添加链接' ?></button>
      <?php if ($action === 'link_edit'): ?><a class="btn-ghost" href="<?= admin_url('links.php') ?>">取消</a><?php endif; ?>
    </div>
  </form>
</div>

<?php if ($pendingLinks): ?>
<div class="panel">
  <h2>⏳ 待审友链申请（<?= count($pendingLinks) ?>）</h2>
  <table class="data-table">
    <thead><tr><th>名称</th><th>网址</th><th>分类</th><th>介绍</th><th>联系方式</th><th>申请时间</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($pendingLinks as $l): ?>
      <tr>
        <td><?= e($l['name']) ?></td>
        <td><a href="<?= e($l['url']) ?>" target="_blank" rel="noopener"><?= e(mb_strimwidth($l['url'], 0, 40, '…')) ?></a></td>
        <td><?= e($l['cat_name'] ?? '-') ?></td>
        <td><?= e($l['description'] ?? '') ?></td>
        <td><?= e($l['contact'] ?? '') ?></td>
        <td><?= e($l['created_at']) ?></td>
        <td class="actions">
          <?php admin_action_form('links.php', 'link_approve', (int)$l['id'], '通过'); ?>
          <?php admin_action_form('links.php', 'link_delete', (int)$l['id'], '拒绝', '确定拒绝并删除该申请？', 'danger'); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="panel">
  <table class="data-table">
    <thead><tr><th>ID</th><th>名称</th><th>分类</th><th>网址</th><th>描述</th><th>点击</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($links as $l): ?>
      <tr>
        <td><?= (int)$l['id'] ?></td>
        <td><span class="cell-icon"><?= nav_icon_html($l['icon'] ?? '', $l['url'] ?? '', $l['name']) ?></span> <?= e($l['name']) ?></td>
        <td><?= e($l['cat_name'] ?? '-') ?></td>
        <td><a href="<?= e($l['url']) ?>" target="_blank" rel="noopener" title="<?= e($l['url']) ?>"><?= e(mb_strimwidth($l['url'], 0, 46, '…')) ?></a></td>
        <td class="desc-cell"><?= desc_collapsible($l['description'] ?? '') ?></td>
        <td><?= (int)$l['clicks'] ?></td>
        <td class="actions">
          <a href="<?= admin_url('links.php', ['action' => 'link_edit', 'id' => $l['id']]) ?>">编辑</a>
          <?php admin_action_form('links.php', 'link_delete', (int)$l['id'], '删除', '确定删除该链接？', 'danger'); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ($linkPg['pages'] > 1): ?>
    <nav class="pagination">
      <?php foreach (pagination_window((int)$linkPg['current'], (int)$linkPg['pages']) as $i): ?>
        <?php if ($i === 0): ?>
          <span class="page-gap" aria-hidden="true">…</span>
        <?php else: ?>
          <a class="<?= $i === (int)$linkPg['current'] ? 'current' : '' ?>" href="<?= e(admin_url('links.php', ['page' => $i])) ?>"><?= $i ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
</div>
<?php
admin_footer();
