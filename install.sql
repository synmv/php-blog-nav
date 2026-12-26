-- ============================================================
-- 博客 + 网站导航系统  数据库结构 & 示例数据
-- 兼容：MySQL 5.7+ / MariaDB 10.2+    字符集：utf8mb4
-- 说明：管理员账号由 install.php 安装向导创建（密码自动哈希）
-- ============================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- 后台用户 ----------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`   VARCHAR(50)  NOT NULL COMMENT '登录用户名',
  `password`   VARCHAR(255) NOT NULL COMMENT 'password_hash 哈希',
  `nickname`   VARCHAR(50)  DEFAULT NULL COMMENT '显示昵称',
  `email`      VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后台用户';

-- ---------- 文章分类 ----------
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(50)  NOT NULL,
  `slug`        VARCHAR(50)  NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `sort_order`  INT NOT NULL DEFAULT 0,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='文章分类';

-- ---------- 文章 ----------
DROP TABLE IF EXISTS `posts`;
CREATE TABLE `posts` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`       VARCHAR(200) NOT NULL,
  `slug`        VARCHAR(200) NOT NULL,
  `excerpt`     VARCHAR(500) DEFAULT NULL COMMENT '摘要',
  `content`     LONGTEXT NOT NULL COMMENT '正文(HTML)',
  `cover`       VARCHAR(500) DEFAULT NULL COMMENT '封面图：外链或 uploads/ 路径',
  `category_id` INT UNSIGNED DEFAULT NULL,
  `author_id`   INT UNSIGNED DEFAULT NULL,
  `views`       INT UNSIGNED NOT NULL DEFAULT 0,
  `status`      TINYINT NOT NULL DEFAULT 1 COMMENT '1=发布 0=草稿',
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`),
  KEY `idx_cat` (`category_id`),
  KEY `idx_status_time` (`status`, `created_at`),
  CONSTRAINT `fk_post_cat`  FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_post_user` FOREIGN KEY (`author_id`)   REFERENCES `users`(`id`)      ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='博客文章';

-- ---------- 标签 ----------
DROP TABLE IF EXISTS `tags`;
CREATE TABLE `tags` (
  `id`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(50) NOT NULL,
  `slug` VARCHAR(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='文章标签';

-- ---------- 文章-标签关联 ----------
DROP TABLE IF EXISTS `post_tags`;
CREATE TABLE `post_tags` (
  `post_id` INT UNSIGNED NOT NULL,
  `tag_id`  INT UNSIGNED NOT NULL,
  PRIMARY KEY (`post_id`, `tag_id`),
  KEY `idx_tag` (`tag_id`),
  CONSTRAINT `fk_pt_post` FOREIGN KEY (`post_id`) REFERENCES `posts`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pt_tag`  FOREIGN KEY (`tag_id`)  REFERENCES `tags`(`id`)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='文章标签关联';

-- ---------- 评论 ----------
DROP TABLE IF EXISTS `comments`;
CREATE TABLE `comments` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id`    INT UNSIGNED NOT NULL,
  `author`     VARCHAR(50)  NOT NULL,
  `email`      VARCHAR(100) DEFAULT NULL,
  `content`    TEXT NOT NULL,
  `status`     TINYINT NOT NULL DEFAULT 0 COMMENT '0=待审核 1=已通过',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_post_status` (`post_id`, `status`),
  CONSTRAINT `fk_cmt_post` FOREIGN KEY (`post_id`) REFERENCES `posts`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='文章评论';

-- ---------- 导航分类 ----------
DROP TABLE IF EXISTS `nav_categories`;
CREATE TABLE `nav_categories` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(50)  NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `sort_order`  INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='网址导航分类';

-- ---------- 导航链接 ----------
DROP TABLE IF EXISTS `nav_links`;
CREATE TABLE `nav_links` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `name`        VARCHAR(100) NOT NULL,
  `url`         VARCHAR(500) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `icon`        VARCHAR(500) DEFAULT NULL COMMENT '站点图标：favicon 地址或 emoji',
  `sort_order`  INT NOT NULL DEFAULT 0,
  `clicks`      INT UNSIGNED NOT NULL DEFAULT 0,
  `status`      TINYINT NOT NULL DEFAULT 1 COMMENT '1=通过 0=待审（友链申请）',
  `contact`     VARCHAR(100) DEFAULT NULL COMMENT '申请者联系方式',
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cat` (`category_id`),
  KEY `idx_clicks` (`clicks`),
  KEY `idx_status` (`status`),
  CONSTRAINT `fk_link_cat` FOREIGN KEY (`category_id`) REFERENCES `nav_categories`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='导航链接';

-- ---------- 说说 ----------
DROP TABLE IF EXISTS `moments`;
CREATE TABLE `moments` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `content`    TEXT NOT NULL COMMENT '说说正文（Markdown/HTML）',
  `images`     TEXT DEFAULT NULL COMMENT '图片地址 JSON 数组',
  `status`     TINYINT NOT NULL DEFAULT 1 COMMENT '1=显示 0=隐藏',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status_time` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='说说';

-- ---------- 自定义页面 ----------
DROP TABLE IF EXISTS `pages`;
CREATE TABLE `pages` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`       VARCHAR(100) NOT NULL,
  `title`      VARCHAR(200) NOT NULL,
  `content`    LONGTEXT NOT NULL,
  `status`     TINYINT NOT NULL DEFAULT 1 COMMENT '1=发布 0=草稿',
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自定义页面';

-- ---------- 站点设置 ----------
DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
  `key`   VARCHAR(50) NOT NULL,
  `value` TEXT,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='站点设置';

-- ---------- 站外接入幂等记录 ----------
DROP TABLE IF EXISTS `api_idempotency`;
CREATE TABLE `api_idempotency` (
  `id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key`       VARCHAR(64) NOT NULL COMMENT '客户端幂等键',
  `action`    VARCHAR(32) NOT NULL COMMENT '动作名',
  `record_id` INT UNSIGNED NOT NULL COMMENT '对应业务记录 id',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key_action` (`key`, `action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='站外写入幂等记录';

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- 示例数据
-- ============================================================
INSERT INTO `settings` (`key`,`value`) VALUES
('site_name',  '我的博客导航'),
('site_desc',  '一个基于 PHP + MySQL 的博客与网址导航站点'),
('about_title','关于本站'),
('about_content','本站是一个自建的小站，用原生 PHP 与 MySQL 写成，跑在一台普通虚拟主机上。没有框架，没有构建流程，也没有第三方依赖——把文件传上去就能跑。

## 这里有什么

- **博客** —— 文章按分类和标签归档，支持搜索与评论审核
- **导航** —— 常用站点分类陈列，点击量自动累计
- **站外接入** —— 外部工具凭令牌推送内容，不用登录后台
- **主题** —— 内置三套配色，切换不影响任何数据

## 技术构成

前端采用 `?p=` 查询参数路由，首页就是根路径 `/`。`index.php` 只做两件事：解析路由、取数据，具体展示交给主题层。

目录结构：

```text
├─ index.php            前台入口：?p= 路由与取数据
├─ api.php              站外推送接口
├─ go.php               导航跳转与点击计数
├─ install.php          安装向导（装完删除）
├─ includes/            公共逻辑
│  ├─ db.php            数据库访问
│  ├─ functions.php     公共函数与安全防护
│  ├─ auth.php          登录鉴权
│  └─ theme.php         主题发现与渲染
├─ themes/              模板与样式（_base 兜底）
├─ assets/css/          通用样式
└─ admin/               后台管理
```

公共逻辑都收在 `includes/` 下：`db.php` 管数据库，`functions.php` 放公共函数与安全防护，`auth.php` 管登录鉴权，`theme.php` 负责发现和渲染主题。后台在 `admin/`，所有写操作都走 POST 并校验 CSRF 令牌，密码用 `password_hash` 存储。

样式分三层：`style.css` 管结构与组件，`tokens.css` 定颜色和字体，`theme.css` 做装饰。模板以 `_base` 兜底，主题可以只覆盖想改的那几个文件。

## 站外接入

在后台「站点设置 → 站外接入」生成令牌后，外部工具就能通过 `/api.php` 推送内容。令牌只存哈希，明文仅在生成时显示一次，随时可以撤销。

<div class="flow">
<div class="flow-step"><b>① 后台生成 API 令牌</b><span>明文仅显示一次，库里只存哈希</span></div>
<div class="flow-step"><b>② 外部工具携带令牌</b><span><code>POST /api.php</code>，带 Bearer 令牌</span></div>
<div class="flow-step"><b>③ 令牌校验</b><span>无效 → <code>401</code> 拒绝；有效 → 继续</span></div>
<div class="flow-step"><b>④ 执行动作</b><span><code>ping</code> 连通检测<br><code>catalog</code> 分类与标签<br><code>post.create</code> 发布文章<br><code>link.create</code> 新增网址<br><code>link.batch</code> 批量导入（≤50 条）</span></div>
<div class="flow-step"><b>⑤ 返回结果</b><span>带 <code>client_id</code> 幂等保护，重试不会重复写入</span></div>
</div>

除上面五个动作外，接口还带 `client_id` 幂等保护（网络重试不会重复写入）和结构化审计日志；分类和标签可以直接传名称，不存在时自动创建。

## 安装

1. 把全部文件传到站点根目录
2. 浏览器访问主域名，会自动进入 `install.php`
3. 填写站点地址、数据库信息和管理员账号
4. 点「开始安装」，完成后**删除 `install.php` 与 `install.sql`**
5. 访问 `/admin/login.php` 登录后台

共享主机如果已经分配好数据库，不要勾选「自动创建数据库」，直接填库名即可。手动安装的话：先导入 `install.sql`，把 `includes/config.example.php` 复制成 `config.php` 填好连接信息，再用 `password_hash` 生成管理员密码写进 `users` 表。'),
('keywords',   '博客,网址导航,PHP,MySQL'),
('site_url',   ''),
('home_cover', ''),
('footer_text','© 2026 我的博客导航 · 由 PHP + MySQL 驱动'),
('api_enabled','0'),
('api_name',   ''),
('theme',      'naturalist'),
('theme_user_switch', '0');

INSERT INTO `categories` (`id`,`name`,`slug`,`description`,`sort_order`) VALUES
(1,'技术随笔','tech','编程与开发相关',1),
(2,'生活记录','life','日常与思考',2),
(3,'资源分享','share','好用的工具与资源',3);

INSERT INTO `tags` (`id`,`name`,`slug`) VALUES
(1,'PHP','php'),(2,'MySQL','mysql'),(3,'前端','frontend'),(4,'效率工具','tools');

INSERT INTO `posts` (`id`,`title`,`slug`,`excerpt`,`content`,`category_id`,`views`,`status`) VALUES
(1,'用 PHP 搭建自己的博客系统',
  'build-blog-with-php',
  '从零开始，用原生 PHP 和 MySQL 搭建一个带前后台的博客程序。',
  '<p>搭建博客系统的核心在于<strong>分层设计</strong>：数据库层、业务逻辑层、展示层各司其职。</p><h3>一、准备环境</h3><p>PHP 8.0+ 与 MySQL 5.7+，开启 PDO 与 pdo_mysql 扩展。</p><h3>二、设计数据表</h3><p>文章表、分类表、标签表、评论表是博客的四大核心表。</p><h3>三、实现前后台</h3><p>前台负责展示，后台负责内容管理，通过会话（Session）做权限校验。</p>',
  1, 128, 1),
(2,'MySQL 索引优化的几点实践',
  'mysql-index-tips',
  '合理设计索引，让查询速度提升一个数量级。',
  '<p>索引是数据库性能优化的第一步。常用字段建索引，但不要过度索引。</p><ul><li>WHERE 条件字段</li><li>ORDER BY 字段</li><li>连接外键字段</li></ul><p>用 <code>EXPLAIN</code> 分析慢查询，找到真正的瓶颈。</p>',
  1, 86, 1),
(3,'我的效率工具清单',
  'my-productivity-tools',
  '分享几款我日常使用、真正提升效率的工具。',
  '<p>工具不在多，而在顺手。这里列出我坚持使用了半年以上的几款：</p><ol><li>笔记类：Obsidian</li><li>任务类：Things 3</li><li>开发类：VS Code</li></ol>',
  2, 54, 1),
(4,'网站导航：收藏好用的在线资源',
  'useful-online-resources',
  '整理了一些常用在线工具与设计资源站。',
  '<p>导航站的价值在于<strong>分类清晰、更新及时</strong>。本站的导航模块支持自定义分类与链接。</p>',
  3, 42, 1);

INSERT INTO `post_tags` (`post_id`,`tag_id`) VALUES (1,1),(1,2),(1,3),(2,2),(3,4),(4,4);

INSERT INTO `nav_categories` (`id`,`name`,`description`,`sort_order`) VALUES
(1,'开发工具','编码、调试、协作',1),
(2,'设计资源','灵感、素材、配色',2),
(3,'学习社区','文档、教程、问答',3);

INSERT INTO `nav_links` (`category_id`,`name`,`url`,`description`,`icon`,`sort_order`) VALUES
(1,'GitHub','https://github.com','全球最大代码托管平台','🐙',1),
(1,'Stack Overflow','https://stackoverflow.com','程序员问答社区','📚',2),
(1,'MDN Web Docs','https://developer.mozilla.org','Web 技术权威文档','📖',3),
(2,'Dribbble','https://dribbble.com','设计师作品社区','🎨',1),
(2,'Unsplash','https://unsplash.com','免费高清图片素材','📷',2),
(2,'Coolors','https://coolors.co','配色方案生成器','🎯',3),
(3,'MDN','https://developer.mozilla.org/zh-CN/','中文 Web 文档','🧑‍💻',1),
(3,'菜鸟教程','https://www.runoob.com','入门教程大全','🐦',2),
(3,'掘金','https://juejin.cn','开发者技术社区','💎',3);
