<?php
/**
 * 文章管理：列表 / 新增 / 编辑 / 删除
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/_layout.php';
require_login();

$action = $_GET['action'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

/* ---------- 删除 ---------- */
if ($action === 'delete' && $id) {
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect(admin_url('posts.php'));
    }
    DB::execute("DELETE FROM posts WHERE id = ?", [$id]);
    flash('文章已删除。');
    redirect(admin_url('posts.php'));
}

/* ---------- 保存 ---------- */
if ($action === 'save') {
    $back = $id ? admin_url('posts.php', ['action' => 'edit', 'id' => $id]) : admin_url('posts.php', ['action' => 'new']);
    if (!csrf_check()) {
        flash('表单校验失败，请重试。', 'error');
        redirect($back);
    }
    $title = trim(is_string($_POST['title'] ?? null) ? $_POST['title'] : '');
    if ($title === '') {
        flash('标题不能为空。', 'error');
        redirect($back);
    }
    if (($lenErr = text_len_error($title, 200, '标题')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    $current = $id ? DB::fetch("SELECT slug, cover FROM posts WHERE id = ?", [$id]) : null;
    $slugInput = trim(is_string($_POST['slug'] ?? null) ? $_POST['slug'] : '');
    $slugBase = $slugInput !== '' ? $slugInput : (string)($current['slug'] ?? '');
    if ($slugBase === '') $slugBase = slugify($title) ?: ('post-' . time());
    $slug = unique_slug('posts', $slugBase, $id);
    $excerpt = trim(is_string($_POST['excerpt'] ?? null) ? $_POST['excerpt'] : '');
    if (($lenErr = text_len_error($excerpt, 500, '摘要')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    $rawContent = is_string($_POST['content'] ?? null) ? $_POST['content'] : '';
    if (($lenErr = text_len_error($rawContent, 200000, '正文')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    $content = sanitize_post_html($rawContent);

    // 先校验封面 URL 格式再上传，非法地址不静默清空原封面，也不产生孤儿上传文件
    $coverRaw = trim(is_string($_POST['cover'] ?? null) ? $_POST['cover'] : '');
    if (($lenErr = text_len_error($coverRaw, 500, '封面地址')) !== '') {
        flash($lenErr, 'error');
        redirect($back);
    }
    $cover = validate_media_src($coverRaw);
    if ($coverRaw !== '' && $cover === '') {
        flash('封面地址不合法，请填写 http/https 图片地址或站点内路径。', 'error');
        redirect($back);
    }
    if (($_POST['cover_clear'] ?? '') === '1') {
        $cover = '';
    }
    $catId = (int)($_POST['category_id'] ?? 0) ?: null;
    $status = (int)($_POST['status'] ?? 1) === 1 ? 1 : 0;
    $tagIds = array_map('intval', (array)($_POST['tags'] ?? []));

    $upload = save_uploaded_image('cover_file', 'post-cover', 3 * 1024 * 1024);
    if ($upload['status'] === 'error') {
        flash($upload['error'], 'error');
        redirect($back);
    }
    $uploadedCover = '';
    if ($upload['status'] === 'ok') {
        $uploadedCover = (string)$upload['path'];
        $cover = $uploadedCover;
    }

    // 主表与标签关系必须同事务提交，任一失败整体回滚并清理新上传封面
    try {
        DB::begin();
        if ($id) {
            $changed = DB::execute(
                "UPDATE posts SET title=?, slug=?, excerpt=?, content=?, cover=?, category_id=?, status=? WHERE id=?",
                [$title, $slug, $excerpt, $content, $cover, $catId, $status, $id]
            );
            // 影响行数为 0 时回查记录是否真实存在，区分「未改动」与「已被删除」
            if ($changed === 0 && !DB::fetch("SELECT id FROM posts WHERE id = ?", [$id])) {
                throw new RuntimeException('post not found');
            }
        } else {
            DB::execute(
                "INSERT INTO posts (title, slug, excerpt, content, cover, category_id, author_id, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$title, $slug, $excerpt, $content, $cover, $catId, $_SESSION['user_id'], $status]
            );
            $id = (int)DB::lastId();
        }
        DB::execute("DELETE FROM post_tags WHERE post_id = ?", [$id]);
        foreach ($tagIds as $tid) {
            if ($tid) DB::execute("INSERT INTO post_tags (post_id, tag_id) VALUES (?, ?)", [$id, $tid]);
        }
        DB::commit();
    } catch (Throwable $e) {
        try { DB::rollBack(); } catch (Throwable $ignore) {}
        if ($uploadedCover !== '') delete_uploaded_image($uploadedCover);
        error_log('[php-blog-nav] 文章保存失败: ' . $e->getMessage());
        flash('文章保存失败：文章、分类或标签可能已被删除，请刷新后重试。', 'error');
        redirect($back);
    }

    // 封面被替换或移除且保存成功后，再顺手清掉上一张本地上传图，避免误删原文件
    $oldCover = (string)($current['cover'] ?? '');
    if ($oldCover !== '' && $oldCover !== $cover) {
        delete_uploaded_image($oldCover);
    }

    flash('文章已保存。');
    redirect(admin_url('posts.php'));
}

/* ---------- 新增 / 编辑表单 ---------- */
if ($action === 'new' || $action === 'edit') {
    $post = null;
    $selected = [];
    if ($action === 'edit') {
        $post = DB::fetch("SELECT * FROM posts WHERE id = ?", [$id]);
        if (!$post) {
            flash('文章不存在。', 'error');
            redirect(admin_url('posts.php'));
        }
        $selected = array_column(DB::fetchAll("SELECT tag_id FROM post_tags WHERE post_id = ?", [$id]), 'tag_id');
    }
    $cats = DB::fetchAll("SELECT * FROM categories ORDER BY sort_order, id");
    $tags = DB::fetchAll("SELECT * FROM tags ORDER BY id");

    admin_header($action === 'edit' ? '编辑文章' : '新建文章');
    ?>
    <div class="panel">
      <form method="post" enctype="multipart/form-data" action="<?= admin_url('posts.php', ['action' => 'save', 'id' => $id]) ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label>标题 *</label>
        <input name="title" value="<?= e($post['title'] ?? '') ?>" maxlength="200" required>

        <div class="row">
          <div>
            <label>URL 别名（留空自动生成）</label>
            <input name="slug" value="<?= e($post['slug'] ?? '') ?>" maxlength="200">
          </div>
          <div>
            <label>分类</label>
            <select name="category_id">
              <option value="0">未分类</option>
              <?php foreach ($cats as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= ($post['category_id'] ?? 0) == $c['id'] ? 'selected' : '' ?>>
                  <?= e($c['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <label>摘要</label>
        <textarea name="excerpt" rows="2" maxlength="500"><?= e($post['excerpt'] ?? '') ?></textarea>

        <label>正文（支持 HTML）</label>
        <textarea name="content" rows="14" class="code-area" maxlength="200000"><?= e($post['content'] ?? '') ?></textarea>

        <label>封面图（可选）</label>
        <div class="media-field" data-media-field>
          <div class="media-preview<?= empty($post['cover']) ? ' is-empty' : '' ?>" data-media-preview>
            <?php if (!empty($post['cover'])): ?>
              <img src="<?= e(media_url($post['cover'])) ?>" alt="封面预览">
            <?php else: ?>
              <span>无封面</span>
            <?php endif; ?>
          </div>
          <div class="media-body">
            <input name="cover" value="<?= e($post['cover'] ?? '') ?>" maxlength="500" data-media-url
                   placeholder="https://example.com/cover.jpg 或 uploads/cover.jpg">
            <div class="media-actions">
              <label class="btn-ghost btn-sm file-btn">
                <span>选择图片上传</span>
                <input type="file" name="cover_file" accept="image/jpeg,image/png,image/gif,image/webp" hidden data-media-file>
              </label>
              <span class="field-hint" data-media-name>JPG / PNG / GIF / WebP，≤ 3 MB；上传后会替换上面的地址</span>
            </div>
            <?php if (!empty($post['cover'])): ?>
              <label class="inline media-clear">
                <input type="checkbox" name="cover_clear" value="1"> 移除当前封面
              </label>
            <?php endif; ?>
          </div>
        </div>

        <div class="row">
          <div>
            <label>状态</label>
            <select name="status" style="max-width:220px">
              <option value="1" <?= ($post['status'] ?? 1) == 1 ? 'selected' : '' ?>>发布</option>
              <option value="0" <?= ($post['status'] ?? 1) == 0 ? 'selected' : '' ?>>草稿</option>
            </select>
          </div>
        </div>

        <label>标签（可多选）</label>
        <div class="tag-checkboxes">
          <?php foreach ($tags as $t): ?>
            <label class="inline">
              <input type="checkbox" name="tags[]" value="<?= (int)$t['id'] ?>" <?= in_array($t['id'], $selected) ? 'checked' : '' ?>>
              <?= e($t['name']) ?>
            </label>
          <?php endforeach; ?>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn-primary">保存文章</button>
          <a class="btn-ghost" href="<?= admin_url('posts.php') ?>">取消</a>
        </div>
      </form>
    </div>
    <?php
    admin_footer();
    exit;
}

/* ---------- 列表 ---------- */
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$total = (int)(DB::fetch("SELECT COUNT(*) c FROM posts")['c'] ?? 0);
$pg = paginate($total, $perPage, $page);
$posts = DB::fetchAll(
    "SELECT p.*, c.name AS cat_name FROM posts p LEFT JOIN categories c ON c.id = p.category_id
     ORDER BY p.created_at DESC LIMIT $perPage OFFSET " . $pg['offset']
);
admin_header('文章管理');
?>
<div class="panel">
  <p><a class="btn-primary btn-sm" href="<?= admin_url('posts.php', ['action' => 'new']) ?>">＋ 新建文章</a></p>
  <table class="data-table">
    <thead>
      <tr><th>ID</th><th>标题</th><th>分类</th><th>状态</th><th>阅读</th><th>时间</th><th>操作</th></tr>
    </thead>
    <tbody>
    <?php foreach ($posts as $post): ?>
      <tr>
        <td><?= (int)$post['id'] ?></td>
        <td><?= e($post['title']) ?></td>
        <td><?= e($post['cat_name'] ?? '未分类') ?></td>
        <td><span class="badge <?= $post['status'] ? 'badge-ok' : 'badge-warn' ?>"><?= $post['status'] ? '发布' : '草稿' ?></span></td>
        <td><?= (int)$post['views'] ?></td>
        <td><?= e($post['created_at']) ?></td>
        <td class="actions">
          <a href="<?= e(url('post', ['slug' => $post['slug']])) ?>" target="_blank">查看</a>
          <a href="<?= admin_url('posts.php', ['action' => 'edit', 'id' => $post['id']]) ?>">编辑</a>
          <?php admin_action_form('posts.php', 'delete', (int)$post['id'], '删除', '确定删除这篇文章吗？', 'danger'); ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ($pg['pages'] > 1): ?>
    <nav class="pagination">
      <?php foreach (pagination_window((int)$pg['current'], (int)$pg['pages']) as $i): ?>
        <?php if ($i === 0): ?>
          <span class="page-gap" aria-hidden="true">…</span>
        <?php else: ?>
          <a class="<?= $i === (int)$pg['current'] ? 'current' : '' ?>" href="<?= e(admin_url('posts.php', ['page' => $i])) ?>"><?= $i ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
</div>
<?php
admin_footer();
