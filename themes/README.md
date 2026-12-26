# 主题开发指南

一个主题就是 `themes/` 下的一个目录。**最小可用主题只需要两个文件**（`theme.json` + `tokens.css`），不需要写任何模板。

---

## 目录结构

```
themes/
├── _base/                    ← 骨架层，所有主题的兜底（不要删）
│   ├── layout/
│   │   ├── header.php        文档头：<head> + 站点头部 + 导航
│   │   ├── footer.php        文档尾
│   │   ├── layout.php        页面容器：头部 + 闪存消息 + 内容 + 侧栏 + 页脚
│   │   ├── list.php          列表页（首页 / 分类 / 标签 / 搜索共用）
│   │   ├── post.php          文章详情
│   │   ├── nav.php           网址导航
│   │   ├── about.php         关于页
│   │   ├── notfound.php      404 / 空状态
│   │   └── partials/
│   │       ├── sidebar.php
│   │       ├── post-card.php
│   │       ├── pagination.php
│   │       └── featured-nav.php
│   ├── tokens.css            令牌默认值（无主题时的工厂默认）
│   └── base.css              （当前骨架样式在 assets/css/style.css）
├── naturalist/               ← 内置主题：博物学图鉴
│   ├── theme.json
│   ├── tokens.css            颜色 / 字体 / 圆角 —— 换肤主战场
│   ├── theme.css             装饰性规则（可选）
│   └── assets/cover.svg      主题私有资源
└── minimal/                  ← 内置主题：简约靛蓝（零模板，纯令牌）
    ├── theme.json
    └── tokens.css
```

---

## 三层样式分工

前台按以下顺序加载，后面的覆盖前面的：

| 顺序 | 文件 | 职责 | 硬编码颜色 |
|------|------|------|-----------|
| 1 | `assets/css/style.css` | 结构、组件、响应式 | **不允许**（全部 `var(--*)`） |
| 2 | `themes/<当前主题>/tokens.css` | 颜色、字体、圆角、阴影 | 允许（这就是令牌层） |
| 3 | `themes/<当前主题>/theme.css` | 渐变、纹理、装饰细节（可选） | 允许 |

**结论：改配色只改 `tokens.css`，不要碰 `style.css`。**

---

## 创建主题：三步

### 1. 建目录与 `theme.json`

```bash
mkdir -p themes/mytheme
```

```json
{
  "name": "我的主题",
  "version": "1.0.0",
  "author": "your-name",
  "description": "一句话描述。",
  "requires": { "base": "1" },
  "supports": {
    "dark_mode": true,
    "post_cover": true,
    "sidebar": true,
    "featured_nav": true,
    "home_cover": true
  }
}
```

`name` 是唯一必填字段。`supports` 决定骨架层渲染哪些模块：

| 能力 | 关闭后的行为 |
|------|-------------|
| `sidebar` | 不渲染侧边栏，主栏占满宽度 |
| `featured_nav` | 首页不显示「精选导航」区块 |
| `home_cover` | 首页不显示封面插画（上传的封面也不显示） |
| `dark_mode` | 不显示明暗切换按钮 |

> 这是**兼容性防线**：主题声明「不支持侧栏」时，骨架会自动收起栅格，而不是塌成一列空白。

### 2. 写 `tokens.css`

完整令牌清单（照抄后改值即可）：

```css
:root {
  /* 底色与文字 */
  --paper:  #ffffff;     /* 页面底色 */
  --paper2: #fbfbfd;     /* 卡片底色 */
  --ink:    #1a1c22;     /* 主文字 */
  --ink2:   #5f6472;     /* 次要文字 */

  /* 主色 / 辅色 / 描边 */
  --green:  #4f46e5;     /* 强调色（按钮、激活态、标题线） */
  --green2: #818cf8;     /* 强调色浅版（悬停） */
  --pale:   #eef0fe;     /* 强调色极浅底（标签、提示块） */
  --line:   #e3e5ec;     /* 分隔线、边框 */
  --gold:   #0ea5e9;     /* 点缀色（编号、小标题） */
  --red:    #dc2626;     /* 错误色 */

  /* 语义色 */
  --on-accent: #fff;     /* 强调色上的文字 */
  --danger-bg: #fef2f2;  /* 错误提示底 */
  --warn-bg:   #fffbeb;  /* 警告提示底 */
  --warn-line: #fde68a;

  /* 装饰渐变与代码块 */
  --hero-grad: linear-gradient(165deg, #f5f6ff, #fff 62%, #f0f4ff);
  --card-grad: linear-gradient(150deg, #f3f4ff, #eef1fe);
  --code-bg:   #1e2233;
  --code-ink:  #e6e9f5;

  /* 悬浮按钮 */
  --btn-grad:  linear-gradient(160deg, #6366f1, #4f46e5 55%, #4338ca);
  --btn-grad-hover: linear-gradient(160deg, #7c7ff5, #5b52ea 55%, #4c40d4);
  --btn-ink:   #fff;
  --btn-line-hover: #a5b4fc;

  /* 形状、阴影、字体 */
  --radius: 10px;
  --shadow: 0 2px 16px rgba(24, 26, 34, .07);
  --font-sans: -apple-system, BlinkMacSystemFont, "PingFang SC", sans-serif;
  --font-serif: "Songti SC", Georgia, serif;   /* 标题字体；想用黑体就指向 --font-sans */
}
```

### 3. 刷新后台「站点设置 → 外观主题」

主题会立即出现在列表中，点选 + 保存即可。无需改代码、无需清缓存（资源 URL 带 `filemtime` 版本号）。

---

## 进阶：覆盖模板

想让主题的**布局**也与众不同，就在主题目录下建同名的 `layout/` 文件：

```
themes/mytheme/layout/
├── header.php      → 覆盖 themes/_base/layout/header.php
└── list.php        → 覆盖 themes/_base/layout/list.php
```

**未覆盖的模板自动继承 `_base`**，所以可以只改一个文件。例如只想要不同的首页封面区，就只覆盖 `header.php`。

模板可用的变量（由 `index.php` 控制器传入）：

| 模板 | 变量 |
|------|------|
| `layout.php` | `$view`（当前页面模板名）、以及全部业务变量 |
| `list.php` | `$title`、`$posts`、`$pg`、`$showFeatured`、`$searchLinks` |
| `post.php` | `$post`、`$postId`、`$tags`、`$comments` |
| `nav.php` | `$groups`、`$byCat` |
| `about.php` | —（自行调用 `setting()`） |
| `partials/post-card.php` | `$post` |
| `partials/pagination.php` | `$pg`、`$pageLink`（生成第 N 页链接的回调） |
| `partials/sidebar.php` | 自行调用 `sidebar_data()` |

模板中可用的助手函数：

```php
e($str)                  // HTML 转义，所有输出都要过
url('post', ['slug'=>…]) // 前台链接
admin_url('posts.php')   // 后台链接
base_url()               // 站点根路径
media_url($path)         // 媒体地址解析（封面图等）
setting('site_name')     // 站点设置
asset_url('assets/…')    // 带版本号的静态资源
theme_asset('assets/x')  // 带版本号的主题私有资源
theme_media('assets/x')  // 主题私有资源，不存在返回空串
theme_supports('dark_mode') // 能力判断
theme_view('partials/post-card', ['post'=>$p]) // 渲染子模板
```

---

## 暗色模式

在 `tokens.css` 中提供两套令牌即可，**不要写重复的选择器规则**：

```css
/* 跟随系统偏好 */
@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) {
    --paper: #191a17;
    --ink: #e6e3d9;
    /* …其余令牌… */
  }
}

/* 用户手动切换时覆盖 */
html[data-theme="dark"] {
  --paper: #191a17;
  --ink: #e6e3d9;
  /* …同上… */
}
```

切换逻辑由 `assets/js/main.js` 负责（写 `localStorage.theme_mode` + `html[data-theme]`），主题无需写 JS。防闪烁脚本已内置在 `header.php` 的 `<head>` 中。

---

## 常见坑

| 现象 | 原因 | 解法 |
|------|------|------|
| 改了 tokens 没变化 | 浏览器缓存了旧 CSS | 本项目已用 `filemtime` 版本号，硬刷新一次即可 |
| 换了主题颜色不变 | 用了 `#fff` 之类的字面量覆盖了令牌 | 只写 `var(--*)` |
| 页面白屏 | 覆盖的模板缺少变量 | 删掉该模板让它回退 `_base` |
| 后台看不到新主题 | `theme.json` 不是合法 JSON 或缺 `name` | 用 JSON 校验器过一遍 |
| 主题名后显示「无封面」 | `supports.home_cover` 为 false | 想显示封面就设为 true |
