#!/usr/bin/env bash
#
# 主题目录自动备份
#
# 约定：任何对 themes/ 下主题目录的修改、删除、替换操作之前，
#       必须先运行本脚本完成备份，禁止不备份直接删除主题目录。
#
# 用法（Git Bash）：
#   ./tools/backup-theme.sh                    # 备份全部主题
#   ./tools/backup-theme.sh firefighter        # 备份指定主题
#   ./tools/backup-theme.sh firefighter 回滚前 # 附带说明，写入 manifest.txt
#
# 产物：.workbuddy/backups/themes/<YYYYMMDD-HHMMSS>/
#       每个主题一个子目录，manifest.txt 记录备份时间、来源与文件数。
#

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
THEMES_DIR="$ROOT/themes"
BACKUP_ROOT="$ROOT/.workbuddy/backups/themes"
STAMP="$(date +%Y%m%d-%H%M%S)"
DEST="$BACKUP_ROOT/$STAMP"
NOTE="${2:-}"

if [[ ! -d "$THEMES_DIR" ]]; then
  echo "错误：主题目录不存在：$THEMES_DIR" >&2
  exit 1
fi

if [[ $# -gt 0 && "$1" != "all" ]]; then
  targets=("$THEMES_DIR/$1")
  if [[ ! -d "${targets[0]}" ]]; then
    echo "错误：主题目录不存在：${targets[0]}" >&2
    echo "可用主题：$(ls -1 "$THEMES_DIR" | tr '\n' ' ')" >&2
    exit 1
  fi
else
  targets=()
  for d in "$THEMES_DIR"/*/; do
    [[ -d "$d" ]] && targets+=("$d")
  done
fi

if [[ ${#targets[@]} -eq 0 ]]; then
  echo "错误：未找到任何主题目录" >&2
  exit 1
fi

mkdir -p "$DEST"

{
  echo "backup_time=$(date '+%Y-%m-%d %H:%M:%S %z')"
  echo "source=$THEMES_DIR"
  echo "note=$NOTE"
  echo "targets=${#targets[@]}"
} > "$DEST/manifest.txt"

for src in "${targets[@]}"; do
  name="$(basename "$src")"
  cp -a "$src" "$DEST/$name"
  count="$(find "$src" -type f | wc -l | tr -d ' ')"
  echo "$name files=$count" >> "$DEST/manifest.txt"
  echo "已备份：$name（$count 个文件）"
done

echo "备份完成：$DEST"
