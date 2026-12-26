<?php
/**
 * 安和卡片 · 文章详情（覆盖 _base/layout/post.php）
 * 变量：$post、$tags、$comments、$postId
 * 目录卡由 assets/theme.js 扫描正文标题后注入侧栏。
 */
$related = [];
if (theme_option('az_show_related', '1') === '1' && !empty($post['category_id'])) {
    $related = DB::fetchAll(
        "SELECT title, slug, created_at, views FROM posts
         WHERE status = 1 AND category_id = ? AND id <> ?
         ORDER BY created_at DESC, id DESC LIMIT 4",
        [(int)$post['category_id'], (int)$postId]
    );
}
$postUrl = absolute_url(url('post', ['slug' => $post['slug']]));
// 字数与阅读时长（中文按字计，约 400 字/分钟）
$plainText = preg_replace('/\s+/u', '', strip_tags((string)$post['content']));
$wordCount = mb_strlen((string)$plainText, 'UTF-8');
$readMinutes = max(1, (int)ceil($wordCount / 400));
// 过期提醒
$staleDays = (int)theme_option('az_stale_days', '180');
$updatedTs = strtotime((string)($post['updated_at'] ?? $post['created_at']));
$isStale = $staleDays > 0 && $updatedTs && (time() - $updatedTs) > $staleDays * 86400;
$rewardSrc = media_url(theme_option('az_reward'));
?>
<article class="az-article">
  <?php if (!empty($post['cover'])): ?>
  <div class="az-article-cover">
    <img src="<?= e(media_url($post['cover'])) ?>" alt="<?= e($post['title']) ?>" width="1200" height="630" fetchpriority="high" decoding="async">
  </div>
  <?php endif; ?>
  <div class="az-article-inner">
    <h1><?= e($post['title']) ?></h1>
    <div class="az-article-meta">
      <span class="az-meta-item"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg><?= e($post['cat_name'] ?? '未分类') ?></span>
      <span class="az-meta-item"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><circle cx="12" cy="8" r="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><?= e($post['author'] ?? '匿名') ?></span>
      <span class="az-meta-item"><svg viewBox="0 0 24 24" width="13" height="13" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7v5l3 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><?= e($post['created_at']) ?></span>
      <span class="az-meta-item"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/></svg><?= (int)$post['views'] ?></span>
      <span class="az-meta-item"><?= number_format($wordCount) ?> 字 · 约 <?= $readMinutes ?> 分钟</span>
    </div>
    <?php if ($isStale): ?>
    <div class="az-stale-notice">本文最后更新于 <?= e(substr((string)($post['updated_at'] ?? $post['created_at']), 0, 10)) ?>，内容可能已过时，请结合最新情况阅读。</div>
    <?php endif; ?>
    <div class="article-content"><?= render_content($post['content'], false) ?></div>

    <?php if ($tags): ?>
    <div class="article-tags">
      <?php foreach ($tags as $t): ?>
        <a href="<?= e(url('tag', ['id' => $t['id']])) ?>">#<?= e($t['name']) ?></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="az-copyright">
      <div><b>文章作者</b>：<?= e($post['author'] ?? setting('site_name', '我的博客导航')) ?></div>
      <div><b>文章链接</b>：<a href="<?= e($postUrl) ?>"><?= e($postUrl) ?></a></div>
      <div><b>版权声明</b>：<?= nl2br(e(theme_option('az_copyright', '本文为本站原创内容，转载请注明出处。'))) ?></div>
    </div>

    <?php if ($rewardSrc !== ''): ?>
    <div class="az-reward">
      <img src="<?= e($rewardSrc) ?>" alt="打赏二维码" loading="lazy" decoding="async">
      <p>如果这篇文章对你有帮助，欢迎请作者喝杯咖啡。</p>
    </div>
    <?php endif; ?>

    <?php if ($related): ?>
    <section class="az-related">
      <h3>相关文章</h3>
      <div class="az-related-grid">
        <?php foreach ($related as $r): ?>
        <a href="<?= e(url('post', ['slug' => $r['slug']])) ?>">
          <?= e($r['title']) ?>
          <span><?= e(time_ago($r['created_at'])) ?> · 阅读 <?= (int)$r['views'] ?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>
  </div>
</article>

<section class="comments" id="comments">
  <h3>评论（<?= count($comments) ?>）</h3>

  <?php if (!$comments): ?>
    <p class="muted">还没有评论，来说两句吧。</p>
  <?php endif; ?>

  <?php foreach ($comments as $c): ?>
    <div class="comment">
      <div class="comment-head">
        <strong><?= e($c['author']) ?></strong>
        <span><?= e(time_ago($c['created_at'])) ?></span>
      </div>
      <p><?= nl2br(e($c['content'])) ?></p>
    </div>
  <?php endforeach; ?>

  <form class="comment-form" method="post" action="<?= e(url('comment')) ?>">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="post_id" value="<?= (int)$postId ?>">
    <div class="row">
      <input name="author" placeholder="你的昵称 *" required maxlength="50"
             aria-label="昵称（必填）" autocomplete="nickname">
      <input name="email" type="email" placeholder="邮箱（选填）" maxlength="100"
             aria-label="邮箱（选填，不会公开）" autocomplete="email">
    </div>
    <div class="hp-field" aria-hidden="true">
      <label>网站</label>
      <input name="website" tabindex="-1" autocomplete="off">
    </div>
    <textarea name="content" rows="4" placeholder="写下你的评论..." required maxlength="1000"
              aria-label="评论内容（必填）"></textarea>
    <button type="submit">发表评论</button>
  </form>
</section>
