<?php /** 骨架 · 说说 变量：$moments, $pg */ ?>
<section class="az-essay">
  <div class="sec-head"><h2>说说</h2></div>
  <?php if (empty($moments)): ?><p class="empty">还没有说说，去后台发一条吧。</p><?php endif; ?>
  <div class="az-moment-list">
    <?php foreach (($moments ?? []) as $moment): ?>
      <?php $images = json_decode((string)($moment['images'] ?? ''), true); ?>
      <article class="az-moment">
        <div class="az-moment-body"><?= render_content((string)$moment['content'], false) ?></div>
        <?php if (is_array($images) && $images): ?>
          <div class="az-moment-images">
            <?php foreach ($images as $img): ?>
              <?php if (is_string($img) && validate_media_src($img) !== ''): ?>
                <img src="<?= e(media_url($img)) ?>" alt="" loading="lazy" decoding="async">
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <footer><time><?= e($moment['created_at']) ?></time><span><?= e(time_ago($moment['created_at'])) ?></span></footer>
      </article>
    <?php endforeach; ?>
  </div>
  <?php theme_view('partials/pagination', ['pg' => $pg ?? null]); ?>
</section>
