<?php
/**
 * 骨架 · 文章详情
 * 变量：$post、$tags、$comments、$postId
 */
?>
<article class="article">
  <div class="sec-head">
    <span class="sec-no">No.<?= sprintf('%02d', (int)$postId) ?></span>
    <h2><?= e($post['title']) ?></h2>
    <span class="en"><?= e($post['slug']) ?></span>
  </div>
  <div class="post-meta">
    <span>📁 <?= e($post['cat_name'] ?? '未分类') ?></span>
    <span>✍️ <?= e($post['author'] ?? '匿名') ?></span>
    <span>🕒 <?= e($post['created_at']) ?></span>
    <span>👁 <?= (int)$post['views'] ?></span>
  </div>
  <div class="article-content"><?= render_content($post['content'], false) ?></div>

  <?php if ($tags): ?>
    <div class="article-tags">
      <?php foreach ($tags as $t): ?>
        <a href="<?= e(url('tag', ['id' => $t['id']])) ?>">#<?= e($t['name']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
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
