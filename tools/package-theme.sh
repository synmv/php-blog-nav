#!/usr/bin/env bash
#
# 打包「烈火消防 FIRETECH」主题部署包
# 只含线上运行必需的 8 个文件，按 themes/firefighter/ 目录结构组织。
#
# 用法（Git Bash）：
#   ./tools/package-theme.sh
# 产物：项目根目录 dist/firefighter-theme-deploy.zip
#
set -euo pipefail

# 项目根目录（脚本位于 tools/ 下）
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
THEME_DIR="$ROOT/themes/firefighter"
OUT="$ROOT/dist/firefighter-theme-deploy.zip"
STAGE="$ROOT/.deploy-stage"

# 需要打包的文件（相对 themes/firefighter/）
FILES=(
  "theme.json"
  "tokens.css"
  "theme.css"
  "layout/header.php"
  "layout/footer.php"
  "assets/theme.js"
  "assets/cover.svg"
  "assets/screenshot.png"
)

echo "==> 清理旧产物"
rm -rf "$STAGE" "$OUT"
mkdir -p "$(dirname "$OUT")"

echo "==> 校验源文件"
for f in "${FILES[@]}"; do
  if [ ! -f "$THEME_DIR/$f" ]; then
    echo "  缺失: themes/firefighter/$f" >&2
    exit 1
  fi
done
echo "   8 个文件全部存在"

echo "==> 暂存到 .deploy-stage/themes/firefighter/"
mkdir -p "$STAGE/themes/firefighter"
for f in "${FILES[@]}"; do
  mkdir -p "$(dirname "$STAGE/themes/firefighter/$f")"
  cp "$THEME_DIR/$f" "$STAGE/themes/firefighter/$f"
done

echo "==> 打包 $OUT"
# 用 Python 内置 zipfile（跨平台，无需外部 zip 工具）
PYTHON="$(command -v python3 || command -v python || echo '')"
if [ -z "$PYTHON" ]; then
  echo "  错误：未找到 python，无法打包 zip。" >&2
  exit 1
fi
"$PYTHON" - "$STAGE" "$OUT" <<'PYEOF'
import os, sys, zipfile
stage, out = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
    for root, _dirs, files in os.walk(stage):
        for name in files:
            full = os.path.join(root, name)
            rel = os.path.relpath(full, stage).replace("\\", "/")
            z.write(full, rel)
print("  打包文件数：", end="")
with zipfile.ZipFile(out) as z:
    print(len(z.namelist()))
PYEOF

echo "==> 清理暂存目录"
rm -rf "$STAGE"

echo ""
echo "打包完成：$OUT"
echo "上传方法：解压后将 themes/ 目录内容上传到服务器站点根目录同路径即可。"
