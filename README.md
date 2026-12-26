<div align="center">
  <a href="https://github.com/William-Z0314/WiBlog">
    <img src="docs/assets/readme-hero.png" alt="WiBlog — Modern Blog, Operations Center & Digital Store" width="100%" />
  </a>

  <br />
  <br />

  <p>
    <a href="https://github.com/typecho/typecho/releases/tag/v1.3.0"><img src="https://img.shields.io/badge/Typecho-1.3.0-2563eb?style=flat-square&logo=php&logoColor=white" alt="Typecho 1.3.0" /></a>
    <img src="https://img.shields.io/badge/PHP-7.4%20--%208.4-777bb4?style=flat-square&logo=php&logoColor=white" alt="PHP 7.4 - 8.4" />
    <img src="https://img.shields.io/badge/MySQL-5.7%2B%20%7C%20MariaDB%2010.3%2B-00758f?style=flat-square&logo=mysql&logoColor=white" alt="MySQL 5.7+ / MariaDB 10.3+" />
    <img src="https://img.shields.io/badge/WiAdmin-v2.2.0-0d9488?style=flat-square" alt="WiAdmin v2.2.0" />
    <img src="https://img.shields.io/badge/WiShop-v1.0.0-7c3aed?style=flat-square" alt="WiShop v1.0.0" />
    <img src="https://img.shields.io/badge/External%20CDN-Zero-10b981?style=flat-square" alt="Zero External CDN" />
    <a href="LICENSE.txt"><img src="https://img.shields.io/badge/License-GPL--2.0--only-f59e0b?style=flat-square" alt="License GPL-2.0-only" /></a>
  </p>

  <p>
    <a href="#项目定位与核心亮点"><strong>核心亮点</strong></a> &nbsp;·&nbsp;
    <a href="#系统架构"><strong>系统架构</strong></a> &nbsp;·&nbsp;
    <a href="#界面实机预览"><strong>界面预览</strong></a> &nbsp;·&nbsp;
    <a href="#功能矩阵"><strong>功能矩阵</strong></a> &nbsp;·&nbsp;
    <a href="#性能与资源工程"><strong>性能工程</strong></a> &nbsp;·&nbsp;
    <a href="#快速开始"><strong>快速开始</strong></a> &nbsp;·&nbsp;
    <a href="#文档导航"><strong>文档导航</strong></a>
  </p>
</div>

---

## 项目定位与核心亮点

**WiBlog** 是基于 [Typecho 1.3.0](https://github.com/typecho/typecho) 构建的开源发行版，整合现代博客、运营中台与虚拟资源商城三类能力。项目由 **`wi-blog` 前台主题**、**`WiAdmin` 运营中心插件** 与可选独立启用的 **`WiShop` 商城插件** 组成，既保留 Typecho 的轻量体验，也提供开箱即用的商业化运营支持。

<table>
  <tr>
    <td width="50%" valign="top">
      <h4>🎨 高度可编排的现代前台体验</h4>
      内置 <strong>12 大首页模块</strong>、<strong>9 类侧边栏小工具</strong>、<strong>10 类独立页面模板</strong>与<strong>可视化实时自定义器</strong>；支持亮暗双色自动切换（防闪烁）、桌面端宽度调节（50%–95%）、4 种文章列表风格、3 种详情页布局与 3D 互动星图 404。
    </td>
    <td width="50%" valign="top">
      <h4>⚡ 零外部 CDN 与全链路性能工程</h4>
      所有 CSS、JS、SVG 图标与代码高亮均自托管，杜绝外链抖动；按页面路由拆包并内置零依赖构建脚本生成 <code>.min.*</code> + <code>.gz</code> + <code>.br</code> 双协议预压产物，配套 480w WebP 缩略图批量生成与缓存预热脚本。
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <h4>🧭 WiAdmin v2.2.0 一体化运营中台</h4>
      提供统一现代明暗后台皮肤、分栏写作台、<strong>11 组主题设置中心</strong>、3 级拖拽菜单、全局弹窗、阅读停留时长流水、邮件群发中心、互动抽奖、返利短链、外链安全中转、AI 测评速览、反垃圾与服务器探针。
    </td>
    <td width="50%" valign="top">
      <h4>🛒 WiShop v1.0.0 可插拔虚拟商城</h4>
      按需独立启用，开箱支持付费下载、付费视频试看、站内币钱包、VIP 会员体系、卡密 CDK、推广分佣、售后工单、独立用户中心 <code>/user</code> 及 <strong>9 种主流支付通道</strong>（支付宝 / 微信 / PayPal / USDT-TRC20 / 易支付等）。
    </td>
  </tr>
</table>

---

## 系统架构

<div align="center">
  <img src="docs/assets/architecture.svg" alt="WiBlog 模块化系统架构图" width="100%" />
</div>

> [!NOTE]
> **数据库与解耦说明**：Typecho 1.3.0 核心支持 MySQL / MariaDB / SQLite / PostgreSQL。如需启用完整版 **`WiAdmin`**（自动创建 18 张 `wi_*` 运营表）或 **`WiShop`**（自动创建 7 张 `wi_shop_*` 商城表），请使用 **MySQL 5.7+ 或 MariaDB 10.3+**（`PDO_MySQL` / `MySQLi`，`InnoDB` + `utf8mb4`）。停用上述插件并仅保留 `wi-blog` 主题时，前台会自动优雅降级，不影响基础博客阅读。

---

## 界面实机预览

> 以下全部截图均在独立本地环境中使用纯示例数据实机采集，展示 WiBlog 开箱即用的默认视觉、移动端适配与运营后台。

### 首页亮暗双色模式

<table>
  <tr>
    <td align="center" width="50%">
      <img src="docs/screenshots/home-light.png" alt="WiBlog 首页浅色模式" />
      <br /><sub><strong>首页 · 浅色模式（Light）</strong> — 组件化模块编排与分类导航</sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/screenshots/home-dark.png" alt="WiBlog 首页暗黑模式" />
      <br /><sub><strong>首页 · 暗黑模式（Dark）</strong> — 跟随系统偏好与防闪烁切换</sub>
    </td>
  </tr>
</table>

### 文章阅读页与移动端体验

<table>
  <tr>
    <td align="center" width="72%">
      <img src="docs/screenshots/post-detail.png" alt="WiBlog 文章详情页" />
      <br /><sub><strong>文章详情页</strong> — AI 速览卡片、短代码评测卡、本地语法高亮、SSR 侧栏目录</sub>
    </td>
    <td align="center" width="28%">
      <img src="docs/screenshots/mobile-home.png" alt="WiBlog 移动端首页" />
      <br /><sub><strong>移动端适配（390×844）</strong> — 响应式栅格与抽屉交互</sub>
    </td>
  </tr>
</table>

### WiAdmin 运营中心、主页编排、新版写作台与 3D 星图 404

<table>
  <tr>
    <td align="center" width="50%">
      <img src="docs/screenshots/wiadmin-dashboard.png" alt="WiAdmin 运营总览" />
      <br /><sub><strong>运营总览（Dashboard）</strong> — 站点核心指标、热门文章与热搜词 Top 10</sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/screenshots/wiadmin-homepage.png" alt="WiAdmin 主页可视化编排" />
      <br /><sub><strong>主页组件编排器</strong> — 拖拽排序与右侧实时属性检查器</sub>
    </td>
  </tr>
  <tr>
    <td align="center" width="50%">
      <img src="docs/screenshots/wiadmin-editor.png" alt="WiAdmin 新版分栏写作台" />
      <br /><sub><strong>新版分栏写作台</strong> — 三视图切换、短代码工具栏与粘贴传图转 WebP</sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/screenshots/cosmic-404.png" alt="WiBlog 3D 星图 404 页面" />
      <br /><sub><strong>3D 互动星图 404</strong> — 每颗星辰对应一篇真实文章，悬停预览点击直达</sub>
    </td>
  </tr>
</table>

---

## 功能矩阵

### 1. 前台主题 `wi-blog`（v2.2.0）

| 能力域 | 核心特性 |
| --- | --- |
| **首页 12 大模块 & 侧栏** | 高级搜索（图片 / 视频 / 4 种原生 Canvas 动效 / 分类下拉搜索）、最新文章（AJAX 无刷新分类切换与排除分类）、分类橱窗、幻灯片轮播、分类 BOX、CMS 图文模块、横条图标、图片背景横幅、网站动态、优惠码区、站点统计等；文章页内置 **9 类侧边栏小工具**并支持自定义器草稿预览 |
| **视觉定制与多版式** | 浅色 / 暗黑双色持久化（防 FOUC）；支持 `siteIcon` 全站图标联动与亮暗双色 Logo；桌面宽度调节（`50%`–`95%`）；4 种列表风格（网格 / 海报 / 图文 / 极简）、1–6 列与 7 种缩略图比例（`2/3`–`21/9`）、分类独立布局覆写；3 种翻页模式（加载更多 / 无限滚动 / 传统分页） |
| **阅读体验与媒体** | 3 种详情页布局（标准侧栏 / 居中沉浸 / 顶部资源栏）+ 可选正文/评论/推荐 Tab；零 CDN 本地词法高亮（15+ 语言、复制、>24 行折叠）；图片灯箱 Lightbox；SSR H2/H3 侧栏目录（零 CLS）+ 移动目录抽屉；AI 速览卡片、系列专栏、过时提醒、顶部音视频/B 站/网易云播放器与悬浮 BGM 播放器 |
| **互动、动效与安全** | 异步阅读量（防爬虫 + 24h 去重 + 可选随机增量）与停留时长心跳；免登录点赞、**文章收藏与排行榜**、**分享海报生成**（`poster.min.js`）、**互动抽奖卡片**（`[wi-lottery]`）；正文外链 `/go-link` HMAC 安全中转；复制提示、标签失焦标题、右下角实时弹幕、底部宣传条（`van-fx`）；统一登录/注册弹窗（零依赖图形/邮箱验证码 + Turnstile） |
| **10 类特色独立页** | `page-archives`（归档时间轴）、`page-tags`（权重标签云 + 分类树）、`page-links`（友链墙 + 自助申请）、`page-status`（公开探针页）、`page-notice`（公告时间轴）、`page-qqgroup`（QQ 群联盟）、`page-service`（联系客服）、`page-vip-one` / `page-vip-two`（两套 VIP 会员页，自动联动 WiShop）、`404`（3D 星图） |
| **全站 SEO** | 内置 `inc/seo.php` 输出 Canonical、OpenGraph、Twitter Card、JSON-LD（`WebSite + SearchAction`、`BlogPosting`、`BreadcrumbList`）及文章/分类独立 SEO 标题与描述 |

### 2. 运营中台插件 `WiAdmin`（v2.2.0）

| 模块 | 面板 / 路由 | 核心能力 |
| --- | --- | --- |
| **主题中心与自定义器** | `theme-settings.php` / `customizer.php` | 11 组全站主题配置（品牌、导航页脚、列表与分类独立布局、文章页、SEO、广告位、自定义 CSS/JS、安全与 SMTP），支持脱敏 JSON 导出/导入/重置；可视化分屏自定义器支持草稿实时预览与一键发布 |
| **现代后台与新版写作台** | 全后台皮肤 / `write-post.php` | 明暗同步后台 UI；管理员专属分栏写作台（写作 / 分栏 / 预览）、短代码工具栏、粘贴/拖拽上传自动转 WebP、AI 一键生成速览、WiShop 付费资源/视频内联字段、发文自动贴标签与删文清理附件，支持 `?classic=1` 回退经典编辑器 |
| **编排、导航与弹窗** | `homepage.php` / `menus.php` / `popups.php` | 12 大首页组件可视化编排；WordPress 风格 3 级拖拽导航/页脚菜单（24 枚内置 SVG 图标 + 登录态可见性）；全局弹窗中心（页面/slug/受众/位置/频次/时间窗/优先级 + `?wi_popup_preview=ID` 前台预览） |
| **运营增长工具集** | `reading-stats.php` / `mail-center.php` / `lottery.php` | 文章阅读量与访客停留时长逐次流水统计；站内邮件中心（单发 / 群发 / 按用户组发送 + 发送历史日志）；互动抽奖管理（评论自动入池 + 前台点赞参与 + 一键随机开奖） |
| **商业与站外链路** | `coupons.php` / `links.php` / `shortlinks.php` / `series.php` | 结构化优惠码与复制/点击防刷统计；友链审核与批量 HTTP 死链巡检；返利短链 `/go/<slug>`（302 或 3 秒暗黑中转页 + 点击流水）与正文外链 `/go-link`；系列专栏管理 |
| **7 大集成扩展** | `integrations.php` | ① **反垃圾**（蜜罐 / 限频 / 敏感词 / Turnstile） ② **双向通知**（零依赖 SMTP + 企业微信/飞书/钉钉/Bark/Server酱/Webhook） ③ **SEO 推送与 RSS**（IndexNow / 百度 / `/sitemap.xml` / RSS 净化） ④ **AI 速览**（DeepSeek / OpenAI / 自定义） ⑤ **服务器探针**（`manual` / 哪吒 v0&v1 / `komari` / `beszel` / JSON） ⑥ **WebP 图片压缩** ⑦ **缓存与阅读设置** |
| **用户、安全与维护** | `users.php` / `categories.php` / `logs.php` / `maintenance.php` | 用户 CRUD、限期/永久封禁（即时失效 `authCode`）、CSV 导出；分类增强配置；全量操作审计日志与暴力登录锁定；一键防直读 `.php` 头 SQL 备份、配置导入导出（自动剥离敏感密钥）与缓存/OPcache 重置 |

### 3. 虚拟资源商城插件 `WiShop`（v1.0.0，可选独立启用）

| 模块 | 入口 / 组件 | 核心能力 |
| --- | --- | --- |
| **营收总览与订单钱包** | `dashboard.php` / `orders.php` / `recharge.php` | 营收、订单、会员与提现数据总览；全量订单检索、手动补单与状态流转；站内币充值与余额流水账本 |
| **付费资源与下载管控** | `downloads.php` / `batch.php` / `/goto` | 文章付费下载、付费视频剧集与免费试看；VIP 专属折扣、永久会员特权与每日免费配额限流；批量改价与安全下载中转 |
| **VIP 会员与用户中心** | `/user` / `/vip-prices` / `VipService` | 前台独立用户中心（资产、订单、VIP、下载记录、收藏、推广、工单）与 VIP 套餐开通页，与主题 VIP 独立页无缝联动 |
| **卡密、分佣与售后工单** | `cdk.php` / `aff.php` / `tickets.php` | 余额充值卡与会员卡密（CDK）批量生成与兑换；邀请推广返佣结算与提现审核；内置完整用户售后工单系统 |
| **9 种支付网关与清理** | `gateways/` / `settings.php` / `cleanup.php` | 支付宝、微信支付、PayPal、USDT-TRC20、易支付、虎皮椒、迅虎、站内余额、卡密 CDK；支持超时未支付订单与历史流水一键清理 |

<details>
<summary><strong>📌 展开查看：内置 13+ 原创短代码速查表</strong></summary>

所有短代码均由 `usr/themes/wi-blog/inc/shortcodes.php` 原创解析；隐藏类与动态短代码会自动在摘要、SEO 描述、站内搜索和 RSS Feed 中剥离，防止内容泄露。

| 短代码 | 用途 | 示例 |
| --- | --- | --- |
| `[wi-vps]` | 服务器配置与评分卡片 | `[wi-vps title="Cloud HK-1" cpu="2 vCPU" ram="2GB" disk="40GB NVMe" price="$4.99/月" score="9.2" url="/go/demo"]简短评语[/wi-vps]` |
| `[wi-pros-cons]` | 双列优缺点对比卡 | `[wi-pros-cons pros="三网稳定\|NVMe 读写快" cons="带宽峰值有限"]` |
| `[wi-cardlink]` | 外链美化直达卡片 | `[wi-cardlink title="官方文档" url="https://example.com" desc="查看详细说明" badge="直达"]` |
| `[wi-coupon]` | 行内优惠券（按库 ID 或手写） | `[wi-coupon id="1"]` 或 `[wi-coupon code="WIBLOG20" desc="新购立减 20%" url="/go/demo"]` |
| `[wi-lottery]` | 互动抽奖活动卡片 | `[wi-lottery id="1"]` |
| `[wi-probe]` | 文章内联探针实时状态卡 | `[wi-probe node="Node-Tokyo-01"]` |
| `[wi-video]` | Bilibili 或原生视频播放器 | `[wi-video src="BV1xx411c7mD" title="演示视频"]` |
| `[wi-audio]` | 网易云音乐或原生音频播放器 | `[wi-audio src="/usr/uploads/demo.mp3" title="示例音频"]` |
| `[ri-login-hide]` / `[ri-reply-hide]` | 登录可见 / 评论可见隐藏块 | `[ri-login-hide]登录后可见的内容[/ri-login-hide]` |
| `[ri-alerts]` / `[ri-buttons]` / `[ri-accordions]` | 提示框 / 按钮 / 折叠面板 | `[ri-alerts color="info"]提示信息[/ri-alerts]` |

</details>

---

## 性能与资源工程

<div align="center">
  <img src="docs/assets/pipeline.svg" alt="WiBlog 零外部 CDN 性能与资源工程链路" width="100%" />
</div>

<details>
<summary><strong>📂 展开查看：项目核心目录结构</strong></summary>

```text
WiBlog/
├── index.php / install.php / admin/ / var/ / install/   # Typecho 1.3.0 核心底座（含极小化 siteIcon 与表单样式增强）
├── usr/
│   ├── themes/wi-blog/                                  # WiBlog 原创前台主题（v2.2.0）
│   │   ├── index.php / post.php / page.php / archive.php / search.php / comments.php
│   │   ├── page-{archives,tags,links,status,notice,qqgroup,service,vip-one,vip-two}.php / 404.php
│   │   ├── functions.php                                # 主题配置、自定义字段、缓存与渲染辅助
│   │   ├── inc/{home-modules,sidebar-widgets,theme-options,van-hooks,seo,shortcodes}.php
│   │   └── assets/{css,js,img}/                         # 源码、按路由打包产物 (.min.*) 与 .gz/.br 预压缩
│   └── plugins/
│       ├── WiAdmin/                                     # WiAdmin 一体化运营后台插件（v2.2.0）
│       │   ├── Plugin.php / Db.php / Action.php / RouteAction.php / LoginAction.php
│       │   ├── panels/                                  # 18 个运营中心面板 + 菜单管理 + 新版写作台
│       │   ├── actions/                                 # 后台、自定义器、主题设置、扩展与公开互动 API
│       │   ├── services/                                # 主题配置/阅读统计/邮件/抽奖/收藏/验证码/反垃圾/SEO/AI/探针
│       │   └── assets/                                  # 全后台皮肤、自定义器、主题设置与写作台前端资源
│       └── WiShop/                                      # WiShop 虚拟资源商城插件（v1.0.0，可选启用）
│           ├── Plugin.php / Db.php / Action.php / RouteAction.php
│           ├── panels/                                  # 10 个商城后台面板（总览/订单/充值/卡密/下载/分佣/工单等）
│           ├── gateways/                                # 9 种支付网关（支付宝/微信/PayPal/USDT-TRC20/易支付等）
│           └── services/ & templates/ & assets/         # 钱包/VIP/订单/下载/工单服务与前台用户中心模板
├── tools/
│   ├── build-theme-assets.mjs                           # 零依赖 CSS/JS 压缩与 gzip-9 / Brotli 预压缩脚本
│   ├── gen-thumbs.php                                   # 非破坏性 480w WebP 列表缩略图批量生成脚本
│   └── warm-cache.sh                                    # FastCGI / APCu 缓存预热脚本
├── docs/                                                # 架构、开发规范、测试、合规文档与演示资产
├── LICENSE.txt                                          # GNU GPL v2.0 许可证全文
└── README.md
```

</details>

---

## 快速开始

### 1. 运行环境要求

| 组件 | 最低要求 | 说明 |
| --- | --- | --- |
| **PHP** | `7.4+`（推荐 `8.1–8.3`） | 需启用 `pdo_mysql` 或 `mysqli`、`mbstring`、`json`、`curl`、`openssl`、`gd`（WebP 压缩） |
| **数据库** | `MySQL 5.7+` / `MariaDB 10.3+` | 启用 `WiAdmin` / `WiShop` 必需（`InnoDB / utf8mb4`） |
| **Web 服务器** | Nginx / Apache / Caddy | 推荐启用 URL 伪静态与 `gzip_static` / `brotli_static` |
| **Node.js** | `18+`（仅开发构建可选） | 仅二次修改静态源码需重新打包压缩，日常运行无需 Node |

### 2. 三步安装上线

```bash
# 1. 克隆仓库至 Web 根目录
git clone https://github.com/William-Z0314/WiBlog.git
cd WiBlog

# 2. 创建并授权上传目录
mkdir -p usr/uploads && chmod 755 usr/uploads
```

1. **初始化安装**：将站点根目录指向项目根目录并配置伪静态，访问 `https://your-domain.com/install.php` 完成 Typecho 初始化（数据库选择 **MySQL / PDO_Mysql**）。
2. **启用主题与插件**：登录 `/admin/`：
   - **外观** → 启用 **`wi-blog`** 主题。
   - **插件** → 启用 **`WiAdmin`** 插件（自动创建 18 张 `wi_*` 运营表，挂载「运营中心」「设置 → 菜单管理」「撰写 → 新版写作台」）。
   - **（可选）** 如需虚拟资源付费下载、VIP 会员与多支付网关，启用 **`WiShop`** 插件（自动创建 7 张 `wi_shop_*` 商城表）。
3. **个性化编排**：进入 **运营中心 → 主题设置中心 / 可视化自定义器 / 主页组件** 完成视觉与模块配置；按需创建独立页面并选择对应模板（`archives`、`tags`、`links`、`status`、`notice`、`qqgroup`、`service`、`vip-one` / `vip-two`）。

### 3. 常用开发与运维命令

```bash
# 修改主题或 WiShop CSS/JS 后，零依赖重新打包并生成 .min.* / .gz / .br
node tools/build-theme-assets.mjs

# （可选）为 usr/uploads 下的大图批量生成非破坏性 480w WebP 列表缩略图
php tools/gen-thumbs.php

# （可选）预热核心路由与 sitemap 页面的 FastCGI / APCu 缓存
bash tools/warm-cache.sh your-domain.com 127.0.0.1
```

<details>
<summary><strong>⚙️ 展开查看：Nginx 生产环境推荐配置（伪静态 + 双协议预压 + 目录防护）</strong></summary>

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /path/to/WiBlog;
    index index.php index.html;

    # 启用预压缩静态资源（配合 tools/build-theme-assets.mjs 生成的 .gz / .br）
    gzip_static on;
    # 若 Nginx 已编译 ngx_brotli 模块，可同时开启：
    # brotli_static on;

    # Typecho 伪静态路由
    location / {
        if (!-e $request_filename) {
            rewrite ^(.*)$ /index.php$1 last;
        }
    }

    # 禁止直接访问备份与缓存目录
    location ~ ^/usr/uploads/(wi-backups|wi-cache)/ {
        deny all;
    }

    location ~ .*\.php(\/.*)*$ {
        include fastcgi_params;
        fastcgi_split_path_info ^(.+?\.php)(/.*)$;
        fastcgi_param PATH_INFO $fastcgi_path_info;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php-fpm.sock;
    }

    location ~* \.(css|js|svg|webp|png|jpg|jpeg|ico|woff2)$ {
        expires 30d;
        add_header Cache-Control "public, immutable";
    }
}
```

</details>

---

## 文档导航

| 文档 | 内容说明 |
| --- | --- |
| [文档总览](docs/README.md) | 项目文档导航与整体概览 |
| [01-开源协议与合规.md](docs/01-开源协议与合规.md) | GPL-2.0-only 合规边界与内置第三方组件清单 |
| [02-框架梳理.md](docs/02-框架梳理.md) | Typecho 1.3.0 核心架构与请求生命周期 |
| [03-二次开发指南.md](docs/03-二次开发指南.md) | 主题与插件二次开发规范及常用钩子 |
| [04-主题设计契约.md](docs/04-主题设计契约.md) | `wi-blog` 主题设计变量、模板与交互约定 |
| [06-后台增强需求文档.md](docs/06-后台增强需求文档.md) | `WiAdmin` 运营中台模块与角色权限设计 |
| [07-测试用例.md](docs/07-测试用例.md) | 前后台联动与核心功能回归测试用例 |
| [10-全功能升级架构契约.md](docs/10-全功能升级架构契约.md) | 数据表结构、路由、Action API 与短代码接口契约 |

---

## 开源协议与致谢

- 本项目基于 [Typecho 1.3.0](https://github.com/typecho/typecho) 开源构建，整体遵循 **GNU General Public License v2.0 (GPL-2.0-only)** 协议发布，完整许可正文见 [LICENSE.txt](LICENSE.txt)。
- 仓库完整保留 Typecho 上游及所有内置第三方组件（HyperDown、DOMPurify、jQuery、phpass、IXR 等）的原始版权与许可声明。
- WiBlog 为独立社区开源衍生项目，与 Typecho 官方无从属或背书关系。

<div align="center">
  <br />
  <sub>Built with care on Typecho 1.3.0 · Zero External CDN · Open Source under GPL-2.0</sub>
</div>
