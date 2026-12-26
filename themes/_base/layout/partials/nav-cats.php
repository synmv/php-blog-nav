<?php
/** 导航页左侧分类栏：点击跳转到对应分类区块。变量：$groups、$byCat */
$navCats = [];
foreach ($groups as $g) {
    $count = count($byCat[(int)$g['id']] ?? []);
    if ($count > 0) $navCats[] = ['id' => (int)$g['id'], 'name' => $g['name'], 'count' => $count];
}
if (count($navCats) < 2) return;
?>
<aside class="nav-cats" aria-label="导航分类">
  <div class="nav-cats-title">分类</div>
  <nav>
    <?php foreach ($navCats as $c): ?>
    <a href="#nav-cat-<?= $c['id'] ?>"><?= e($c['name']) ?><span><?= $c['count'] ?></span></a>
    <?php endforeach; ?>
  </nav>
</aside>
