# 博客 + 网站导航系统（PHP + MySQL）

一套**不依赖任何框架**的原生 PHP + MySQL 程序，同时具备博客与网址导航功能，包含完整的前台展示与后台管理。

## 功能一览

| 模块 | 前台 | 后台 |
|------|------|------|
| 博客 | 文章列表、详情、分类筛选、标签筛选、搜索、评论提交、侧边栏（热门文章/标签云） | 文章增删改查、草稿/发布、封面（URL 或本地上传）、摘要、标签关联 |
| 网址导航 | 首页精选区块、分类网址卡片、点击计数与跳转统计、搜索联动、站点 favicon 图标（缺失自动降级首字母） | 导航分类管理、链接增删改查、排序、点击数查看、一键抓取站点图标 |
| 站点 | 首页（封面图可后台替换）、关于页、响应式布局、明暗切换 | 评论审核、站点信息设置、首页封面 URL/上传、登录鉴权、CSRF 防护 |
| 主题 | 多主题切换、设计令牌驱动、模板按需覆盖、暗色模式 | 主题选择、前台预览、访客自选开关 |
| 站外接入 | — | API 令牌管理、供外部工具推送文章与网址 |

## 环境要求

- PHP **8.0+**（需开启 `pdo`、`pdo_mysql`、`session` 扩展）
- MySQL **5.7+** 或 MariaDB **10.2+**
- Web 服务器：Nginx / Apache / PHP 内置服务器均可

## 快速安装

1. **放置项目**：把整个 `php-blog-nav` 目录放到 Web 服务器根目录（例如 Apache 的 `htdocs`、Nginx 的站点根目录）。

2. **访问安装向导**：直接打开主域名即可（如 `https://blog.example.com`）。程序会检测 `includes/config.php` 是否存在，未安装时 **302 自动跳转** 到 `install.php`；已安装则正常打开首页，不会再来回跳。也可以手动打开：

   ```
   http://你的域名/php-blog-nav/install.php
   ```

   首次访问会先进入**主域名输入页**，填写本站对外访问地址（例如 `https://blog.example.com`，须为合法的 http(s) 地址；为空或格式无效会被拦截提示）。提交后直接进入安装向导，填写数据库主机、端口、库名、账号密码，以及管理员账号密码，点击「开始安装」。主域名会写入配置文件与数据库（`site_url`），供后续生成绝对链接与 API 地址。

   > **共享主机（虚拟主机）注意**：主机商通常已分配好固定的数据库（如 `db_466860_1`）和账号（如 `USER466860_blog`），该账号只有这个库的读写权限、没有建库权限。此时**不要勾选**「自动创建数据库」，直接填入主机商提供的库名即可；勾选会自动执行 `CREATE DATABASE`，会导致 `1044 数据库被拒绝` 错误。

3. **删除安装文件**：安装完成后，**务必删除根目录的 `install.php`**，防止被他人重装。

4. **访问站点**：
   - 前台：`http://你的域名/php-blog-nav/index.php`
   - 后台：`http://你的域名/php-blog-nav/admin/login.php`

> 如果你的 PHP 版本较低或没有 `password_hash`，请使用 PHP 8.0+。

### 手动安装（不用向导）

1. 在 MySQL 中新建数据库：`CREATE DATABASE blog_nav CHARACTER SET utf8mb4;`
2. 导入 `install.sql`：`mysql -u root -p blog_nav < install.sql`
3. 复制 `includes/config.example.php` 为 `includes/config.php`，填写数据库信息。
4. 用 PHP 生成管理员密码哈希并插入 `users` 表：
   ```php
   echo password_hash('你的密码', PASSWORD_DEFAULT);
   ```
   ```sql
   INSERT INTO users (username, password, nickname) VALUES ('admin', '上面生成的哈希', '管理员');
   ```

## 目录结构

```
php-blog-nav/
├── index.php              前台入口（控制器：只解析路由与取数，渲染交给主题）
├── api.php                站外接入 API 入口（令牌鉴权，推送文章/网址）
├── go.php                 导航链接跳转与点击统计
├── install.php            可视化安装向导（用完请删除）
├── install.sql            建表脚本 + 示例数据
├── .htaccess              安全配置（拦截内部目录/敏感文件、静态缓存、压缩）
├── includes/
│   ├── config.php         数据库配置（安装后生成）
│   ├── config.example.php 配置模板
│   ├── db.php             PDO 数据库封装
│   ├── functions.php      公共函数、CSRF、缓存、分页窗口、侧边栏数据
│   ├── theme.php          主题发现/解析/渲染（theme_view / theme_asset）
│   ├── auth.php           登录鉴权
│   ├── header.php         兼容层（转调主题模板）
│   └── footer.php         兼容层（转调主题模板）
├── themes/                主题目录（详见 themes/README.md）
│   ├── _base/layout/      骨架模板：所有主题的兜底层
│   ├── naturalist/        内置主题：博物学图鉴
│   └── minimal/           内置主题：简约靛蓝（零模板，纯令牌）
├── admin/
│   ├── _layout.php        后台布局（菜单、顶部栏）
│   ├── login.php / logout.php
│   ├── index.php          仪表盘
│   ├── posts.php          文章管理
│   ├── categories.php     分类管理
│   ├── tags.php           标签管理
│   ├── links.php          网址导航管理
│   ├── comments.php       评论审核
│   └── settings.php       站点设置 + 外观主题 + API 令牌管理
├── assets/
│   ├── css/style.css      骨架样式（结构 + 组件，颜色全部走令牌）
│   └── js/main.js         通用交互脚本（含明暗切换）
├── uploads/               上传目录（含 .htaccess 禁执行脚本）
├── cache/                 文件缓存（运行时自动创建，Web 不可访问）
└── tools/php-check.js     PHP 结构校验脚本（无 PHP 环境时的自检工具）
```

## 数据表说明

| 表名 | 用途 |
|------|------|
| `users` | 后台管理员 |
| `posts` | 文章主体 |
| `categories` / `tags` / `post_tags` | 分类、标签及多对多关联 |
| `comments` | 评论（`status=0` 待审核，`1` 已通过） |
| `nav_categories` / `nav_links` | 导航分类与链接 |
| `settings` | 站点名称、主域名、描述、关键词、页脚文字、首页封面图、API 令牌哈希、站外接入开关与名称、当前主题（`theme`）、访客自选开关（`theme_user_switch`） |

## 多主题切换

前台外观由主题控制，**换肤不改任何数据**：文章、分类、标签、网址、评论、设置全部原样保留。

### 怎么换

后台「站点设置 → 外观主题」→ 选择主题卡片 → 保存。列表中还会显示每个主题的能力标签（暗色 / 侧栏 / 精选导航 / 无封面），并可直接「预览前台」。

### 内置主题

| 主题 | 风格 | 说明 |
|------|------|------|
| `naturalist` 博物学图鉴 | 纸感底色 + 墨绿 + 烫金 + 宋体标题 | 默认主题，适合读书笔记与知识整理 |
| `minimal` 简约靛蓝 | 纯白底 + 靛蓝强调色 + 无衬线标题 + 大圆角 | **零模板**，只替换设计令牌，用于验证继承机制 |

### 三层样式结构

```
assets/css/style.css          结构 + 组件（颜色全部走 var(--*)，零硬编码）
themes/<主题>/tokens.css       设计令牌（颜色/字体/圆角/阴影）← 换肤改这里
themes/<主题>/theme.css        装饰层（渐变、纹理，可选）
```

### 模板继承

前台模板在 `themes/_base/layout/`，主题可以只覆盖想改的部分：

```
themes/我的主题/layout/header.php   → 覆盖首页封面区
（其他页面自动继承 _base，无需复制）
```

### 暗色模式

`tokens.css` 提供浅色 + 暗色两套令牌，跟随系统偏好；导航栏的半月图标可手动切换，选择记录在 `localStorage`。防闪烁脚本内置于 `<head>`。

### 访客自选

打开「允许访客自选主题」后，访客的偏好按 Cookie 记住 30 天；关闭则所有访客统一使用后台所选主题。

> 完整的主题开发规范、令牌清单、可用变量与助手函数，见 **[themes/README.md](themes/README.md)**。

---

## 部署安全

项目自带根目录 `.htaccess`，Apache 下开箱生效（需 `AllowOverride All`）。要点：

| 配置 | 作用 |
|------|------|
| 拦截 `.workbuddy/`、`docs/`、`html-preview/`、`cache/` | 项目记忆、设计文档、预览快照、编译缓存不可通过 URL 访问 |
| 拦截 `.sql` / `.md` / `.log` / `config.example.php` | `install.sql` 泄露完整表结构是典型信息泄露面 |
| 拦截 `themes/*/layout/` | 模板只能被 PHP include，不能直接请求 |
| `uploads/.htaccess` 关闭 PHP 解析 | 即使上传了伪装成图片的脚本也无法执行 |
| 静态资源 30 天缓存 + gzip | 配合 `?v=mtime` 版本号，换肤后自动失效 |

**Nginx 等价配置**（放进 server 块）：

```nginx
location ~ ^/(\.workbuddy|docs|html-preview|cache)/ { deny all; }
location ~ ^/themes/[^/]+/layout/ { deny all; }
location ~* \.(sql|md|log)$ { deny all; }
location ^~ /uploads/ {
    location ~ \.(php|phtml|phar)$ { deny all; }
}
```

此外程序层面已加固：

- Session Cookie 启用 `HttpOnly` + `SameSite=Lax`，HTTPS 下自动加 `Secure`
- 全站输出 `X-Frame-Options`、`X-Content-Type-Options`、`Referrer-Policy`、CSP、`Permissions-Policy`
- 正文净化只在**写入时**执行一次，输出时不再重复解码（避免技术文章的代码示例被吃掉）
- 评论增加蜜罐字段，机器人提交会被静默丢弃

---

## 站外接入 API（让 WorkBuddy 等工具推送内容）

后台「站点设置 → 站外接入」提供完整的接入配置：

1. **启用 / 停用**：在「启用状态」下拉框选择后点「保存接入配置」，保存后立即生效（停用后接口返回 503）。
2. **生成令牌**：点击「生成 API 令牌」；**令牌只在生成时显示一次**，服务端仅保存哈希，丢失后重新生成即可，旧令牌立即失效。启用站外接入前必须先有令牌，否则保存时会被拦截并提示。
3. **接入名称**（选填）：给这条接入起个备注名，便于区分不同来源。

> 状态条会实时显示「已启用/已停用 · 令牌是否已配置」以及当前接入名称，方便核对当前配置。

接口地址：`http://你的域名/php-blog-nav/api.php`，仅接受 **POST**，鉴权任选其一：

- 请求头 `Authorization: Bearer <令牌>`
- 请求头 `X-API-Token: <令牌>`
- JSON 请求体中的 `token` 字段

### 支持的动作（请求体 `action`）

| action | 作用 | 主要参数 |
|--------|------|----------|
| `ping` | 测试令牌是否有效 | 无 |
| `catalog` | 获取现有分类/标签/导航分类的 ID | 无 |
| `post.create` | 新建文章 | `title`、`content`（必填），`excerpt`、`category`、`tags`、`slug`、`cover`、`status`、`client_id` |
| `link.create` | 新增单条网址 | `name`、`url`（必填），`category`、`description`、`icon`、`sort_order`、`client_id` |
| `link.batch` | 批量新增网址（≤50 条） | `links`: 对象数组，每项同 `link.create` |
| `post.update` | 更新文章（传任意子集字段，未传保持不变） | `id`（或 `post_id`），`title`、`content`、`excerpt`、`category`、`tags`、`slug`、`cover`、`status`、`client_id` 可选 |
| `post.delete` | 删除文章（同时删除标签关联；本系统上传的封面会一并清理） | `id`（或 `post_id`）、`client_id` |
| `link.update` | 更新网址（传任意子集字段） | `id`（或 `link_id`），`name`、`url`、`category`、`description`、`icon`、`sort_order`、`client_id` 可选；`url` 与其他网址重复返回 409 |
| `link.delete` | 删除网址 | `id`（或 `link_id`）、`client_id` |
| `moment.create` | 发布说说 | `content`、`images`（图片地址数组，≤9 张）、`status`、`client_id` |
| `moment.update` | 更新说说（`images: []` 清空图片，`status=0` 隐藏） | `id`（或 `moment_id`），`content`、`images`、`status`、`client_id` 可选 |
| `moment.delete` | 删除说说 | `id`（或 `moment_id`）、`client_id` |
| `upload` | 上传图片到 `uploads/` 并返回可访问地址 | `multipart/form-data`：`file`（或 `image`）必填，`purpose` 可选 |

> 分类与标签可直接传**名称**，不存在时自动创建（原子 upsert，并发安全）；`status=0` 存为草稿，默认 `1` 发布。成功返回 `{"ok":true,...}`，失败返回 `{"ok":false,"error":"..."}` 及对应 HTTP 状态码（400/401/404/405/409/413/503/500）。
>
> `upload` 的 `purpose` 取值：`image`（默认，≤2MB）、`post`（正文图片，≤8MB）、`post-cover`（文章封面，≤3MB）、`moment`（说说图片，≤2MB）、`link-icon`（网址图标，≤1MB）、`avatar`（头像，≤2MB）；支持 jpg/png/gif/webp。也可直接以 multipart 表单提交 `post.update` 并附带 `cover` 文件上传新封面。
>
> `icon` 可传 emoji（如 `🔗`）或图片地址（`https://…/favicon.ico`）；留空时前台自动使用该网址的 `/favicon.ico`。`cover` 支持 `http(s)://` 外链或站点内相对路径（如 `uploads/cover.jpg`）。

### 幂等写入（防重复）

`post.create`、`link.create`、`moment.create` 及全部更新/删除动作（`post.update`、`post.delete`、`link.update`、`link.delete`、`moment.update`、`moment.delete`）支持可选参数 `client_id`（字母、数字及 `. _ : -`，最长 64 字符）。同一 `client_id` 重复提交时，服务端不会重复写入，而是返回已有记录并带 `duplicate:true` 标记。这对「客户端超时重试」尤其有用——用同一次操作生成的唯一 `client_id` 即可保证只写一次。更新/删除动作的幂等键由 `client_id` 与请求内容指纹组成，同一 `client_id` 改传不同内容视为不同请求。

> 幂等依赖 `api_idempotency` 表（安装向导会自动创建）。老站点升级时请执行一次增量建表：
> ```sql
> CREATE TABLE IF NOT EXISTS `api_idempotency` (
>   `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
>   `key` VARCHAR(64) NOT NULL,
>   `action` VARCHAR(32) NOT NULL,
>   `record_id` INT UNSIGNED NOT NULL,
>   `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
>   PRIMARY KEY (`id`),
>   UNIQUE KEY `uk_key_action` (`key`, `action`)
> ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
> ```
> 若未建该表，幂等会自动降级（仍可正常写入，只是不防重复），并在服务器日志留下提示。

### 点击计数与搜索性能

- **点击计数**：`go.php` 使用 `UPDATE nav_links SET clicks = clicks + 1 WHERE id = ?` 原子自增，InnoDB 行锁保证并发下计数不丢失；先校验目标地址合法性，非法链接不计数、不跳转。
- **排序索引**：`nav_links.clicks` 建有 `idx_clicks` 索引，热门排序（`ORDER BY clicks DESC`）与侧边栏/精选导航/搜索联动均可走索引。
- **搜索匹配**：站点搜索对文章标题/正文、链接名称/描述使用 `LIKE '%q%'` 前导通配。这是 MySQL 5.7 下对中文最可靠、结果最一致的做法（原生 `FULLTEXT` 依赖空格分词，对中文需 `ngram` 解析器且会改变匹配粒度）。数据量很大时再考虑 MySQL 8.0 或引入 ngram `FULLTEXT`/独立搜索方案。

> 老站点升级时，为 `nav_links.clicks` 补建排序索引（安装向导会自动创建）：
> ```sql
> ALTER TABLE `nav_links` ADD KEY `idx_clicks` (`clicks`);
> ```

> 老站点升级时，放宽图标与封面字段长度（新安装已内置，用于存 favicon 地址）：
> ```sql
> ALTER TABLE `nav_links` MODIFY `icon` VARCHAR(500) DEFAULT NULL COMMENT '站点图标：favicon 地址或 emoji';
> ALTER TABLE `posts` MODIFY `cover` VARCHAR(500) DEFAULT NULL COMMENT '封面图：外链或 uploads/ 路径';
> ```

### 调用示例

```bash
# 1) 测试连通
curl -X POST "http://你的域名/php-blog-nav/api.php" \
  -H "Authorization: Bearer 你的令牌" \
  -H "Content-Type: application/json" \
  -d '{"action":"ping"}'

# 2) 让 WorkBuddy 写文章
curl -X POST "http://你的域名/php-blog-nav/api.php" \
  -H "Authorization: Bearer 你的令牌" \
  -H "Content-Type: application/json" \
  -d '{
    "action": "post.create",
    "title": "AI 生成的一篇文章",
    "content": "<p>正文 HTML</p>",
    "category": "技术随笔",
    "tags": ["PHP", "AI"],
    "status": 1
  }'

# 3) 批量收录网址
curl -X POST "http://你的域名/php-blog-nav/api.php" \
  -H "Authorization: Bearer 你的令牌" \
  -H "Content-Type: application/json" \
  -d '{
    "action": "link.batch",
    "links": [
      {"name": "MDN", "url": "https://developer.mozilla.org", "category": "设计资源"}
    ]
  }'

# 4) 更新 / 删除（传任意子集字段；删除时只需 id）
curl -X POST "http://你的域名/php-blog-nav/api.php" \
  -H "Authorization: Bearer 你的令牌" \
  -H "Content-Type: application/json" \
  -d '{"action":"post.update","id":12,"title":"新标题","status":0}'

curl -X POST "http://你的域名/php-blog-nav/api.php" \
  -H "Authorization: Bearer 你的令牌" \
  -H "Content-Type: application/json" \
  -d '{"action":"link.delete","id":5}'

# 5) 上传图片（multipart），返回的 url 可直接填入 cover / icon / images
curl -X POST "http://你的域名/php-blog-nav/api.php" \
  -H "Authorization: Bearer 你的令牌" \
  -F "action=upload" -F "purpose=post" -F "file=@D:/images/demo.png"
```

在 WorkBuddy 里可直接说：「调用本站 API，把刚才整理的 10 个网址用 `link.batch` 收录到『设计资源』分类」，并提供接口地址与令牌即可。

> 安全提示：令牌等同于后台写权限，勿写在前端代码或公开仓库中；建议全站启用 HTTPS。

## 本地快速预览（可选）

如果没有 Apache/Nginx，可用 PHP 内置服务器：

```bash
cd php-blog-nav
php -S 127.0.0.1:8000
```

然后访问 `http://127.0.0.1:8000/install.php`。注意本地需已启动 MySQL。

## 安全建议

- 安装后立即删除 `install.php`，并修改默认管理员密码。
- 生产环境关闭 `display_errors`（`install.php` 仅在「未安装」阶段开启错误显示，检测到 `includes/config.php` 后自动关闭；装完仍建议删除向导）。
- 后台所有写操作（含删除与评论审核）均为 POST 并带 CSRF 校验，登录表单同样校验 CSRF；前台输出统一经过 `e()` 转义。
- 登录 15 分钟内连续失败 5 次会锁定 10 分钟（基于 Session，建议生产环境再配合验证码/WAF）；前台评论同一会话 60 秒内最多成功提交 3 条，并对昵称、邮箱、正文做长度与格式校验。
- 数据库与 API 异常只写入服务器日志，客户端仅收到通用错误文案。
- 文章正文保存时做基础净化（移除脚本、样式、内联事件与 `javascript:` 协议），但仍应由可信管理员录入；如开放前台投稿需引入完整白名单过滤。
- 安装向导检测到 `includes/config.php` 后会自动锁定，避免重复安装清空数据。
- 定期备份数据库。

## 常见问题

**Q：数据库连接失败？**
检查 `includes/config.php` 中的 host/port/账号密码；确认 MySQL 已启动。共享主机下，账号通常只有固定库的读写权限，请勿在安装向导勾选「自动创建数据库」，直接用主机商分配的库名即可。

**Q：安装时报 `1050 Table 'users' already exists`（表已存在）？**
说明这个数据库里已经有本程序的数据表，通常是上一次安装中途失败留下的。安装向导现在**可以安全重复执行**：`CREATE TABLE IF NOT EXISTS` + `INSERT IGNORE`，已存在的表和示例数据会自动跳过，不会覆盖你的数据 —— 直接再点一次「开始安装」即可，不用手动删表。
如果要彻底推倒重来，勾选第 2 步的「清空并重建数据表」（会删除该库中本程序的文章、评论、导航链接），再提交。
> 结构差异也会自动兼容：`posts.cover`、`nav_links.icon` 缺失或长度不足时会自动补建/放宽到 `VARCHAR(500)`。

**Q：访问主域名没有跳到安装向导，而是白屏 / 500？**
程序对「是否已安装」的判定只看 `includes/config.php`：文件缺失或损坏时，所有入口（首页、后台、`api.php`、`go.php`）会在连接数据库之前统一 302 到 `install.php`；文件正常则一律放行，即使数据库暂时连不上也不会跳回安装页（避免「首页 ⇄ 安装页」死循环）。若仍不跳转，按顺序排查：

1. 访问 `https://你的域名/install.php` 能否打开。打不开说明文件没上传全，先补齐 `install.php` 与 `install.sql`。
2. 看首页返回码：`curl -I https://你的域名/` 应为 `302` 且 `Location` 指向 `/install.php`。若是 `403/404`，多为域名绑定的站点根目录不是本项目目录，或 `DirectoryIndex` 没指向 `index.php`（仓库自带 `.htaccess` 已声明 `DirectoryIndex index.php`，Nginx 需在站点配置里写 `index index.php;`）。
3. 若是 `500` 且页面无任何输出，说明 PHP 在跳转前就报错了，检查 PHP 版本是否 ≥ 8.0、是否启用了 `pdo_mysql`，并查看服务器错误日志。
4. 确认 `includes/` 目录可写（755）：安装最后一步要生成 `includes/config.php`；不可写时向导会明确报错，而不是假装安装成功。

**Q：安装完成后还能打开 install.php 吗？**
会显示「安装向导已锁定」，不再允许重复安装（避免清空数据）。此时主域名已直接进入首页，与本页无关；确认无误后请删除 `install.php` 与 `install.sql`。

**Q：需要伪静态吗？**
不需要。本项目使用 `?p=` 查询参数路由，任何支持 PHP 的服务器都能直接运行。

**Q：首页右上角的插画怎么更换？**  
在后台「站点设置 → 首页封面图片 URL」填完整图片地址，或在下方直接上传 JPG / PNG / GIF / WebP（最大 2 MB）；上传的文件保存在 `uploads/`，需保证该目录可写。清空 URL 并保存即可恢复内置图鉴插画。

**Q：文章封面图怎么设置？**
两种方式都可以，在后台「新建/编辑文章 → 封面图」里：① 直接填图片地址（完整 `https://…` 或站点相对路径 `uploads/xxx.jpg`）；② 点「选择图片上传」，从本地选 JPG / PNG / GIF / WebP（≤ 3 MB），保存时自动存入 `uploads/` 并把地址回填到输入框。勾选「移除当前封面」可清空。换了封面后，上一张本地上传图会自动删除。

**Q：导航网址的图标能自动读取吗？**
可以。后台「网址导航管理」填好网址后，点「↻ 自动获取图标」，服务端会抓取该站点页面里的 `<link rel="icon">`（优先 apple-touch-icon），失败则回退 `/favicon.ico`；抓到后写进「图标」输入框，保存即生效。
也可以什么都不填——前台会用网址自动拼出 `/favicon.ico` 直接显示。若图标加载失败，会自动降级为站点名首字（如 GitHub → G），不会出现破图。
> 抓取依赖服务器可对外发起 HTTP 请求（cURL 或 `allow_url_fopen`）。部分虚拟主机会禁用，此时点按钮会提示失败，手动填 emoji 即可。

**Q：评论为什么不显示？**
新评论默认为「待审核」，需要在后台「评论管理」中点击「通过」。

**Q：换了主题，文章内容会丢吗？**
不会。主题只作用于显示层，数据表完全不动。切回原主题一切照旧，可以随时来回切换。

**Q：怎么自己做一个主题？**
最小只要两个文件：`themes/我的主题/theme.json` 和 `themes/我的主题/tokens.css`，改颜色、字体、圆角即可生效；想改布局再覆盖 `layout/` 下的模板。完整规范见 [themes/README.md](themes/README.md)。

**Q：改了主题没生效？**
静态资源带 `?v=文件修改时间` 版本号，正常会自动刷新。若仍是旧样式，强制刷新一次（Ctrl/Cmd + Shift + R）确认不是浏览器强缓存。

## 技术路线小结

这套程序体现了一个典型 CMS 的建设思路：

1. **数据建模**：先设计文章、分类、标签、评论、导航等表与外键关系；
2. **分层封装**：`db.php` 统一数据库访问，`functions.php` 放公共逻辑，`auth.php` 管权限；
3. **前后分离**：前台 `index.php` 按参数路由，后台 `admin/` 独立管理界面；
4. **安全兜底**：预处理语句防 SQL 注入、输出转义防 XSS、CSRF 令牌防跨站请求、Session 防越权；
5. **一键安装**：安装向导自动建库建表、生成配置与管理员账号。

在此骨架上，你可以继续扩展：Markdown 编辑器、图片上传、友链申请、缓存、REST API 等。
