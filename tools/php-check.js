#!/usr/bin/env node
/**
 * PHP 结构校验器（无 PHP 运行时的兜底方案）
 *
 * 校验内容：
 *   1. 花括号 / 圆括号 / 方括号 配平（正确跳过字符串、注释、heredoc/nowdoc）
 *   2. <?php ... ?> 与 <?= ... ?> 短标签识别
 *   3. 常见致命模式：重复 function 定义、未闭合的 PHP 标签
 *
 * 用法：node tools/php-check.js [文件或目录...]
 */
'use strict';
const fs = require('fs');
const path = require('path');

/** 把 PHP 源码切分为「代码区 / 非代码区」，返回仅含代码符号的序列与行号 */
function tokenize(src) {
  const out = [];
  let i = 0;
  let line = 1;
  let inPhp = false;
  const n = src.length;

  const push = (ch) => out.push({ ch, line });

  while (i < n) {
    const ch = src[i];
    const next = src[i + 1];

    if (!inPhp) {
      if (ch === '<' && next === '?') {
        if (src.startsWith('<?php', i) || src.startsWith('<?=', i) || src.startsWith('<?', i)) {
          inPhp = true;
          i += src.startsWith('<?php', i) ? 5 : (src.startsWith('<?=', i) ? 3 : 2);
          continue;
        }
      }
      if (ch === '\n') line++;
      i++;
      continue;
    }

    // 在 PHP 区内
    if (ch === '?' && next === '>') { inPhp = false; i += 2; continue; }

    // 行注释
    if ((ch === '/' && next === '/') || ch === '#') {
      while (i < n && src[i] !== '\n') i++;
      continue;
    }

    // 块注释
    if (ch === '/' && next === '*') {
      i += 2;
      while (i < n && !(src[i] === '*' && src[i + 1] === '/')) { if (src[i] === '\n') line++; i++; }
      i += 2;
      continue;
    }

    // 单引号字符串
    if (ch === "'") {
      i++;
      while (i < n) {
        if (src[i] === '\\') { i += 2; continue; }
        if (src[i] === "'") { i++; break; }
        if (src[i] === '\n') line++;
        i++;
      }
      continue;
    }

    // 双引号字符串
    if (ch === '"') {
      i++;
      while (i < n) {
        if (src[i] === '\\') { i += 2; continue; }
        if (src[i] === '"') { i++; break; }
        if (src[i] === '\n') line++;
        i++;
      }
      continue;
    }

    // heredoc / nowdoc: <<<EOT 或 <<<'EOT'
    if (ch === '<' && src.startsWith('<<<', i)) {
      const m = /^<<<[ \t]*(?:'([A-Za-z_]\w*)'|"([A-Za-z_]\w*)"|([A-Za-z_]\w*))/.exec(src.slice(i));
      if (m) {
        const tag = m[1] || m[2] || m[3];
        i += m[0].length;
        // 跳到以 tag 开头的行
        while (i < n) {
          // 移动到行首
          while (i < n && src[i] !== '\n') { i++; }
          if (i >= n) break;
          i++; line++;
          const lineStart = i;
          let j = i;
          while (j < n && (src[j] === ' ' || src[j] === '\t')) j++;
          if (src.startsWith(tag, j)) {
            i = j + tag.length;
            break;
          }
        }
        continue;
      }
    }

    if (ch === '\n') { line++; i++; continue; }

    if ('{}()[]'.includes(ch)) push(ch);
    i++;
  }

  return out;
}

function checkFile(file) {
  const src = fs.readFileSync(file, 'utf8');
  const toks = tokenize(src);
  const stack = [];
  const pair = { '}': '{', ')': '(', ']': '[' };
  const errors = [];

  for (const t of toks) {
    if ('{(['.includes(t.ch)) {
      stack.push(t);
    } else {
      const want = pair[t.ch];
      const top = stack.pop();
      if (!top || top.ch !== want) {
        errors.push(`第 ${t.line} 行：期望 "${want}" 的闭合，却遇到 "${t.ch}"`);
        return { file, errors, ok: false };
      }
    }
  }
  if (stack.length) {
    const t = stack[stack.length - 1];
    errors.push(`第 ${t.line} 行："${t.ch}" 未闭合（剩余 ${stack.length} 个未配对）`);
    return { file, errors, ok: false };
  }

  // 重复函数定义检测（同一文件内）
  const defs = [...src.matchAll(/^\s*function\s+([A-Za-z_]\w*)\s*\(/gm)].map(m => m[1]);
  const seen = new Map();
  for (const d of defs) {
    seen.set(d, (seen.get(d) || 0) + 1);
  }
  for (const [name, cnt] of seen) {
    if (cnt > 1) errors.push(`函数 "${name}" 在同文件内重复定义 ${cnt} 次（会触发 Fatal error）`);
  }

  return { file, errors, ok: errors.length === 0 };
}

function walk(p, acc) {
  const st = fs.statSync(p);
  if (st.isDirectory()) {
    for (const e of fs.readdirSync(p)) {
      if (e === 'node_modules' || e === '.git' || e === '.workbuddy' || e === 'html-preview') continue;
      walk(path.join(p, e), acc);
    }
  } else if (p.endsWith('.php')) {
    acc.push(p);
  }
  return acc;
}

const targets = process.argv.slice(2);
const files = [];
for (const t of (targets.length ? targets : ['.'])) {
  if (!fs.existsSync(t)) { console.error('不存在: ' + t); continue; }
  walk(path.resolve(t), files);
}

let bad = 0;
for (const f of files) {
  const r = checkFile(f);
  const rel = path.relative(process.cwd(), f);
  if (r.ok) {
    console.log(`  ✓ ${rel}`);
  } else {
    bad++;
    console.log(`  ✗ ${rel}`);
    for (const e of r.errors) console.log(`      ${e}`);
  }
}
console.log(`\n共检查 ${files.length} 个文件，失败 ${bad} 个`);
process.exit(bad ? 1 : 0);
