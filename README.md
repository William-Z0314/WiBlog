<div align="center">
  <img src="usr/themes/wi-blog/assets/img/logo.svg" alt="WiBlog Logo" width="84" height="84" />
  <h1>WiBlog</h1>
  <p><strong>基于 Typecho 1.3.0 的零外部 CDN 现代化博客与一体化运营系统</strong></p>

  <p>
    <a href="https://github.com/typecho/typecho/releases/tag/v1.3.0"><img src="https://img.shields.io/badge/Typecho-1.3.0-2563eb?style=flat-square" alt="Typecho 1.3.0" /></a>
    <img src="https://img.shields.io/badge/PHP-7.4%2B-777bb4?style=flat-square" alt="PHP 7.4+" />
    <img src="https://img.shields.io/badge/MySQL-5.7%2B%20%7C%20MariaDB%2010.3%2B-00758f?style=flat-square" alt="MySQL 5.7+ / MariaDB 10.3+" />
    <img src="https://img.shields.io/badge/External%20CDN-Zero-10b981?style=flat-square" alt="Zero External CDN" />
    <a href="LICENSE.txt"><img src="https://img.shields.io/badge/License-GPL--2.0--only-f59e0b?style=flat-square" alt="License GPL-2.0-only" /></a>
  </p>

  <p>
    <a href="#界面预览">界面预览</a> ·
    <a href="#核心功能">核心功能</a> ·
    <a href="#内置短代码">内置短代码</a> ·
    <a href="#架构与目录">架构与目录</a> ·
    <a href="#快速开始">快速开始</a> ·
    <a href="#文档索引">文档索引</a> ·
    <a href="#开源协议与致谢">开源协议</a>
  </p>
</div>

---

## 项目简介

**WiBlog** 是基于开源博客引擎 [Typecho 1.3.0](https://github.com/typecho/typecho) 打造的完整博客与内容变现发行版，由原创前台主题 **`wi-blog`**、一体化运营后台插件 **`WiAdmin`** 与可选虚拟资源商城插件 **`WiShop`** 组成。

核心设计原则：

- **极小化核心改动，易于升级**：核心主体沿用 Typecho 1.3.0，所有业务与运营能力均通过 `wi-blog` 主题、`WiAdmin` 与 `WiShop` 官方插件钩子实现，仅对后台表单样式与 `General.php` 的 `siteIcon` 安全校验做了极小化增量增强。
- **零外部 CDN 与极致性能**：全部 CSS、JS、SVG 图标与代码语法高亮均自托管；按页面路由拆分静态包并内置零依赖构建脚本生成 `.min.*`、gzip-9（`.gz`）与 Brotli（`.br`）双重预压缩产物；配套 480w WebP 缩略图批量生成脚本与 FastCGI/APCu 缓存预热脚本；支持批量字段预取（消除 N+1 SQL）、共享内存/文件缓存、SVG 按需雪碧图与 Speculation Rules 预渲染。
- **12 大首页模块与 9 类侧边栏小工具**：内置 12 类首页模块的可视化拖拽编排、可视化实时自定义器（草稿预览 / 一键发布）、9 类文章侧边栏小工具、10 类独立页面模板、明暗双色主题（防闪烁）、桌面端宽度比例调节（`50%`–`95%`）、4 种文章列表风格、3 种文章页布局与 3 种翻页模式。
- **一体化运营后台（WiAdmin v2.2.0）**：重塑全后台现代明暗 UI 皮肤与管理员专属**新版分栏写作台**，内置**统一主题设置中心**（11 组配置 + 分类独立布局）、**可视化自定义器**、18 个运营中心面板（含阅读时长统计、邮件群发中心、互动抽奖）+ WordPress 风格 3 级菜单管理 + 7 大集成扩展。
- **虚拟资源商城扩展（WiShop v1.0.0）**：独立可插拔商业化插件，覆盖付费下载/付费视频、站内币钱包、VIP 会员体系、卡密 CDK、推广分佣、售后工单、前台用户中心 `/user` 与 9 种支付通道（支付宝 / 微信 / PayPal / USDT-TRC20 / 易支付 / 虎皮椒 / 迅虎 / 余额 / 卡密）。

---

## 界面预览

> 以下截图均在独立本地演示环境中使用纯示例数据采集，展示 WiBlog 开箱即用的默认视觉与运营后台。

### 桌面端首页（浅色 / 暗黑模式）

<table>
  <tr>
    <td align="center" width="50%">
      <img src="docs/screenshots/home-light.png" alt="WiBlog 首页浅色模式" />
      <br /><sub>首页 · 浅色模式（Light）</sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/screenshots/home-dark.png" alt="WiBlog 首页暗黑模式" />
      <br /><sub>首页 · 暗黑模式（Dark）</sub>
    </td>
  </tr>
</table>

### 文章详情页与移动端响应式

<table>
  <tr>
    <td align="center" width="72%">
      <img src="docs/screenshots/post-detail.png" alt="WiBlog 文章详情页" />
      <br /><sub>文章详情页（AI 速览、短代码卡片、本地语法高亮、SSR 侧栏目录）</sub>
    </td>
    <td align="center" width="28%">
      <img src="docs/screenshots/mobile-home.png" alt="WiBlog 移动端首页" />
      <br /><sub>移动端首页（390×844）</sub>
    </td>
  </tr>
</table>

### WiAdmin 运营中心、可视化主页编排与新版写作台

<table>
  <tr>
    <td align="center" width="50%">
      <img src="docs/screenshots/wiadmin-dashboard.png" alt="WiAdmin 运营总览" />
      <br /><sub>WiAdmin 运营总览（统计指标、热门文章与热搜词 Top 10）</sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/screenshots/wiadmin-homepage.png" alt="WiAdmin 主页可视化编排" />
      <br /><sub>主页组件可视化编排（拖拽排序 + 右侧属性检查器）</sub>
    </td>
  </tr>
  <tr>
    <td align="center" width="50%">
      <img src="docs/screenshots/wiadmin-editor.png" alt="WiAdmin 新版分栏写作台" />
      <br /><sub>新版写作台（写作 / 分栏预览 / 纯预览 + 短代码工具栏）</sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/screenshots/cosmic-404.png" alt="WiBlog 3D 星图 404 页面" />
      <br /><sub>3D 互动星图 404（每颗星辰对应一篇已发布文章）</sub>
    </td>
  </tr>
</table>

---

## 核心功能

### 一、前台主题 `wi-blog`（v2.2.0）

| 模块 | 已实现能力 |
| --- | --- |
| **组件化首页与侧栏** | 支持 **12 大首页模块**自由开关、排序与多实例配置：高级搜索（图片/视频/4 种原生 Canvas 动效/分类下拉搜索）、最新文章（AJAX 无刷新分类切换/排除分类）、分类文章橱窗、幻灯片轮播、分类 BOX、CMS 图文模块、横条图标、图片背景横幅、网站动态、优惠码卡片区、站点数据统计等；文章页内置 **9 类侧边栏小工具**（支持草稿实时预览） |
| **视觉与版式** | 浅色 / 暗黑模式自动跟随系统并持久化（防首屏闪烁）；支持原生 `siteIcon` 全站图标联动与自定义双色 Logo；桌面端内容宽度比例切换（`50% / 60% / 75% / 85% / 95%`）；4 种文章列表风格（网格卡片 / 大图海报 / 图文列表 / 极简文字）、1–6 列可配、7 种缩略图比例（`2/3`–`21/9`）、分类独立布局覆写、随机默认封面图集与正文首图自动提取；3 种翻页模式（点击加载更多 / 无限滚动 / 传统分页） |
| **文章阅读增强** | 3 种详情页布局（标准侧栏 / 居中沉浸 / 顶部资源栏）+ 可选内容 Tab 切换（正文 / 评论 / 相关推荐）；零 CDN 本地词法语法高亮（支持 15+ 语言、语言标头、一键复制、超过 24 行自动折叠）；图片灯箱 Lightbox（缩放、多图切换、键盘导航）；服务端预渲染 H2/H3 侧栏目录（零 CLS）+ 移动端悬浮目录抽屉；阅读进度条与预计阅读时长 |
| **互动与媒体** | 异步阅读量统计（防爬虫 UA + 24h Cookie/IP 去重 + 原子 SQL 累加 + 可选随机增量）与阅读停留时长心跳上报；免登录点赞（「有用」按钮）、**文章收藏 + 收藏排行榜**与**互动抽奖卡片**（`[wi-lottery]`）；**文章分享海报生成**（`poster.min.js`）；正文外链 `/go-link` HMAC 安全中转页；复制提示、标签失焦动态标题、右下角实时弹幕与底部悬浮宣传条（`van-fx`）；文章时效/过时提醒；AI 测评速览卡片；系列专栏；顶部媒体预览播放器与悬浮 BGM 播放器 |
| **导航、搜索与认证** | 支持最多 3 级下拉菜单（未配置自定义菜单时自动回退分类导航）；全局搜索浮层（实时 AJAX 联想、键盘 `↑/↓/Enter/ESC` 操控、热门搜索词统计）；前台统一登录 / 注册弹窗（支持零依赖 GD/SVG 图形验证码、注册邮箱验证码、蜜罐与 Cloudflare Turnstile）及站内通知接口 |
| **特色独立页面** | `page-archives.php`（归档时间轴 + 年份统计）、`page-tags.php`（四档权重标签云 + 全站分类树）、`page-links.php`（分组友链墙 + 自助申请表单）、`page-status.php`（公开服务器探针面板）、`page-notice.php`（网站公告时间轴）、`page-qqgroup.php`（QQ 群联盟）、`page-service.php`（联系客服）、`page-vip-one.php` / `page-vip-two.php`（两套 VIP 会员页，自动联动 WiShop 套餐）、`404.php`（3D Canvas 互动星图） |
| **SEO 与性能工程** | 内置 `inc/seo.php` 输出 Canonical、OpenGraph、Twitter Card、JSON-LD（`WebSite + SearchAction`、`BlogPosting`、`BreadcrumbList`）及自定义 SEO 标题/描述；按页按需加载压缩资源与 `.gz` / `.br` 双重预压缩；按需输出 SVG `<symbol>` 雪碧图；批量预取文章字段与分类消除 N+1 查询；WebP 自动优选与首图 `fetchpriority="high"` |

### 二、运营后台插件 `WiAdmin`（v2.2.0）

| 模块 | 入口 / 面板 | 已实现能力 |
| --- | --- | --- |
| **全后台现代 UI** | 全后台自动注入 | 统一明暗双色后台皮肤（与前台主题同步）、原生「主题设置」自动分组 Tab 与关键词过滤 |
| **新版写作台** | `撰写 → 新版写作台` | 管理员专属现代写作界面（写作 / 分栏预览 / 纯预览三视图），内置 Markdown + 短代码工具栏、剪贴板粘贴/拖拽上传自动转 WebP、一键调用 AI 生成速览摘要、封面/SEO/专栏/时效/BGM 及 WiShop 付费资源/视频字段内联配置，支持发文自动关联标签与删文同步清理附件，随时可通过 `?classic=1` 回退经典编辑器 |
| **运营总览** | `dashboard.php` | 文章/页面/评论/待审/用户/分类/弹窗/24h 失败登录数据卡、快捷入口、最近动态、热门文章 Top 10、站内热搜词 Top 10 |
| **统一主题设置中心** | `theme-settings.php` | 覆盖 11 组全站主题配置（品牌图标、导航页脚、列表与分类独立布局、文章页、SEO、广告位、自定义 CSS/JS、SMTP/安全等），支持脱敏 JSON 备份导入/导出与一键重置 |
| **可视化实时自定义器** | `customizer.php` | 分屏实时预览首页与文章页配色、布局与侧边栏小工具组合，支持草稿保存、一键发布与放弃草稿 |
| **主页可视化编排** | `homepage.php` | 拖拽编排 12 大首页组件、右侧实时属性检查器、支持添加多个分类橱窗与自定义统计指标、一键恢复默认布局 |
| **3 级菜单管理** | `设置 → 菜单管理` | WordPress 风格拖拽嵌套菜单编辑器，支持顶部主导航与页脚快捷链接两个位置、动态绑定分类/页面/文章、24 个内置 SVG 图标、按登录态控制可见性 |
| **全局弹窗中心** | `popups.php` | 支持按页面类型/自定义 slug、受众、4 种位置、4 种展示频次、延迟、时间窗与优先级投放；支持管理员前台实时预览（`?wi_popup_preview=ID`）与 XSS 净化 |
| **商业与内容运营** | `coupons.php` / `links.php` / `shortlinks.php` / `series.php` | 结构化优惠码与复制/点击防刷统计；友链审核队列与批量 HTTP 死链巡检；返利短链 `/go/<slug>`（302 或 3 秒暗黑兼容安全中转页 + 点击流水）与正文外链 HMAC 安全跳转 `/go-link`；多篇文章系列专栏编排 |
| **阅读统计、邮件与抽奖** | `reading-stats.php` / `mail-center.php` / `lottery.php` | 文章阅读量与访客停留时长逐次流水分析；站内邮件中心（单发 / 群发 / 按用户组发送 + 发送历史日志）；互动抽奖活动管理（评论自动入池、前台点赞参与、后台一键随机开奖，配合 `[wi-lottery id="N"]` 短代码） |
| **用户与分类管理** | `users.php` / `categories.php` | 用户 CRUD、限期/永久封禁（即时改写 `authCode` 失效会话）、自保护与最后管理员保护、批量操作与带 BOM CSV 导出；分类封面、图标、主题色、SEO 元信息与导航隐藏开关 |
| **集成扩展（7 大分区）** | `integrations.php` | ① **评论反垃圾**（蜜罐、限频、字数/外链限制、敏感词、Cloudflare Turnstile）<br>② **双向通知**（零依赖 PHP SMTP Socket 客户端 + Webhook：企业微信/飞书/钉钉/Bark/Server酱/通用 JSON + 评论回复通知）<br>③ **SEO 推送与 RSS**（IndexNow、百度主动推送、`/sitemap.xml` 10 分钟缓存、RSS 隐藏短代码净化）<br>④ **AI 测评速览**（DeepSeek / OpenAI / 自定义兼容接口，支持发布自动生成与后台一键生成）<br>⑤ **服务器探针**（支持 `manual` / 哪吒 `nezha` v0 & v1 / `komari` / `beszel` / 自定义 JSON，30 秒缓存）<br>⑥ **图片压缩**（GD 转 WebP、压缩质量与尺寸缩放控制）<br>⑦ **阅读与缓存**（过时天数阈值、缓存占用统计与一键清理） |
| **安全日志与维护** | `logs.php` / `settings.php` / `maintenance.php` | 全量后台操作审计日志、登录失败计数与暴力破解自动锁定/解锁；全站文章列表与内容页显示设置；MySQLi/PDO_MySQL 一键 SQL 备份（`.php` 文件头防直读，自动滚动保留 10 份）；JSON 运营配置导入/导出（自动过滤 6 项敏感密钥）；缓存与 OPcache 重置 |

### 三、虚拟资源商城插件 `WiShop`（v1.0.0，可选独立启用）

| 模块 | 入口 / 组件 | 已实现能力 |
| --- | --- | --- |
| **商城总览与订单管理** | `dashboard.php` / `orders.php` / `recharge.php` | 营收/订单/会员/提现统计面板、全量订单检索与手动补单、充值记录与站内币钱包流水管理 |
| **付费资源与下载管控** | `downloads.php` / `batch.php` / `/goto` | 支持文章付费下载、付费视频剧集与免费试看、VIP 专属折扣与每日免费配额限流、批量商品改价与安全下载跳转 |
| **VIP 会员与用户中心** | `/user` / `/vip-prices` / `VipService` | 前台独立用户中心（资产、订单、VIP、下载、收藏、推广、工单）与 VIP 套餐开通页，与主题 VIP 模板无缝联动 |
| **卡密、推广分佣与工单** | `cdk.php` / `aff.php` / `tickets.php` | 余额充值卡/会员卡密批量生成与兑换；邀请推广返佣结算与提现审核；内置用户售后工单系统 |
| **多支付网关与运维清理** | `gateways/` / `settings.php` / `cleanup.php` | 内置 9 种支付通道（支付宝、微信支付、PayPal、USDT-TRC20、易支付、虎皮椒、迅虎、站内余额、卡密 CDK），支持过期未支付订单与历史流水一键清理 |

---

## 内置短代码

所有短代码均由 `usr/themes/wi-blog/inc/shortcodes.php` 原创解析，无需外部依赖；隐藏类短代码会自动在摘要、SEO 描述、站内搜索和 RSS Feed 中剥离，防止内容泄露。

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

---

## 架构与目录

### 技术栈与兼容性

- **核心底座**：Typecho 1.3.0（极小化增量增强：仅扩展 `siteIcon` 校验与后台表单样式）
- **后端语言**：PHP 7.4+（严格兼容 PHP 7.4–8.4）
- **数据库兼容说明**：
  - Typecho 核心本身支持 MySQL / MariaDB / SQLite / PostgreSQL。
  - **完整版 WiBlog（启用 `WiAdmin` / `WiShop` 插件）要求 MySQL 5.7+ 或 MariaDB 10.3+（`PDO_MySQL` 或 `MySQLi`）**：`WiAdmin` 自动幂等创建 18 张 `wi_*` 运营表，`WiShop` 按需自动创建 7 张 `wi_shop_*` 商城表（均为 `InnoDB / utf8mb4`）。
  - 若停用 `WiAdmin` 仅使用 `wi-blog` 主题，前台会自动优雅降级，兼容 Typecho 支持的任意数据库。
- **前端工程**：原生现代 CSS / Vanilla JS（零 jQuery 前台依赖、零外部 CDN），通过 `tools/build-theme-assets.mjs` 一键打包压缩并生成 `.gz` 与 `.br`。

### 目录结构

```text
WiBlog/
├── index.php / install.php / admin/ / var/ / install/   # Typecho 1.3.0 核心底座（含极小化增量增强）
├── usr/
│   ├── themes/wi-blog/                                  # WiBlog 原创前台主题
│   │   ├── index.php / post.php / page.php / archive.php / search.php / comments.php
│   │   ├── page-{archives,tags,links,status,notice,qqgroup,service,vip-one,vip-two}.php / 404.php
│   │   ├── functions.php                                # 主题配置、自定义字段、缓存与渲染辅助
│   │   ├── inc/{home-modules,sidebar-widgets,theme-options,van-hooks,seo,shortcodes}.php
│   │   └── assets/{css,js,img}/                         # 源码、打包压缩产物 (.min.*) 与 .gz/.br 预压缩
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
│           ├── gateways/                                # 支付宝/微信/PayPal/USDT-TRC20/易支付/虎皮椒/迅虎/余额/卡密
│           ├── services/ & templates/ & assets/         # 钱包/VIP/订单/下载/工单服务与前台用户中心模板
├── tools/
│   ├── build-theme-assets.mjs                           # 零依赖主题 CSS/JS 压缩与 gzip-9 / Brotli 预压缩脚本
│   ├── gen-thumbs.php                                   # 非破坏性 480w WebP 列表缩略图批量生成脚本
│   └── warm-cache.sh                                    # FastCGI / APCu 缓存预热脚本
├── docs/                                                # 架构、开发规范、测试与合规文档
├── LICENSE.txt                                          # GNU GPL v2.0 许可证全文
└── README.md
```

---

## 快速开始

### 1. 环境要求

| 组件 | 最低要求 | 说明 |
| --- | --- | --- |
| PHP | **7.4+**（推荐 8.1–8.3） | 需启用 `pdo_mysql` 或 `mysqli`、`mbstring`、`json`、`curl`、`openssl`、`gd`（用于 WebP 压缩） |
| 数据库 | **MySQL 5.7+ / MariaDB 10.3+** | 完整启用 `WiAdmin` 必需（`utf8mb4`） |
| Web 服务器 | Nginx / Apache / Caddy | 推荐配置 URL 伪静态与 `gzip_static on` |
| Node.js | **18+**（可选） | 仅在二次修改主题 CSS/JS 并重新打包压缩时需要，日常运行无需 Node |

### 2. 安装部署

```bash
# 1. 克隆仓库至 Web 根目录
git clone https://github.com/William-Z0314/WiBlog.git
cd WiBlog

# 2. 确保上传目录存在且 PHP 进程可写
mkdir -p usr/uploads && chmod 755 usr/uploads
```

1. 将 Web 服务器站点根目录指向项目根目录，配置下方伪静态规则。
2. 浏览器访问 `https://your-domain.com/install.php`，按向导完成 Typecho 初始化（数据库选择 **MySQL / PDO_Mysql**）。
3. 登录后台 `/admin/`：
   - 进入 **外观** → 启用 **`wi-blog`** 主题。
   - 进入 **插件** → 启用 **`WiAdmin`** 插件（自动创建 18 张 `wi_*` 运营表并挂载「运营中心」「设置 → 菜单管理」「撰写 → 新版写作台」）；如需虚拟资源付费下载、VIP 会员与多支付网关，可同步启用 **`WiShop`** 插件（自动创建 7 张 `wi_shop_*` 商城表）。
4. （可选）按需在 **撰写 → 创建页面** 中新建独立页面，并在右侧「自定义模板」选择：
   - `归档时间轴`（slug 建议 `archives`）
   - `标签聚合`（slug 建议 `tags`）
   - `友情链接`（slug 建议 `links`）
   - `服务器探针`（slug 建议 `status`）
5. 进入 **运营中心 → 主页组件** 编排首页模块，在 **运营中心 → 站点设置** 配置文章列表与内容页样式。

### 3. Nginx 推荐配置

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

    # 禁止直接访问敏感与缓存目录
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

### 4. 二次开发与运维工具

修改 `usr/themes/wi-blog/assets/css/*.css`、`assets/js/*.js` 或 `assets/img/*.svg` 后，执行零依赖构建脚本重新生成压缩包与 `.gz` / `.br`：

```bash
# 打包并生成 .min.* / .gz / .br 静态产物
node tools/build-theme-assets.mjs

# （可选）为 usr/uploads 下的大图批量生成非破坏性 480w WebP 列表缩略图
php tools/gen-thumbs.php

# （可选）预热核心路由与 sitemap 页面的 FastCGI / APCu 缓存
bash tools/warm-cache.sh your-domain.com 127.0.0.1
```

`build-theme-assets.mjs` 不依赖任何 npm 第三方包，会校验 CSS 括号与 `calc()` 语法、使用 Node `vm.Script` 校验 JS 语法，并自动输出 `core.min.{css,js}`、`home.min.{css,js}`、`post.min.css`、`archive.min.css`、`pages.min.css`、`post-enhance.min.js`、`poster.min.js`、`cosmic-404.min.{css,js}` 及对应 `.gz` / `.br` 预压缩文件。

---

## 文档索引

- [文档总览](docs/README.md)
- [01-开源协议与合规.md](docs/01-开源协议与合规.md) — GPL-2.0-only 合规边界与第三方组件清单
- [02-框架梳理.md](docs/02-框架梳理.md) — Typecho 1.3.0 核心架构与请求生命周期
- [03-二次开发指南.md](docs/03-二次开发指南.md) — 主题与插件二次开发规范及常用钩子
- [04-主题设计契约.md](docs/04-主题设计契约.md) — `wi-blog` 主题模板、样式与交互约定
- [06-后台增强需求文档.md](docs/06-后台增强需求文档.md) — `WiAdmin` 运营后台模块与权限设计
- [07-测试用例.md](docs/07-测试用例.md) — 后台增强与前台联动回归测试用例
- [10-全功能升级架构契约.md](docs/10-全功能升级架构契约.md) — v2.x 数据表、路由、Action API 与短代码接口契约

---

## 开源协议与致谢

- 本项目基于 [Typecho 1.3.0](https://github.com/typecho/typecho) 二次开发，整体遵循 **GNU General Public License v2.0 (GPL-2.0-only)** 开源发布，完整许可正文见 [LICENSE.txt](LICENSE.txt)。
- 仓库内完整保留 Typecho 上游及所有内置第三方组件（HyperDown、DOMPurify、jQuery、phpass、IXR 等）的原始版权与许可头。
- WiBlog 为独立社区开源衍生项目，与 Typecho 官方无从属或背书关系。
