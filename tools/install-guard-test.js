'use strict';
/**
 * 安装引导行为测试（需要真正的 PHP 运行时，这里用 wasm 版 PHP 8.3）
 *
 * 用法：
 *   mkdir -p /tmp/phpw && cd /tmp/phpw && npm i @php-wasm/node
 *   PHP_WASM_DIR=/tmp/phpw node tools/install-guard-test.js
 *
 * 覆盖：
 *   1) 未安装（config.php 缺失）访问首页 → 302 /install.php
 *   2) 已安装（config.php 正常）访问首页 → 不再跳转（DB 连不上时 503 页面，不是 302）
 *   3) config.php 为空/损坏 → 仍 302 回安装页
 *   4) 子目录部署 → Location 带子目录前缀
 *   5) install.php 缺失 → 503 可读提示，不产生 404 循环
 *   6) api.php 未安装 → JSON 503
 *   7) install.php 已安装 → 锁定页，不覆盖配置
 *   8) 全部 PHP 文件 TOKEN_PARSE 语法检查
 */
const fs = require('fs');
const path = require('path');
// @php-wasm/node 体积较大，不随项目分发；在本机临时目录安装后通过 PHP_WASM_DIR 指向它
const wasmRequire = require('module').createRequire(
  path.join(process.env.PHP_WASM_DIR || process.cwd(), 'index.js')
);
const { PHP } = wasmRequire('@php-wasm/universal');
const { loadNodeRuntime: loadNode } = wasmRequire('@php-wasm/node');

const SRC = path.resolve(__dirname, '..');
const SKIP = new Set(['node_modules', '.git', '.workbuddy', 'html-preview', 'uploads', 'cache']);

async function main() {
  const php = new PHP(await loadNode('8.3', { emscriptenOptions: { processId: 1 } }));

  // 把项目 PHP 源码写进 wasm 虚拟文件系统 /app
  const files = [];
  (function walk(dir, rel = '') {
    for (const name of fs.readdirSync(dir)) {
      if (SKIP.has(name)) continue;
      const abs = path.join(dir, name);
      const r = rel ? rel + '/' + name : name;
      const st = fs.statSync(abs);
      if (st.isDirectory()) walk(abs, r);
      else if (/\.(php|json|css|svg|js|sql)$/.test(name)) files.push([r, fs.readFileSync(abs)]);
    }
  })(SRC);
  php.mkdir('/app');
  for (const [rel, buf] of files) {
    const target = '/app/' + rel;
    php.mkdir(path.posix.dirname(target));
    php.writeFile(target, buf);
  }
  console.log('已载入文件数：', files.length);

  const run = async (script, server = {}) => {
    const res = await php.run({
      scriptPath: script,
      method: 'GET',
      $_SERVER: {
        DOCUMENT_ROOT: '/app',
        SCRIPT_NAME: script.replace('/app', ''),
        REQUEST_METHOD: 'GET',
        HTTP_HOST: 'iblog.de.cool',
        HTTPS: 'on',
        ...server,
      },
    });
    return {
      status: res.httpStatusCode,
      location: res.headers && (res.headers.location ? String(res.headers.location) : ''),
      cache: res.headers && (res.headers['cache-control'] || []).join(','),
      body: res.text || '',
    };
  };

  const results = [];
  const check = (name, cond, detail) => {
    results.push({ name, ok: !!cond, detail });
    console.log((cond ? '  ✓ ' : '  ✗ ') + name + (cond ? '' : '  → ' + detail));
  };

  const cfgPath = '/app/includes/config.php';
  const rm = (p) => { try { php.unlink(p); } catch (e) {} };

  /* ---------- 1. 未安装 ---------- */
  rm(cfgPath);
  let r = await run('/app/index.php');
  check('未安装：首页 302', r.status === 302, 'status=' + r.status);
  check('未安装：Location=/install.php', r.location === '/install.php', 'loc=' + r.location);
  check('未安装：禁缓存头', /no-store/.test(r.cache), 'cache=' + r.cache);

  /* ---------- 2. 已安装（DB 不可用）---------- */
  php.writeFile(cfgPath, "<?php\nreturn ['host'=>'127.0.0.1','port'=>'3306','name'=>'db_466860_1','user'=>'u','pass'=>'p','site_url'=>'https://iblog.de.cool'];\n");
  r = await run('/app/index.php');
  check('已安装：首页不再跳转', r.status !== 302 && !r.location, 'status=' + r.status + ' loc=' + r.location);
  check('已安装：给出数据库错误页', r.status === 503 && /数据库连接失败/.test(r.body), 'status=' + r.status);
  check('已安装：错误页不含安装页死链', !/Location/i.test(r.body), 'body 异常');

  /* ---------- 3. 配置损坏 / 空文件 ---------- */
  php.writeFile(cfgPath, '');
  r = await run('/app/index.php');
  check('空配置文件：仍 302 回安装页', r.status === 302 && r.location === '/install.php', 'status=' + r.status + ' loc=' + r.location);

  php.writeFile(cfgPath, "<?php\nreturn 'not-an-array';\n");
  r = await run('/app/index.php');
  check('格式错误配置：仍 302 回安装页', r.status === 302, 'status=' + r.status);

  /* ---------- 4. 子目录部署 ---------- */
  rm(cfgPath);
  r = await run('/app/index.php', { DOCUMENT_ROOT: '/', SCRIPT_NAME: '/app/index.php' });
  check('子目录部署：Location 带前缀', r.location === '/app/install.php', 'loc=' + r.location);

  /* ---------- 5. install.php 缺失 ---------- */
  const installerBackup = php.readFileAsBuffer('/app/install.php');
  rm('/app/install.php');
  r = await run('/app/index.php');
  check('安装脚本缺失：503 而非跳转', r.status === 503 && /站点尚未安装/.test(r.body), 'status=' + r.status);
  php.writeFile('/app/install.php', installerBackup);

  /* ---------- 6. api.php 未安装 ---------- */
  r = await run('/app/api.php');
  const json = (() => { try { return JSON.parse(r.body); } catch (e) { return null; } })();
  check('API 未安装：503 JSON', r.status === 503 && json && json.ok === false && /install/.test(JSON.stringify(json)), 'status=' + r.status + ' body=' + r.body.slice(0, 120));

  /* ---------- 7. 后台入口未安装 ---------- */
  r = await run('/app/admin/login.php');
  check('后台未安装：302 安装页', r.status === 302 && r.location === '/install.php', 'status=' + r.status + ' loc=' + r.location);

  /* ---------- 8. install.php 未安装：显示主域名步骤 ---------- */
  rm(cfgPath);
  r = await run('/app/install.php');
  check('安装页未安装：200 主域名步骤', r.status === 200 && /第 1 步/.test(r.body), 'status=' + r.status);

  /* ---------- 9. install.php 已安装：锁定 ---------- */
  php.writeFile(cfgPath, "<?php\nreturn ['host'=>'127.0.0.1','port'=>'3306','name'=>'db_466860_1','user'=>'u','pass'=>'p','site_url'=>'https://iblog.de.cool'];\n");
  r = await run('/app/install.php');
  check('安装页已安装：200 锁定提示', r.status === 200 && /已锁定/.test(r.body), 'status=' + r.status);
  check('安装页已安装：成功页 e() 不再致命', !/Fatal error|Uncaught/.test(r.body), 'body 含致命错误');

  /* ---------- 10. 建表 SQL 的幂等改写（install_sql_statements）---------- */
  const sqlProbe = await php.run({
    code: `<?php
require '/app/includes/installer.php';
$sql = file_get_contents('/app/install.sql');
$reuse = install_sql_statements($sql, false);
$reset = install_sql_statements($sql, true);
$join = implode("\\n", $reuse) . "\\n@@@\\n" . implode("\\n", $reset);
echo json_encode([
    'reuse' => $reuse,
    'reset' => $reset,
    'has_drop_reuse'   => (bool)preg_grep('/^\\s*DROP TABLE/i', $reuse),
    'has_drop_reset'   => (bool)preg_grep('/^\\s*DROP TABLE/i', $reset),
    'plain_create'     => (bool)preg_grep('/CREATE TABLE\\s+\\x60/i', $reuse),
    'plain_insert'     => (bool)preg_grep('/^\\s*INSERT INTO/i', $reuse),
    'ignore_insert'    => (bool)preg_grep('/^\\s*INSERT IGNORE INTO/i', $reuse),
], JSON_UNESCAPED_UNICODE);
`,
  });
  let sqlInfo = null;
  try { sqlInfo = JSON.parse(sqlProbe.text); } catch (e) { sqlInfo = null; }
  check('SQL 改写：可解析', sqlInfo && sqlInfo.reuse && sqlInfo.reuse.length > 5, sqlProbe.text.slice(0, 120));
  if (sqlInfo) {
    check('复用模式：保留数据（无 DROP）', !sqlInfo.has_drop_reuse, '仍有 DROP TABLE');
    check('复用模式：CREATE 全部幂等', !sqlInfo.plain_create, '存在裸 CREATE TABLE');
    check('复用模式：示例数据 INSERT IGNORE', sqlInfo.ignore_insert && !sqlInfo.plain_insert, 'INSERT 未改为 IGNORE');
    check('重建模式：保留 DROP TABLE', sqlInfo.has_drop_reset, '缺少 DROP TABLE');
    check('两种模式语句数合理', sqlInfo.reuse.length >= 8 && sqlInfo.reset.length >= 12,
      'reuse=' + sqlInfo.reuse.length + ' reset=' + sqlInfo.reset.length);
    const longStmt = sqlInfo.reuse.find(s => s.length > 4000);
    check('复用模式：分号未被正文误切', !longStmt, '疑似语句被错误拼接');
  }

  /* ---------- 11. 全量 PHP 语法检查（token_get_all + TOKEN_PARSE）---------- */
  const failed = results.filter(x => !x.ok);
  console.log('\n共 ' + results.length + ' 项，失败 ' + failed.length + ' 项');
  const lintPhp = new PHP(await loadNode('8.3', { emscriptenOptions: { processId: 2 } }));
  lintPhp.mkdir('/src');
  for (const [rel, buf] of files) {
    if (!rel.endsWith('.php')) continue;
    lintPhp.mkdir(path.posix.dirname('/src/' + rel));
    lintPhp.writeFile('/src/' + rel, buf);
  }
  lintPhp.writeFile('/lint.php', `<?php
$bad = 0; $count = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('/src', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (strtolower(substr($f->getFilename(), -4)) !== '.php') continue;
    $count++;
    try { token_get_all(file_get_contents($f->getPathname()), TOKEN_PARSE); }
    catch (ParseError $e) { $bad++; echo 'FAIL ' . $f->getPathname() . ': ' . $e->getMessage() . "\\n"; }
}
echo 'linted=' . $count . ' failures=' . $bad . "\\n";
`);
  const lintRes = await lintPhp.run({ scriptPath: '/lint.php' });
  const lintOut = lintRes.text + (lintRes.errors || '');
  console.log(lintOut.trim());
  if (!/failures=0/.test(lintOut)) {
    console.error('PHP 语法检查未通过');
    process.exit(1);
  }

  process.exit(failed.length ? 1 : 0);
}

main().catch(e => { console.error('运行失败：', e); process.exit(2); });
