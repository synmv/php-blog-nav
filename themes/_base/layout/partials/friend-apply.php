<?php
/** 骨架 · 友链申请表单（导航页底部） 变量：$groups（导航分类） */
if (setting('az_friend_apply', '1') !== '1' || empty($groups)) return;
?>
<section class="az-friend-apply">
  <h2>申请友链</h2>
  <p class="muted">提交后进入审核队列，通过后显示在上方导航中。</p>
  <form method="post" action="<?= e(url('link-apply')) ?>" class="comment-form">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <div class="form-row">
      <input name="name" placeholder="站点名称 *" maxlength="100" required>
      <input name="url" placeholder="站点地址 https://… *" maxlength="500" required>
    </div>
    <div class="form-row">
      <select name="category_id" aria-label="申请分类">
        <?php foreach ($groups as $g): ?>
          <option value="<?= (int)$g['id'] ?>"><?= e($g['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <input name="contact" placeholder="联系方式（选填，仅站长可见）" maxlength="100">
    </div>
    <textarea name="description" rows="2" maxlength="255" placeholder="一句话介绍你的站点（选填）"></textarea>
    <input name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
    <div class="form-actions"><button type="submit" class="btn-primary">提交申请</button></div>
  </form>
</section>
