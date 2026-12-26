(function () {
    'use strict';

    /* =========================================================================
     * 通用工具函数
     * ========================================================================= */
    function escHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function deepClone(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    var toastTimer = null;
    function showToast(msg, type) {
        var el = document.getElementById('wsbToast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'wsbToast';
            el.className = 'wsb-toast';
            document.body.appendChild(el);
        }
        el.textContent = msg || '';
        el.className = 'wsb-toast is-' + (type || 'info') + ' is-show';
        if (toastTimer) {
            window.clearTimeout(toastTimer);
        }
        toastTimer = window.setTimeout(function () {
            el.classList.remove('is-show');
        }, 3200);
    }

    function uploadSingleImage(uploadUrl, file) {
        var fd = new FormData();
        fd.append('file', file);
        return fetch(uploadUrl, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            credentials: 'same-origin',
            body: fd
        }).then(function (res) {
            return res.json().catch(function () {
                return { ok: false, message: '上传响应解析失败（HTTP ' + res.status + '）' };
            });
        });
    }

    /* =========================================================================
     * 共享元数据：12 类首页模块 + 9 类侧边栏小工具
     * ========================================================================= */
    var ORDERBY_POST_OPTIONS = [
        { value: 'date', label: '发布日期' },
        { value: 'views', label: '阅读量' },
        { value: 'comments', label: '评论数' },
        { value: 'modified', label: '最近编辑' },
        { value: 'rand', label: '随机排序' },
        { value: 'title', label: '文章标题' },
        { value: 'cid', label: '文章 ID' }
    ];

    var ORDERBY_SIDEBAR_POST_OPTIONS = [
        { value: 'date', label: '发布日期' },
        { value: 'rand', label: '随机排序' },
        { value: 'modified', label: '最近编辑' },
        { value: 'title', label: '文章标题' },
        { value: 'cid', label: '文章 ID' }
    ];

    var STAT_TYPE_OPTIONS = [
        { value: 'days', label: '运营天数 (自动)' },
        { value: 'posts', label: '文章总数 (自动)' },
        { value: 'users', label: '用户总数 (自动)' },
        { value: 'vip_users', label: 'VIP 会员总数 (WiShop)' },
        { value: 'today_users', label: '今日注册用户 (自动)' },
        { value: 'recent_posts', label: '近 N 天更新 (自动)' },
        { value: 'categories', label: '分类总数 (自动)' },
        { value: 'tags', label: '标签总数 (自动)' },
        { value: 'comments', label: '评论总数 (自动)' },
        { value: 'views', label: '总浏览量 (自动)' },
        { value: 'custom', label: '自定义数值' }
    ];

    var SVG_ICON_OPTIONS = [
        { value: 'layers', label: '专栏/模块 (layers)' },
        { value: 'spark', label: '星芒/推荐 (spark)' },
        { value: 'sparkles', label: '精选星 (sparkles)' },
        { value: 'server', label: '服务器 (server)' },
        { value: 'code', label: '代码/教程 (code)' },
        { value: 'globe', label: '全球网络 (globe)' },
        { value: 'shield', label: '安全防护 (shield)' },
        { value: 'award', label: '专业测评 (award)' },
        { value: 'flame', label: '热门推荐 (flame)' },
        { value: 'bookmark', label: '精选收藏 (bookmark)' },
        { value: 'folder', label: '分类目录 (folder)' },
        { value: 'grid', label: '聚合网格 (grid)' },
        { value: 'cpu', label: '硬件性能 (cpu)' },
        { value: 'activity', label: '状态探针 (activity)' },
        { value: 'gift', label: '礼遇活动 (gift)' },
        { value: 'megaphone', label: '公告通知 (megaphone)' },
        { value: 'link', label: '链接导航 (link)' },
        { value: 'external-link', label: '外链跳转 (external-link)' },
        { value: 'home', label: '首页 (home)' },
        { value: 'user', label: '用户/关于 (user)' },
        { value: 'search', label: '站内搜索 (search)' },
        { value: 'tag', label: '标签 (tag)' },
        { value: 'archive', label: '归档 (archive)' },
        { value: 'rss', label: '订阅 (rss)' },
        { value: 'check-circle', label: '品质认证 (check-circle)' },
        { value: 'thumbs-up', label: '口碑点赞 (thumbs-up)' }
    ];

    var BTN_COLOR_OPTIONS = [
        { value: 'primary', label: '主色蓝 (primary)' },
        { value: 'secondary', label: '中性灰 (secondary)' },
        { value: 'success', label: '清新绿 (success)' },
        { value: 'danger', label: '醒目红 (danger)' },
        { value: 'warning', label: '活力橙 (warning)' },
        { value: 'info', label: '天空青 (info)' },
        { value: 'light', label: '浅白 (light)' },
        { value: 'dark', label: '深黑 (dark)' }
    ];

    var HOME_BLOCK_ORDER = [
        'hero', 'recent_posts', 'category_showcase', 'slider',
        'categories', 'cms_posts', 'division', 'bg_banner',
        'activity', 'title_posts', 'stats', 'coupons',
        'shop_cdk_cards', 'shop_vip_cards'
    ];

    var HOME_BLOCK_META = {
        hero: {
            label: '1. 高级搜索模块',
            short: 'Hero 首屏搜索',
            desc: '图片/MP4/Canvas 4 动效背景、分类搜索与热词',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="11" cy="11" r="3"/><path d="m16 16-2.2-2.2"/></svg>'
        },
        recent_posts: {
            label: '2. 最新文章模块',
            short: '最近发布文章',
            desc: '文章流、排除分类、快捷分类无刷新切换 Tab 与分页',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h10"/></svg>'
        },
        category_showcase: {
            label: '3. 分类文章模块',
            short: '分类文章橱窗',
            desc: '按分类+排序展示，支持继承该分类独立卡片风格',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="10" height="16" rx="1.5"/><path d="M16 6h5"/><path d="M16 12h5"/><path d="M16 18h5"/></svg>'
        },
        slider: {
            label: '4. 幻灯片模块',
            short: '幻灯片轮播',
            desc: '全宽/容器宽度多图轮播，支持标题、文案与按钮',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="m7 12 2-2-2-2"/><path d="m17 12-2-2 2-2"/><circle cx="10" cy="16" r="1"/><circle cx="14" cy="16" r="1"/></svg>'
        },
        categories: {
            label: '5. 分类 BOX 模块',
            short: '分类快捷卡片',
            desc: '多列分类卡片，支持文章数角标与横向轮播',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>'
        },
        cms_posts: {
            label: '6. CMS 文章模块',
            short: 'CMS 图文模块',
            desc: '左/右封面大图 + 4 篇 2×2 网格或横向列表',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="8" height="16" rx="1.5"/><rect x="13" y="4" width="8" height="7" rx="1"/><rect x="13" y="13" width="8" height="7" rx="1"/></svg>'
        },
        division: {
            label: '7. 横条图标模块',
            short: '特性图标横条',
            desc: '2~4 列彩色图标特性卡片，支持自定义图标与链接',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="6" cy="12" r="2.5"/><path d="M11 10h10"/><path d="M11 14h7"/></svg>'
        },
        bg_banner: {
            label: '8. 图片背景按钮',
            short: '背景图 CTA 横幅',
            desc: '视差背景图 + 主副标题 + 多色胶囊行动按钮',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M7 14h10"/><rect x="8" y="9" width="8" height="3" rx="1"/></svg>'
        },
        activity: {
            label: '9. 网站动态展示',
            short: '网站动态条',
            desc: '6 色胶囊动态跑马灯，支持自动轮播与公告文案',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>'
        },
        title_posts: {
            label: '10. 纯标题文章展示',
            short: '多分类纯标题榜',
            desc: '1~4 列分类封面头 + 编号无图文章热度列表',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 13h14"/><path d="M5 17h11"/><path d="M5 21h9"/></svg>'
        },
        stats: {
            label: '11. 网站统计展示',
            short: '站点运营数据',
            desc: '10 项可选实时指标 + 视口滚动数字递增动画',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M7 14v4"/><path d="M12 10v8"/><path d="M17 6v12"/></svg>'
        },
        coupons: {
            label: '12. 优惠码领取',
            short: '优惠码卡片',
            desc: '精选商家优惠码卡片与一键复制（兼容既有模块）',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/></svg>'
        },
        shop_cdk_cards: {
            label: '13. 商城卡密发放',
            short: 'WiShop 卡密展示',
            desc: '展示站内充值卡/VIP卡密实时可用状态与一键复制（需启用 WiShop）',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M7 15h4"/></svg>'
        },
        shop_vip_cards: {
            label: '14. VIP 会员介绍',
            short: 'WiShop VIP 套餐',
            desc: '2~4 列展示商城 VIP 会员套餐与权益卡片（需启用 WiShop）',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m2 4 3 12h14l3-12-6 7-4-7-4 7-6-7z"/><path d="M5 20h14"/></svg>'
        }
    };

    var SIDEBAR_WIDGET_ORDER = [
        'sidebar_post_pay', 'sidebar_toc', 'sidebar_author', 'sidebar_posts', 'sidebar_ranking',
        'sidebar_search', 'sidebar_recent_comments', 'sidebar_categories',
        'sidebar_tag_cloud', 'sidebar_custom_html'
    ];

    var SIDEBAR_WIDGET_META = {
        sidebar_post_pay: {
            label: '资源购买信息（WiShop）',
            desc: '付费/免费资源购买与安全代理下载卡，支持移动端自动搬运至正文顶/底',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>'
        },
        sidebar_toc: {
            label: '自动 H 目录导航',
            desc: '自动提取正文 H2/H3 标题并吸顶高亮阅读进度',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16"/><path d="M4 12h11"/><path d="M4 18h14"/></svg>'
        },
        sidebar_author: {
            label: '作者信息展示',
            desc: '作者头像、角色徽章、文章/评论/收藏 3 列统计',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/></svg>'
        },
        sidebar_posts: {
            label: '文章展示',
            desc: '图文紧凑列表，留空分类自动匹配当前文章主分类',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="6" height="5" rx="1"/><path d="M12 6h9"/><path d="M12 9h6"/><rect x="3" y="14" width="6" height="5" rx="1"/><path d="M12 15h9"/><path d="M12 18h6"/></svg>'
        },
        sidebar_ranking: {
            label: '排行榜展示',
            desc: '彩色序号角标榜单（阅读/点赞/收藏/评论排行）',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 21V11"/><path d="M16 21V7"/><path d="M12 21V3"/><path d="M4 21h16"/></svg>'
        },
        sidebar_search: {
            label: '站内搜索',
            desc: '侧边栏紧凑搜索框，支持可选分类下拉',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>'
        },
        sidebar_recent_comments: {
            label: '近期评论',
            desc: '展示站点最新审核通过的评论动态与文章入口',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.4 8.7 8.7 0 0 1-3.9-.9L3 21l1.9-5a8.2 8.2 0 0 1-1-4A8.4 8.4 0 0 1 12.5 3 8.4 8.4 0 0 1 21 11.5Z"/></svg>'
        },
        sidebar_categories: {
            label: '分类目录',
            desc: '展示站点内容分类胶囊及文章数量统计',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6.5A1.5 1.5 0 0 1 4.5 5H9l2 2h8.5A1.5 1.5 0 0 1 21 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5v-11Z"/></svg>'
        },
        sidebar_tag_cloud: {
            label: '标签云',
            desc: '热门标签聚合胶囊，按热度或名称排序',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-8 8-9-9Z"/><circle cx="7.5" cy="7.5" r="1.4"/></svg>'
        },
        sidebar_custom_html: {
            label: '自定义 HTML 区块',
            desc: '自由嵌入公告卡片、社群二维码或自定义代码',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m8 7-5 5 5 5"/><path d="m16 7 5 5-5 5"/><path d="m13.5 5-3 14"/></svg>'
        }
    };

    function defaultHomeConfig(type) {
        switch (type) {
            case 'hero':
                return {
                    title: '', subtitle: '', bg_type: 'img', mobile_img_bg: true,
                    bg_image: '', bg_video: '', effect_bgcolor: '#1e3a8a', effect_color: '#60a5fa',
                    bg_overlay: 52, height: 380, align: 'center', show_search: true,
                    show_cat_select: true, search_placeholder: '搜索文章、教程、标签或关键词…',
                    show_hot_tags: true, hot_tags_label: '搜索热词', hot_tags_mode: 'custom',
                    hot_tags: ['技术', '教程', 'Linux', '开发', '笔记', '工具'],
                    hot_tags_limit: 7, hot_tags_action: 'search'
                };
            case 'activity':
                return {
                    label: '网站动态', bg_color: 'primary', autoplay: true,
                    interval_ms: 4000, show_notice: true, notice_text: '', limit: 6
                };
            case 'categories':
                return {
                    title: '', subtitle: '', mode: 'auto', selected_slugs: [],
                    limit: 5, columns: 5, card_height: 102, bg_mode: 'theme',
                    bg_light: '', bg_dark: '', show_count: true, count_format: 'plus',
                    show_icon: true, carousel: false
                };
            case 'recent_posts':
                return {
                    title: '最近发布', subtitle: '', align: 'center',
                    exclude_cats: [], show_tabs: true, tabs_mode: 'auto',
                    tab_slugs: [], tab_limit: 5, all_tab_label: '最新',
                    ajax_tab_switch: true, posts_limit: 12, columns: 0,
                    style: 'inherit', show_pagination: true
                };
            case 'category_showcase':
                return {
                    category_slug: '', title: '精选专题', description: '',
                    layout: 'featured', orderby: 'date', inherit_cat_style: true,
                    featured_tag: '置顶', limit: 5, show_excerpt: true,
                    show_meta: true, show_more_link: true, more_text: '查看更多', more_url: ''
                };
            case 'slider':
                return {
                    container: 'contained', autoplay: true, autoplay_ms: 5000,
                    loop: true, nav: true, dots: true, items: 1, height: 420,
                    slides: [
                        { img: '', title: '精选推荐内容', desc: '展示重要公告、专题或精选文章入口', href: '', target: '_self', btn_text: '查看详情' },
                        { img: '', title: '探索更多干货教程', desc: '支持全宽/容器宽度与多张轮播图切换', href: '', target: '_self', btn_text: '立即浏览' }
                    ]
                };
            case 'cms_posts':
                return {
                    title: 'CMS 精选', subtitle: '热门分类图文聚合展示',
                    style: 'grid_overlay', big_right: false, category_slug: '',
                    orderby: 'date', show_more: true, more_url: ''
                };
            case 'division':
                return {
                    title: '', icon_style: 'rounded', columns: 4,
                    items: [
                        { title: '模块化主页', icon: 'layers', color: '#3b82f6', desc: '可视化自由编排首页布局', link: '', target: '_self' },
                        { title: '精选教程', icon: 'code', color: '#10b981', desc: '深度技术实践与避坑笔记', link: '', target: '_self' },
                        { title: '多级导航', icon: 'grid', color: '#8b5cf6', desc: '支持三级下拉与图标徽章', link: '', target: '_self' },
                        { title: '极速体验', icon: 'flame', color: '#f59e0b', desc: '零外链加载与明暗双主题', link: '', target: '_self' }
                    ]
                };
            case 'bg_banner':
                return {
                    title: '探索更多精选内容', desc: '持续沉淀高质量技术文章与实用工具指南',
                    bg_image: '', bg_style: 'fixed', bg_overlay: 55,
                    buttons: [
                        { title: '浏览归档', icon: 'archive', link: '/archives.html', target: '_self', color: 'primary' },
                        { title: '热门标签', icon: 'tag', link: '/tags.html', target: '_self', color: 'light' }
                    ]
                };
            case 'title_posts':
                return {
                    title: '精选导读', subtitle: '按分类聚合阅读热门文章',
                    columns: 3, count: 5,
                    groups: [
                        { category_slug: '', orderby: 'date', title: '最新发布' },
                        { category_slug: '', orderby: 'views', title: '阅读热门' },
                        { category_slug: '', orderby: 'comments', title: '热议文章' }
                    ]
                };
            case 'coupons':
                return {
                    title: '优惠码领取', subtitle: '免费领取专属优惠，数量有限先到先得',
                    columns: 3, limit: 12, selected_ids: [],
                    show_badge: true, show_validity: true, show_status: true, copy_label: '复制'
                };
            case 'stats':
                return {
                    title: '', bg_image: '', bg_style: 'fixed', bg_overlay: 58,
                    columns: 5, animate_count: true, start_date: '', recent_days: 7,
                    items: [
                        { type: 'days', label: '运营天数', value: '', suffix: '', enabled: true },
                        { type: 'posts', label: '文章总数', value: '', suffix: '', enabled: true },
                        { type: 'recent_posts', label: '近7天更新', value: '', suffix: '', enabled: true },
                        { type: 'comments', label: '评论总数', value: '', suffix: '', enabled: true },
                        { type: 'views', label: '浏览量总数', value: '', suffix: '', enabled: true }
                    ]
                };
            case 'shop_cdk_cards':
                return { title: '优惠卡密领取', desc: '限量站内充值卡与折扣券，先到先得', cdk_data: '' };
            case 'shop_vip_cards':
                return { title: 'VIP 会员特权', desc: '加入会员畅享全站精品资源下载与专属折扣' };
            default:
                return {};
        }
    }

    function defaultSidebarConfig(type) {
        switch (type) {
            case 'sidebar_post_pay':
                return { title: '资源下载', is_downurl_count: true, is_modified_date: true, is_sales_count: true, resize_position: 'bottom', footer_text: '' };
            case 'sidebar_toc':
                return { title: '文章目录', max_depth: 3, sticky: true };
            case 'sidebar_author':
                return { title: '作者信息', bio: '', show_posts: true, show_comments: true, show_favs: true, show_more_btn: true };
            case 'sidebar_posts':
                return { title: '相关文章', category_slug: '', orderby: 'date', count: 6, show_thumb: true };
            case 'sidebar_ranking':
                return { title: '热门排行', orderby: 'views', count: 6, show_metric: true };
            case 'sidebar_search':
                return { title: '站内搜索', placeholder: '输入关键词搜索…', show_cat_select: false };
            case 'sidebar_recent_comments':
                return { title: '最新评论', count: 5, exclude_author: false };
            case 'sidebar_categories':
                return { title: '内容分类', limit: 10, show_count: true, only_with_posts: true };
            case 'sidebar_tag_cloud':
                return { title: '热门标签', limit: 20, orderby: 'count' };
            case 'sidebar_custom_html':
                return { title: '', html: '', card_wrap: true };
            default:
                return {};
        }
    }

    function blockSummary(block) {
        var c = block.config || {};
        switch (block.type) {
            case 'hero':
                return (c.title || '跟随主题标题') + ' · ' + (c.bg_type || 'img') + ' · ' + (c.height || 380) + 'px';
            case 'activity':
                return (c.label || '网站动态') + ' · ' + (c.bg_color || 'primary') + ' · ' + (c.limit || 6) + ' 条';
            case 'categories':
                return (c.mode === 'custom' ? ('自选 ' + (c.selected_slugs || []).length + ' 项') : ('自动前 ' + (c.limit || 5) + ' 项')) + (c.carousel ? ' · 轮播' : (' · ' + (c.columns || 5) + ' 列'));
            case 'recent_posts':
                return (c.title || '最近发布') + ' · ' + (c.posts_limit || 12) + ' 篇' + ((c.exclude_cats || []).length ? (' · 排除 ' + c.exclude_cats.length) : '');
            case 'category_showcase':
                return (c.title || c.category_slug || '未指定分类') + ' · ' + (c.layout || 'featured');
            case 'slider':
                return ((c.slides || []).length) + ' 张幻灯片 · ' + (c.container === 'full' ? '全宽' : '容器') + ' · ' + (c.height || 420) + 'px';
            case 'cms_posts':
                return (c.title || 'CMS 精选') + ' · ' + (c.style === 'list' ? '大图+列表' : '大图+网格') + (c.big_right ? ' (右)' : ' (左)');
            case 'division':
                return ((c.items || []).length) + ' 个图标块 · ' + (c.columns || 4) + ' 列';
            case 'bg_banner':
                return (c.title || '背景按钮横幅') + ' · ' + ((c.buttons || []).length) + ' 个按钮';
            case 'title_posts':
                return (c.title || '纯标题导读') + ' · ' + ((c.groups || []).length) + ' 组 · ' + (c.columns || 3) + ' 列';
            case 'coupons':
                return (c.title || '优惠码领取') + ' · ' + (c.columns || 3) + ' 列';
            case 'stats':
                var enabledItems = (c.items || []).filter(function (it) { return it && it.enabled !== false; }).length;
                return (c.title || '运营数据') + ' · ' + enabledItems + ' 项指标';
            case 'shop_cdk_cards':
                var cdkCnt = String(c.cdk_data || '').split(/\r?\n/).filter(function (s) { return s.trim(); }).length;
                return (c.title || '商城卡密') + ' · ' + cdkCnt + ' 个卡密';
            case 'shop_vip_cards':
                return (c.title || 'VIP 会员特权') + ' · 商城联动';
            default:
                return block.id;
        }
    }

    function sidebarSummary(widget) {
        var c = widget.config || {};
        switch (widget.type) {
            case 'sidebar_post_pay':
                return (c.title || '资源下载') + ' · 移动端 ' + (c.resize_position === 'top' ? '顶部' : '底部');
            case 'sidebar_toc':
                return (c.title || '文章目录') + ' · H2~H' + (c.max_depth || 3);
            case 'sidebar_author':
                return (c.title || '作者信息') + ' · 统计卡';
            case 'sidebar_posts':
                return (c.title || '文章展示') + ' · ' + (c.category_slug || '自动当前分类') + ' · ' + (c.count || 6) + ' 篇';
            case 'sidebar_ranking':
                var rMap = { views: '阅读榜', likes: '点赞榜', favs: '收藏榜', comments: '评论榜', down_num: '下载榜', pay_num: '销量榜' };
                return (c.title || '排行榜') + ' · ' + (rMap[c.orderby] || '阅读榜') + ' · ' + (c.count || 6) + ' 条';
            case 'sidebar_search':
                return (c.title || '站内搜索') + (c.show_cat_select ? ' · 含分类' : '');
            case 'sidebar_recent_comments':
                return (c.title || '最新评论') + ' · ' + (c.count || 5) + ' 条';
            case 'sidebar_categories':
                return (c.title || '内容分类') + ' · 上限 ' + (c.limit || 10);
            case 'sidebar_tag_cloud':
                return (c.title || '热门标签') + ' · 上限 ' + (c.limit || 20);
            case 'sidebar_custom_html':
                return (c.title || '自定义 HTML') + (c.html ? (' · ' + String(c.html).length + ' 字符') : ' · 空');
            default:
                return widget.id;
        }
    }

    /* =========================================================================
     * 表单构建辅助函数（首页 12 块 + 侧边栏 9 块复用）
     * ========================================================================= */
    function switchHtml(path, label, checked, help) {
        return '<div class="wsb-field">'
            + '<label class="wsb-switch">'
            + '<input type="checkbox" data-bind="' + escHtml(path) + '" data-type="bool"' + (checked ? ' checked' : '') + '>'
            + '<span class="wsb-switch-track"></span>'
            + '<span>' + escHtml(label) + '</span>'
            + '</label>'
            + (help ? '<p class="wi-help">' + escHtml(help) + '</p>' : '')
            + '</div>';
    }

    function mediaInputHtml(path, label, val, placeholder, help) {
        return '<div class="wsb-field">'
            + '<label>' + escHtml(label) + '</label>'
            + '<div class="wsb-media-field" data-media-wrap="' + escHtml(path) + '">'
            + '<div class="wsb-media-row">'
            + '<input type="text" data-bind="' + escHtml(path) + '" value="' + escHtml(val || '') + '" placeholder="' + escHtml(placeholder || '留空使用主题默认图，或点击上传') + '">'
            + '<button type="button" class="wi-btn wi-btn-s wsb-upload-trigger" data-target-bind="' + escHtml(path) + '">上传</button>'
            + '<button type="button" class="wi-btn wi-btn-s wsb-clear-media" data-target-bind="' + escHtml(path) + '">清空</button>'
            + '</div>'
            + '<div class="wsb-media-preview"' + (val ? '' : ' hidden') + '>'
            + '<img src="' + escHtml(val || '') + '" alt="预览">'
            + '</div>'
            + '</div>'
            + (help ? '<p class="wi-help">' + escHtml(help) + '</p>' : '')
            + '</div>';
    }

    function rangeHtml(path, label, val, min, max, unit) {
        return '<div class="wsb-field">'
            + '<label>' + escHtml(label) + '</label>'
            + '<div class="wsb-range-row">'
            + '<input type="range" data-bind="' + escHtml(path) + '" data-type="int" data-unit="' + escHtml(unit || '') + '" min="' + min + '" max="' + max + '" value="' + escHtml(val) + '">'
            + '<span class="wsb-range-val" data-range-val="' + escHtml(path) + '">' + escHtml(val) + (unit || '') + '</span>'
            + '</div>'
            + '</div>';
    }

    function selectOptionsHtml(options, selectedVal) {
        return options.map(function (opt) {
            return '<option value="' + escHtml(opt.value) + '"' + (String(selectedVal) === String(opt.value) ? ' selected' : '') + '>' + escHtml(opt.label) + '</option>';
        }).join('');
    }

    function categorySelectOptions(categories, selectedSlug, emptyLabel) {
        var html = '<option value="">' + escHtml(emptyLabel || '-- 不限制 / 自动 --') + '</option>';
        (categories || []).forEach(function (cat) {
            html += '<option value="' + escHtml(cat.slug) + '"' + (selectedSlug === cat.slug ? ' selected' : '') + '>'
                + escHtml(cat.name) + ' (' + escHtml(cat.slug) + ' · ' + (cat.count || 0) + '篇)</option>';
        });
        return html;
    }

    function renderCategoryChips(categories, bindPath, selectedSlugs) {
        var cats = Array.isArray(categories) ? categories : [];
        if (cats.length === 0) {
            return '<p class="wi-help">站点暂无分类。</p>';
        }
        var map = {};
        (selectedSlugs || []).forEach(function (s) { map[s] = true; });
        var html = '<div class="wsb-chip-bar" data-multi-chips="' + escHtml(bindPath) + '">';
        cats.forEach(function (cat) {
            var active = !!map[cat.slug];
            html += '<button type="button" class="wsb-chip-btn' + (active ? ' is-selected' : '') + '" data-chip-val="' + escHtml(cat.slug) + '">'
                + escHtml(cat.name) + ' <small>(' + (cat.count || 0) + ')</small>'
                + '</button>';
        });
        html += '</div>';
        return html;
    }

    function renderCouponChips(coupons, bindPath, selectedIds) {
        var list = Array.isArray(coupons) ? coupons : [];
        if (list.length === 0) {
            return '<p class="wi-help">当前暂无优惠码，可前往「优惠码」面板新增。</p>';
        }
        var map = {};
        (selectedIds || []).forEach(function (id) { map[String(id)] = true; });
        var html = '<div class="wsb-chip-bar" data-multi-chips="' + escHtml(bindPath) + '" data-chip-type="int">';
        list.forEach(function (cp) {
            var active = !!map[String(cp.id)];
            html += '<button type="button" class="wsb-chip-btn' + (active ? ' is-selected' : '') + '" data-chip-val="' + escHtml(cp.id) + '">'
                + escHtml((cp.merchant ? cp.merchant + ' · ' : '') + cp.title)
                + (cp.enabled ? '' : ' [停用]')
                + '</button>';
        });
        html += '</div>';
        return html;
    }

    /* =========================================================================
     * 渲染 12 类首页模块表单主体
     * ========================================================================= */
    function renderHomeBlockFields(block, ctx) {
        var c = block.config || {};
        var categories = (ctx && ctx.categories) || [];
        var tags = (ctx && ctx.tags) || [];
        var coupons = (ctx && ctx.coupons) || [];
        var body = '';

        if (block.type === 'hero') {
            var bgType = c.bg_type || 'img';
            var isEffect = bgType === 'waves' || bgType === 'clouds' || bgType === 'net' || bgType === 'halo';
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">主标题与背景效果</h4>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>主标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="留空自动继承主题标题"></div>'
                + '<div class="wsb-field"><label>副标题 / 标语</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '" placeholder="留空自动继承主题副标题"></div>'
                + '</div>'
                + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                + '<div class="wsb-field"><label>背景效果模式</label><select data-bind="bg_type" data-rerender="1">'
                + selectOptionsHtml([
                    { value: 'img', label: '静态/视差图片 (img)' },
                    { value: 'video', label: 'MP4 背景视频 (video)' },
                    { value: 'waves', label: 'Canvas 动态波浪 (waves)' },
                    { value: 'clouds', label: 'Canvas 动态云层 (clouds)' },
                    { value: 'net', label: 'Canvas 动态线条网 (net)' },
                    { value: 'halo', label: 'Canvas 动态流光 (halo)' }
                ], bgType)
                + '</select></div>'
                + '<div class="wsb-field" style="justify-content:flex-end">' + switchHtml('mobile_img_bg', '手机端强制图片背景降级', c.mobile_img_bg !== false) + '</div>'
                + '</div>';

            if (bgType === 'video') {
                body += '<div class="wsb-field" style="margin-top:12px"><label>MP4 背景视频地址</label>'
                    + '<input type="text" data-bind="bg_video" value="' + escHtml(c.bg_video) + '" placeholder="https://.../hero.mp4"></div>'
                    + '<div style="margin-top:10px">' + mediaInputHtml('bg_image', '视频兜底封面 / 手机降级背景图', c.bg_image, '留空使用默认图') + '</div>';
            } else if (isEffect) {
                body += '<div class="wsb-field-grid-2" style="margin-top:12px">'
                    + '<div class="wsb-field"><label>动效背景色</label><div class="wsb-color-input"><input type="color" data-bind="effect_bgcolor" value="' + escHtml(c.effect_bgcolor || '#1e3a8a') + '"><input type="text" data-bind="effect_bgcolor" value="' + escHtml(c.effect_bgcolor || '#1e3a8a') + '"></div></div>'
                    + '<div class="wsb-field"><label>动效粒子/线条色</label><div class="wsb-color-input"><input type="color" data-bind="effect_color" value="' + escHtml(c.effect_color || '#60a5fa') + '"><input type="text" data-bind="effect_color" value="' + escHtml(c.effect_color || '#60a5fa') + '"></div></div>'
                    + '</div>'
                    + '<div style="margin-top:10px">' + mediaInputHtml('bg_image', '手机降级背景图（可选）', c.bg_image, '手机强制图片降级时展示') + '</div>';
            } else {
                body += '<div style="margin-top:12px">' + mediaInputHtml('bg_image', '背景大图 URL', c.bg_image, '留空默认使用主题 hero.webp', '支持上传自动转 WebP，或填写完整 https:// 图片地址。') + '</div>';
            }

            body += '<div class="wsb-field-grid-3" style="margin-top:12px">'
                + rangeHtml('height', '首屏高度 (px)', c.height || 380, 220, 720, 'px')
                + rangeHtml('bg_overlay', '暗色遮罩 (%)', c.bg_overlay != null ? c.bg_overlay : 52, 0, 90, '%')
                + '<div class="wsb-field"><label>对齐方式</label><select data-bind="align">'
                + '<option value="center"' + (c.align === 'center' ? ' selected' : '') + '>居中对齐</option>'
                + '<option value="left"' + (c.align === 'left' ? ' selected' : '') + '>左对齐</option>'
                + '</select></div>'
                + '</div>'
                + '</div>';

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">高级搜索栏设置</h4>'
                + '<div class="wsb-field-grid-2">'
                + switchHtml('show_search', '显示 Hero 搜索框', c.show_search !== false)
                + switchHtml('show_cat_select', '搜索框含分类下拉筛选', c.show_cat_select !== false)
                + '</div>'
                + '<div class="wsb-field" style="margin-top:10px"><label>搜索框占位提示词</label><input type="text" data-bind="search_placeholder" value="' + escHtml(c.search_placeholder) + '"></div>'
                + '</div>';

            var hotTags = Array.isArray(c.hot_tags) ? c.hot_tags : [];
            var tagPills = hotTags.map(function (t, i) {
                return '<span class="wsb-tag-pill">' + escHtml(t) + '<button type="button" data-del-hottag="' + i + '" title="移除">×</button></span>';
            }).join('');

            var quickSuggestions = [];
            categories.slice(0, 8).forEach(function (cat) { quickSuggestions.push(cat.name); });
            tags.slice(0, 8).forEach(function (tag) {
                if (quickSuggestions.indexOf(tag.name) === -1) {
                    quickSuggestions.push(tag.name);
                }
            });
            var quickHtml = quickSuggestions.map(function (name) {
                var exists = hotTags.indexOf(name) !== -1;
                return '<button type="button" class="wsb-chip-btn' + (exists ? ' is-selected' : '') + '" data-quick-hottag="' + escHtml(name) + '">+ ' + escHtml(name) + '</button>';
            }).join('');

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">搜索热词推荐</h4>'
                + switchHtml('show_hot_tags', '显示搜索热词标签行', !!c.show_hot_tags)
                + '<div class="wsb-field-grid-3">'
                + '<div class="wsb-field"><label>热词前缀标签</label><input type="text" data-bind="hot_tags_label" value="' + escHtml(c.hot_tags_label) + '"></div>'
                + '<div class="wsb-field"><label>热词来源模式</label><select data-bind="hot_tags_mode" data-rerender="1">'
                + '<option value="custom"' + (c.hot_tags_mode === 'custom' ? ' selected' : '') + '>自定义热词</option>'
                + '<option value="categories"' + (c.hot_tags_mode === 'categories' ? ' selected' : '') + '>自动读取站点分类</option>'
                + '<option value="tags"' + (c.hot_tags_mode === 'tags' ? ' selected' : '') + '>自动读取热门标签</option>'
                + '<option value="mixed"' + (c.hot_tags_mode === 'mixed' ? ' selected' : '') + '>混合（自定义 + 自动）</option>'
                + '</select></div>'
                + '<div class="wsb-field"><label>点击热词行为</label><select data-bind="hot_tags_action">'
                + '<option value="search"' + (c.hot_tags_action === 'search' ? ' selected' : '') + '>触发站内搜索</option>'
                + '<option value="category"' + (c.hot_tags_action === 'category' ? ' selected' : '') + '>优先跳转分类/标签页</option>'
                + '</select></div>'
                + '</div>'
                + '<div class="wsb-field" style="margin-top:10px"><label>最多展示数量</label><input type="number" data-bind="hot_tags_limit" data-type="int" min="1" max="20" value="' + escHtml(c.hot_tags_limit || 7) + '" style="max-width:140px"></div>'
                + '<div class="wsb-field" style="margin-top:10px"><label>自定义热词列表</label>'
                + '<div class="wsb-tag-editor">'
                + '<div class="wsb-tag-list">' + (tagPills || '<span class="wi-muted">暂无自定义热词</span>') + '</div>'
                + '<div class="wsb-tag-input-row">'
                + '<input type="text" class="wsb-hottag-input" placeholder="输入热词后按回车或点击添加">'
                + '<button type="button" class="wi-btn wi-btn-s" data-add-hottag="1">添加热词</button>'
                + '</div>'
                + (quickHtml ? '<div><span class="wi-muted">快速选取：</span><div class="wsb-chip-bar">' + quickHtml + '</div></div>' : '')
                + '</div>'
                + '</div>'
                + '</div>';
        } else if (block.type === 'activity') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">网站动态配置</h4>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>左侧徽章标题</label><input type="text" data-bind="label" value="' + escHtml(c.label) + '"></div>'
                + '<div class="wsb-field"><label>胶囊背景主题色</label><select data-bind="bg_color">'
                + selectOptionsHtml([
                    { value: 'primary', label: '科技蓝 (primary)' },
                    { value: 'success', label: '清新绿 (success)' },
                    { value: 'danger', label: '醒目红 (danger)' },
                    { value: 'warning', label: '活力橙 (warning)' },
                    { value: 'secondary', label: '中性灰 (secondary)' },
                    { value: 'dark', label: '深黑 (dark)' }
                ], c.bg_color || 'primary')
                + '</select></div>'
                + '</div>'
                + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                + '<div class="wsb-field"><label>滚动动态条数</label><input type="number" data-bind="limit" data-type="int" min="1" max="20" value="' + escHtml(c.limit || 6) + '"></div>'
                + '<div class="wsb-field"><label>轮播间隔 (ms)</label><input type="number" data-bind="interval_ms" data-type="int" min="2000" max="12000" step="500" value="' + escHtml(c.interval_ms || 4000) + '"></div>'
                + '<div class="wsb-field" style="justify-content:flex-end">' + switchHtml('autoplay', '自动轮播', c.autoplay !== false) + '</div>'
                + '</div>'
                + '<div style="margin-top:12px">' + switchHtml('show_notice', '在动态条最前插入公告文案', !!c.show_notice) + '</div>'
                + '<div class="wsb-field"><label>自定义公告文案（留空使用主题公告）</label><input type="text" data-bind="notice_text" value="' + escHtml(c.notice_text) + '" placeholder="例如：欢迎访问本站！"></div>'
                + '</div>';
        } else if (block.type === 'categories') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">分类卡片数据与布局</h4>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>区块标题（留空隐藏）</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="可选，如：精选栏目"></div>'
                + '<div class="wsb-field"><label>副标题</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '" placeholder="可选说明"></div>'
                + '</div>'
                + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                + '<div class="wsb-field"><label>分类来源</label><select data-bind="mode" data-rerender="1">'
                + '<option value="auto"' + (c.mode === 'auto' ? ' selected' : '') + '>自动（按排序读取）</option>'
                + '<option value="custom"' + (c.mode === 'custom' ? ' selected' : '') + '>手动指定分类</option>'
                + '</select></div>'
                + '<div class="wsb-field"><label>展示数量上限</label><input type="number" data-bind="limit" data-type="int" min="1" max="20" value="' + escHtml(c.limit || 5) + '"></div>'
                + '<div class="wsb-field"><label>桌面端列数</label><select data-bind="columns" data-type="int">'
                + [2, 3, 4, 5, 6].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns || 5) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                + '</select></div>'
                + '</div>'
                + (c.mode === 'custom'
                    ? '<div class="wsb-field" style="margin-top:12px"><label>勾选要展示的分类（按点击顺序排列）</label>' + renderCategoryChips(categories, 'selected_slugs', c.selected_slugs) + '</div>'
                    : '')
                + '</div>';

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">外观样式、轮播与背景</h4>'
                + '<div class="wsb-field-grid-3">'
                + rangeHtml('card_height', '卡片高度 (px)', c.card_height || 102, 64, 240, 'px')
                + '<div class="wsb-field"><label>卡片背景模式</label><select data-bind="bg_mode" data-rerender="1">'
                + '<option value="theme"' + (c.bg_mode === 'theme' ? ' selected' : '') + '>主题自适应明暗</option>'
                + '<option value="custom"' + (c.bg_mode === 'custom' ? ' selected' : '') + '>自定义明暗背景图</option>'
                + '</select></div>'
                + '<div class="wsb-field"><label>文章数格式</label><select data-bind="count_format">'
                + '<option value="plus"' + (c.count_format === 'plus' ? ' selected' : '') + '>带加号（20+）</option>'
                + '<option value="exact"' + (c.count_format === 'exact' ? ' selected' : '') + '>精确数字（24 篇）</option>'
                + '</select></div>'
                + '</div>'
                + (c.bg_mode === 'custom'
                    ? '<div style="margin-top:12px">'
                    + mediaInputHtml('bg_light', '浅色模式背景图', c.bg_light, '上传或填写浅色背景图')
                    + mediaInputHtml('bg_dark', '深色模式背景图', c.bg_dark, '上传或填写深色背景图')
                    + '</div>'
                    : '')
                + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                + switchHtml('show_count', '显示文章数量', c.show_count !== false)
                + switchHtml('show_icon', '显示装饰图标', c.show_icon !== false)
                + switchHtml('carousel', '横向轮播模式', !!c.carousel)
                + '</div>'
                + '</div>';
        } else if (block.type === 'recent_posts') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">标题、排版与排除分类</h4>'
                + '<div class="wsb-field-grid-3">'
                + '<div class="wsb-field"><label>区块标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '"></div>'
                + '<div class="wsb-field"><label>副标题</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '" placeholder="可选说明"></div>'
                + '<div class="wsb-field"><label>标题对齐</label><select data-bind="align">'
                + '<option value="center"' + (c.align === 'center' ? ' selected' : '') + '>居中</option>'
                + '<option value="left"' + (c.align === 'left' ? ' selected' : '') + '>左对齐</option>'
                + '</select></div>'
                + '</div>'
                + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                + '<div class="wsb-field"><label>文章展示篇数</label><input type="number" data-bind="posts_limit" data-type="int" min="1" max="48" value="' + escHtml(c.posts_limit || 12) + '"></div>'
                + '<div class="wsb-field"><label>列数覆盖</label><select data-bind="columns" data-type="int">'
                + '<option value="0"' + (Number(c.columns) === 0 ? ' selected' : '') + '>跟随全局设置</option>'
                + [1, 2, 3, 4, 5, 6].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                + '</select></div>'
                + '<div class="wsb-field"><label>列表风格覆盖</label><select data-bind="style">'
                + '<option value="inherit"' + (c.style === 'inherit' ? ' selected' : '') + '>跟随全局设置</option>'
                + '<option value="grid"' + (c.style === 'grid' ? ' selected' : '') + '>网格卡片 (grid)</option>'
                + '<option value="poster"' + (c.style === 'poster' ? ' selected' : '') + '>大图海报 (poster)</option>'
                + '<option value="list"' + (c.style === 'list' ? ' selected' : '') + '>横排列表 (list)</option>'
                + '<option value="minimal"' + (c.style === 'minimal' ? ' selected' : '') + '>极简文字 (minimal)</option>'
                + '</select></div>'
                + '</div>'
                + '<div class="wsb-field" style="margin-top:12px"><label>要排除的分类（勾选后不出现在最新文章流）</label>'
                + renderCategoryChips(categories, 'exclude_cats', c.exclude_cats)
                + '</div>'
                + '<div style="margin-top:12px">' + switchHtml('show_pagination', '显示底部分页 / 加载更多控件', c.show_pagination !== false) + '</div>'
                + '</div>';

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">分类快捷切换 Tabs</h4>'
                + '<div class="wsb-field-grid-2">'
                + switchHtml('show_tabs', '显示顶部快速分类筛选栏', c.show_tabs !== false)
                + switchHtml('ajax_tab_switch', 'AJAX 无刷新拉取真实分页文章', c.ajax_tab_switch !== false)
                + '</div>'
                + '<div class="wsb-field-grid-3" style="margin-top:10px">'
                + '<div class="wsb-field"><label>全部 Tab 名称</label><input type="text" data-bind="all_tab_label" value="' + escHtml(c.all_tab_label || '最新') + '"></div>'
                + '<div class="wsb-field"><label>Tab 分类来源</label><select data-bind="tabs_mode" data-rerender="1">'
                + '<option value="auto"' + (c.tabs_mode === 'auto' ? ' selected' : '') + '>自动读取前 N 个</option>'
                + '<option value="custom"' + (c.tabs_mode === 'custom' ? ' selected' : '') + '>手动勾选分类</option>'
                + '</select></div>'
                + '<div class="wsb-field"><label>最多 Tab 数</label><input type="number" data-bind="tab_limit" data-type="int" min="1" max="12" value="' + escHtml(c.tab_limit || 5) + '"></div>'
                + '</div>'
                + (c.tabs_mode === 'custom'
                    ? '<div class="wsb-field" style="margin-top:12px"><label>选择筛选 Tab 分类（按点击顺序）</label>' + renderCategoryChips(categories, 'tab_slugs', c.tab_slugs) + '</div>'
                    : '')
                + '</div>';
        } else if (block.type === 'category_showcase') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">分类绑定与标题</h4>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>绑定分类</label><select data-bind="category_slug">' + categorySelectOptions(categories, c.category_slug, '-- 请选择分类 --') + '</select></div>'
                + '<div class="wsb-field"><label>区块主标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="留空自动取分类名"></div>'
                + '</div>'
                + '<div class="wsb-field" style="margin-top:12px"><label>区块简介（可选）</label><input type="text" data-bind="description" value="' + escHtml(c.description) + '" placeholder="展示在标题下方"></div>'
                + '</div>';

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">排序、布局与文章数</h4>'
                + '<div class="wsb-field-grid-3">'
                + '<div class="wsb-field"><label>橱窗布局</label><select data-bind="layout">'
                + '<option value="featured"' + (c.layout === 'featured' ? ' selected' : '') + '>精选头条（左大右列表）</option>'
                + '<option value="grid"' + (c.layout === 'grid' ? ' selected' : '') + '>多列卡片网格 (grid)</option>'
                + '<option value="list"' + (c.layout === 'list' ? ' selected' : '') + '>紧凑图文列表 (list)</option>'
                + '</select></div>'
                + '<div class="wsb-field"><label>排序方式</label><select data-bind="orderby">' + selectOptionsHtml(ORDERBY_POST_OPTIONS, c.orderby || 'date') + '</select></div>'
                + '<div class="wsb-field"><label>文章展示篇数</label><input type="number" data-bind="limit" data-type="int" min="1" max="16" value="' + escHtml(c.limit || 5) + '"></div>'
                + '</div>'
                + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                + '<div class="wsb-field"><label>头条角标文案</label><input type="text" data-bind="featured_tag" value="' + escHtml(c.featured_tag) + '" placeholder="如：置顶 / 推荐"></div>'
                + '<div class="wsb-field" style="justify-content:flex-end">' + switchHtml('inherit_cat_style', '继承分类独立风格设置', c.inherit_cat_style !== false) + '</div>'
                + '</div>'
                + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                + switchHtml('show_excerpt', '显示摘要文案', c.show_excerpt !== false)
                + switchHtml('show_meta', '显示日期与阅读量', c.show_meta !== false)
                + switchHtml('show_more_link', '显示「查看更多」', c.show_more_link !== false)
                + '</div>'
                + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                + '<div class="wsb-field"><label>更多按钮文案</label><input type="text" data-bind="more_text" value="' + escHtml(c.more_text || '查看更多') + '"></div>'
                + '<div class="wsb-field"><label>自定义跳转链接</label><input type="text" data-bind="more_url" value="' + escHtml(c.more_url) + '" placeholder="留空跳该分类归档页"></div>'
                + '</div>'
                + '</div>';
        } else if (block.type === 'slider') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">幻灯片容器与播放参数</h4>'
                + '<div class="wsb-field-grid-3">'
                + '<div class="wsb-field"><label>布局宽度</label><select data-bind="container">'
                + '<option value="contained"' + (c.container !== 'full' ? ' selected' : '') + '>普通容器 (contained)</option>'
                + '<option value="full"' + (c.container === 'full' ? ' selected' : '') + '>全宽铺满 (full)</option>'
                + '</select></div>'
                + '<div class="wsb-field"><label>同时显示列数</label><select data-bind="items" data-type="int">'
                + [1, 2, 3].map(function (n) { return '<option value="' + n + '"' + (Number(c.items || 1) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                + '</select></div>'
                + '<div class="wsb-field"><label>轮播间隔 (ms)</label><input type="number" data-bind="autoplay_ms" data-type="int" min="2000" max="15000" step="500" value="' + escHtml(c.autoplay_ms || 5000) + '"></div>'
                + '</div>'
                + '<div style="margin-top:12px">' + rangeHtml('height', '幻灯片高度 (px)', c.height || 420, 220, 680, 'px') + '</div>'
                + '<div class="wsb-field-grid-2" style="margin-top:10px">'
                + switchHtml('autoplay', '自动轮播播放', c.autoplay !== false)
                + switchHtml('loop', '首尾循环播放', c.loop !== false)
                + switchHtml('nav', '显示左右切换箭头', c.nav !== false)
                + switchHtml('dots', '显示底部导航圆点', c.dots !== false)
                + '</div>'
                + '</div>';

            var slides = Array.isArray(c.slides) ? c.slides : [];
            var slidesHtml = slides.map(function (sl, idx) {
                return '<div class="wsb-repeater-card" data-rep="slides" data-rep-idx="' + idx + '">'
                    + '<div class="wsb-repeater-head">'
                    + '<strong>幻灯片 #' + (idx + 1) + (sl.title ? (' · ' + escHtml(sl.title)) : '') + '</strong>'
                    + '<div class="wsb-stat-item-ops">'
                    + '<button type="button" class="wsb-icon-btn" data-rep-act="up" data-rep="slides" data-rep-idx="' + idx + '"' + (idx === 0 ? ' disabled' : '') + '>↑</button>'
                    + '<button type="button" class="wsb-icon-btn" data-rep-act="down" data-rep="slides" data-rep-idx="' + idx + '"' + (idx === slides.length - 1 ? ' disabled' : '') + '>↓</button>'
                    + '<button type="button" class="wsb-icon-btn is-danger" data-rep-act="del" data-rep="slides" data-rep-idx="' + idx + '">×</button>'
                    + '</div>'
                    + '</div>'
                    + '<div class="wsb-field"><label>幻灯片图片</label>'
                    + '<div class="wsb-media-row">'
                    + '<input type="text" data-rep-field="img" value="' + escHtml(sl.img || '') + '" placeholder="上传或填写图片 URL">'
                    + '<button type="button" class="wi-btn wi-btn-s wsb-rep-upload" data-rep="slides" data-rep-idx="' + idx + '" data-rep-field="img">上传</button>'
                    + '</div>'
                    + (sl.img ? '<div class="wsb-media-preview" style="margin-top:6px"><img src="' + escHtml(sl.img) + '" alt="预览"></div>' : '')
                    + '</div>'
                    + '<div class="wsb-field-grid-2">'
                    + '<div class="wsb-field"><label>标题</label><input type="text" data-rep-field="title" value="' + escHtml(sl.title || '') + '" placeholder="主标题"></div>'
                    + '<div class="wsb-field"><label>按钮文案（可选）</label><input type="text" data-rep-field="btn_text" value="' + escHtml(sl.btn_text || '') + '" placeholder="如：查看详情"></div>'
                    + '</div>'
                    + '<div class="wsb-field" style="margin-top:8px"><label>描述文案</label><input type="text" data-rep-field="desc" value="' + escHtml(sl.desc || '') + '" placeholder="副标题/简介"></div>'
                    + '<div class="wsb-field-grid-2" style="margin-top:8px">'
                    + '<div class="wsb-field"><label>跳转链接</label><input type="text" data-rep-field="href" value="' + escHtml(sl.href || '') + '" placeholder="https://... 或 /path"></div>'
                    + '<div class="wsb-field"><label>打开方式</label><select data-rep-field="target">'
                    + '<option value="_self"' + (sl.target !== '_blank' ? ' selected' : '') + '>当前窗口</option>'
                    + '<option value="_blank"' + (sl.target === '_blank' ? ' selected' : '') + '>新窗口 (_blank)</option>'
                    + '</select></div>'
                    + '</div>'
                    + '</div>';
            }).join('');

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">幻灯片列表（最多 12 张）</h4>'
                + '<div class="wsb-repeater-list">' + (slidesHtml || '<div class="wsb-gallery-empty">暂无幻灯片，点击下方添加。</div>') + '</div>'
                + '<div style="margin-top:10px"><button type="button" class="wi-btn wi-btn-s" data-rep-add="slides">+ 添加幻灯片</button></div>'
                + '</div>';
        } else if (block.type === 'cms_posts') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">CMS 图文聚合配置（固定 1 大图 + 4 小图）</h4>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="留空取分类名"></div>'
                + '<div class="wsb-field"><label>副标题</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '" placeholder="可选说明"></div>'
                + '</div>'
                + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                + '<div class="wsb-field"><label>CMS 布局风格</label><select data-bind="style">'
                + '<option value="grid_overlay"' + (c.style !== 'list' ? ' selected' : '') + '>大图 + 2×2 覆盖网格 (grid_overlay)</option>'
                + '<option value="list"' + (c.style === 'list' ? ' selected' : '') + '>大图 + 4 条图文列表 (list)</option>'
                + '</select></div>'
                + '<div class="wsb-field" style="justify-content:flex-end">' + switchHtml('big_right', '大图切换至右侧显示', !!c.big_right) + '</div>'
                + '</div>'
                + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                + '<div class="wsb-field"><label>数据源分类</label><select data-bind="category_slug">' + categorySelectOptions(categories, c.category_slug, '-- 全站最新文章 --') + '</select></div>'
                + '<div class="wsb-field"><label>排序方式</label><select data-bind="orderby">' + selectOptionsHtml(ORDERBY_POST_OPTIONS, c.orderby || 'date') + '</select></div>'
                + '</div>'
                + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                + '<div class="wsb-field" style="justify-content:flex-end">' + switchHtml('show_more', '显示「更多」链接', c.show_more !== false) + '</div>'
                + '<div class="wsb-field"><label>自定义更多链接</label><input type="text" data-bind="more_url" value="' + escHtml(c.more_url) + '" placeholder="留空自动跳分类页"></div>'
                + '</div>'
                + '</div>';
        } else if (block.type === 'division') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">横条图标基础设置</h4>'
                + '<div class="wsb-field-grid-3">'
                + '<div class="wsb-field"><label>可选标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="留空隐藏标题"></div>'
                + '<div class="wsb-field"><label>图标形状</label><select data-bind="icon_style">'
                + '<option value="rounded"' + (c.icon_style !== 'circle' ? ' selected' : '') + '>圆角方形 (rounded)</option>'
                + '<option value="circle"' + (c.icon_style === 'circle' ? ' selected' : '') + '>圆形 (circle)</option>'
                + '</select></div>'
                + '<div class="wsb-field"><label>桌面列数</label><select data-bind="columns" data-type="int">'
                + [2, 3, 4].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns || 4) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                + '</select></div>'
                + '</div>'
                + '</div>';

            var divItems = Array.isArray(c.items) ? c.items : [];
            var divHtml = divItems.map(function (it, idx) {
                return '<div class="wsb-repeater-card" data-rep="div_items" data-rep-idx="' + idx + '">'
                    + '<div class="wsb-repeater-head">'
                    + '<strong>特性项 #' + (idx + 1) + (it.title ? (' · ' + escHtml(it.title)) : '') + '</strong>'
                    + '<div class="wsb-stat-item-ops">'
                    + '<button type="button" class="wsb-icon-btn" data-rep-act="up" data-rep="div_items" data-rep-idx="' + idx + '"' + (idx === 0 ? ' disabled' : '') + '>↑</button>'
                    + '<button type="button" class="wsb-icon-btn" data-rep-act="down" data-rep="div_items" data-rep-idx="' + idx + '"' + (idx === divItems.length - 1 ? ' disabled' : '') + '>↓</button>'
                    + '<button type="button" class="wsb-icon-btn is-danger" data-rep-act="del" data-rep="div_items" data-rep-idx="' + idx + '">×</button>'
                    + '</div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-2">'
                    + '<div class="wsb-field"><label>标题</label><input type="text" data-rep-field="title" value="' + escHtml(it.title || '') + '"></div>'
                    + '<div class="wsb-field"><label>内置 SVG 图标</label><select data-rep-field="icon">' + selectOptionsHtml(SVG_ICON_OPTIONS, it.icon || 'layers') + '</select></div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-2" style="margin-top:8px">'
                    + '<div class="wsb-field"><label>图标底色</label><div class="wsb-color-input"><input type="color" data-rep-field="color" value="' + escHtml(it.color || '#3b82f6') + '"><input type="text" data-rep-field="color" value="' + escHtml(it.color || '#3b82f6') + '"></div></div>'
                    + '<div class="wsb-field"><label>打开方式</label><select data-rep-field="target"><option value="_self"' + (it.target !== '_blank' ? ' selected' : '') + '>当前窗口</option><option value="_blank"' + (it.target === '_blank' ? ' selected' : '') + '>新窗口</option></select></div>'
                    + '</div>'
                    + '<div class="wsb-field" style="margin-top:8px"><label>简介描述</label><input type="text" data-rep-field="desc" value="' + escHtml(it.desc || '') + '"></div>'
                    + '<div class="wsb-field" style="margin-top:8px"><label>链接地址（留空不跳转）</label><input type="text" data-rep-field="link" value="' + escHtml(it.link || '') + '" placeholder="https://... 或 /path"></div>'
                    + '</div>';
            }).join('');

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">图标项列表（最多 8 项）</h4>'
                + '<div class="wsb-repeater-list">' + (divHtml || '<div class="wsb-gallery-empty">暂无特性项，点击下方添加。</div>') + '</div>'
                + '<div style="margin-top:10px"><button type="button" class="wi-btn wi-btn-s" data-rep-add="div_items">+ 添加图标项</button></div>'
                + '</div>';
        } else if (block.type === 'bg_banner') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">背景图与标题文案</h4>'
                + '<div class="wsb-field"><label>主标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '"></div>'
                + '<div class="wsb-field"><label>介绍文案（留空隐藏）</label><input type="text" data-bind="desc" value="' + escHtml(c.desc) + '"></div>'
                + mediaInputHtml('bg_image', '背景大图 URL', c.bg_image, '留空使用主题默认图')
                + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                + '<div class="wsb-field"><label>背景滚动风格</label><select data-bind="bg_style">'
                + '<option value="fixed"' + (c.bg_style !== 'scroll' ? ' selected' : '') + '>固定视差 (fixed)</option>'
                + '<option value="scroll"' + (c.bg_style === 'scroll' ? ' selected' : '') + '>跟随滚动 (scroll)</option>'
                + '</select></div>'
                + rangeHtml('bg_overlay', '暗色遮罩 (%)', c.bg_overlay != null ? c.bg_overlay : 55, 0, 90, '%')
                + '</div>'
                + '</div>';

            var btns = Array.isArray(c.buttons) ? c.buttons : [];
            var btnsHtml = btns.map(function (bt, idx) {
                return '<div class="wsb-repeater-card" data-rep="buttons" data-rep-idx="' + idx + '">'
                    + '<div class="wsb-repeater-head">'
                    + '<strong>行动按钮 #' + (idx + 1) + (bt.title ? (' · ' + escHtml(bt.title)) : '') + '</strong>'
                    + '<div class="wsb-stat-item-ops">'
                    + '<button type="button" class="wsb-icon-btn" data-rep-act="up" data-rep="buttons" data-rep-idx="' + idx + '"' + (idx === 0 ? ' disabled' : '') + '>↑</button>'
                    + '<button type="button" class="wsb-icon-btn" data-rep-act="down" data-rep="buttons" data-rep-idx="' + idx + '"' + (idx === btns.length - 1 ? ' disabled' : '') + '>↓</button>'
                    + '<button type="button" class="wsb-icon-btn is-danger" data-rep-act="del" data-rep="buttons" data-rep-idx="' + idx + '">×</button>'
                    + '</div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-2">'
                    + '<div class="wsb-field"><label>按钮文案</label><input type="text" data-rep-field="title" value="' + escHtml(bt.title || '') + '"></div>'
                    + '<div class="wsb-field"><label>按钮颜色</label><select data-rep-field="color">' + selectOptionsHtml(BTN_COLOR_OPTIONS, bt.color || 'primary') + '</select></div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-2" style="margin-top:8px">'
                    + '<div class="wsb-field"><label>按钮图标</label><select data-rep-field="icon">' + selectOptionsHtml(SVG_ICON_OPTIONS, bt.icon || 'spark') + '</select></div>'
                    + '<div class="wsb-field"><label>打开方式</label><select data-rep-field="target"><option value="_self"' + (bt.target !== '_blank' ? ' selected' : '') + '>当前窗口</option><option value="_blank"' + (bt.target === '_blank' ? ' selected' : '') + '>新窗口</option></select></div>'
                    + '</div>'
                    + '<div class="wsb-field" style="margin-top:8px"><label>跳转链接</label><input type="text" data-rep-field="link" value="' + escHtml(bt.link || '') + '" placeholder="https://... 或 /path"></div>'
                    + '</div>';
            }).join('');

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">行动按钮组（最多 4 个）</h4>'
                + '<div class="wsb-repeater-list">' + (btnsHtml || '<div class="wsb-gallery-empty">暂无按钮，点击下方添加。</div>') + '</div>'
                + '<div style="margin-top:10px"><button type="button" class="wi-btn wi-btn-s" data-rep-add="buttons">+ 添加按钮</button></div>'
                + '</div>';
        } else if (block.type === 'title_posts') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">纯标题多列导读设置</h4>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>区块标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '"></div>'
                + '<div class="wsb-field"><label>副标题</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '"></div>'
                + '</div>'
                + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                + '<div class="wsb-field"><label>桌面显示列数</label><select data-bind="columns" data-type="int">'
                + [1, 2, 3, 4].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns || 3) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                + '</select></div>'
                + '<div class="wsb-field"><label>每列文章条数</label><input type="number" data-bind="count" data-type="int" min="2" max="12" value="' + escHtml(c.count || 5) + '"></div>'
                + '</div>'
                + '</div>';

            var groups = Array.isArray(c.groups) ? c.groups : [];
            var groupsHtml = groups.map(function (gr, idx) {
                return '<div class="wsb-repeater-card" data-rep="groups" data-rep-idx="' + idx + '">'
                    + '<div class="wsb-repeater-head">'
                    + '<strong>分组 #' + (idx + 1) + (gr.title ? (' · ' + escHtml(gr.title)) : '') + '</strong>'
                    + '<div class="wsb-stat-item-ops">'
                    + '<button type="button" class="wsb-icon-btn" data-rep-act="up" data-rep="groups" data-rep-idx="' + idx + '"' + (idx === 0 ? ' disabled' : '') + '>↑</button>'
                    + '<button type="button" class="wsb-icon-btn" data-rep-act="down" data-rep="groups" data-rep-idx="' + idx + '"' + (idx === groups.length - 1 ? ' disabled' : '') + '>↓</button>'
                    + '<button type="button" class="wsb-icon-btn is-danger" data-rep-act="del" data-rep="groups" data-rep-idx="' + idx + '">×</button>'
                    + '</div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-3">'
                    + '<div class="wsb-field"><label>分类</label><select data-rep-field="category_slug">' + categorySelectOptions(categories, gr.category_slug || '', '-- 全站文章 --') + '</select></div>'
                    + '<div class="wsb-field"><label>排序方式</label><select data-rep-field="orderby">' + selectOptionsHtml(ORDERBY_POST_OPTIONS, gr.orderby || 'date') + '</select></div>'
                    + '<div class="wsb-field"><label>卡片标题（可选）</label><input type="text" data-rep-field="title" value="' + escHtml(gr.title || '') + '" placeholder="留空取分类名"></div>'
                    + '</div>'
                    + '</div>';
            }).join('');

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">展示分类组（最多 8 组）</h4>'
                + '<div class="wsb-repeater-list">' + (groupsHtml || '<div class="wsb-gallery-empty">暂无分类组，点击下方添加。</div>') + '</div>'
                + '<div style="margin-top:10px"><button type="button" class="wi-btn wi-btn-s" data-rep-add="groups">+ 添加分类组</button></div>'
                + '</div>';
        } else if (block.type === 'coupons') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">优惠码区块设置</h4>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>区块标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '"></div>'
                + '<div class="wsb-field"><label>副标题</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '"></div>'
                + '</div>'
                + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                + '<div class="wsb-field"><label>桌面端列数</label><select data-bind="columns" data-type="int">'
                + [2, 3, 4].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns || 3) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                + '</select></div>'
                + '<div class="wsb-field"><label>最多展示条数</label><input type="number" data-bind="limit" data-type="int" min="1" max="30" value="' + escHtml(c.limit || 12) + '"></div>'
                + '<div class="wsb-field"><label>复制按钮文字</label><input type="text" data-bind="copy_label" value="' + escHtml(c.copy_label || '复制') + '"></div>'
                + '</div>'
                + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                + switchHtml('show_badge', '显示徽章标签', !!c.show_badge)
                + switchHtml('show_validity', '显示有效期', !!c.show_validity)
                + switchHtml('show_status', '显示生效状态', !!c.show_status)
                + '</div>'
                + '<div class="wsb-field" style="margin-top:12px"><label>指定优惠码（不勾选自动展示全部已启用）</label>'
                + renderCouponChips(coupons, 'selected_ids', c.selected_ids)
                + '</div>'
                + '</div>';
        } else if (block.type === 'stats') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">背景横幅与动画参数</h4>'
                + '<div class="wsb-field-grid-3">'
                + '<div class="wsb-field"><label>可选区块标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="留空不显示"></div>'
                + '<div class="wsb-field"><label>桌面端列数</label><select data-bind="columns" data-type="int">'
                + [2, 3, 4, 5, 6].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns || 5) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                + '</select></div>'
                + '<div class="wsb-field"><label>背景风格</label><select data-bind="bg_style">'
                + '<option value="fixed"' + (c.bg_style !== 'scroll' ? ' selected' : '') + '>固定视差 (fixed)</option>'
                + '<option value="scroll"' + (c.bg_style === 'scroll' ? ' selected' : '') + '>跟随滚动 (scroll)</option>'
                + '</select></div>'
                + '</div>'
                + '<div style="margin-top:12px">' + mediaInputHtml('bg_image', '背景图 URL', c.bg_image, '留空默认使用主题 overview.webp') + '</div>'
                + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                + rangeHtml('bg_overlay', '暗色遮罩 (%)', c.bg_overlay != null ? c.bg_overlay : 58, 0, 90, '%')
                + '<div class="wsb-field"><label>建站日期</label><input type="date" data-bind="start_date" value="' + escHtml(c.start_date) + '"></div>'
                + '<div class="wsb-field"><label>近期更新天数</label><input type="number" data-bind="recent_days" data-type="int" min="1" max="365" value="' + escHtml(c.recent_days || 7) + '"></div>'
                + '</div>'
                + '<div style="margin-top:10px">' + switchHtml('animate_count', '进入视口时播放数字滚动递增动画', c.animate_count !== false) + '</div>'
                + '</div>';

            var statItems = Array.isArray(c.items) ? c.items : [];
            var itemsHtml = statItems.map(function (it, idx) {
                var typeOpts = selectOptionsHtml(STAT_TYPE_OPTIONS, it.type);
                return '<div class="wsb-stat-item-row" data-stat-idx="' + idx + '">'
                    + '<label class="wsb-switch is-sm" title="启用">'
                    + '<input type="checkbox" data-stat-field="enabled"' + (it.enabled !== false ? ' checked' : '') + '>'
                    + '<span class="wsb-switch-track"></span>'
                    + '</label>'
                    + '<select data-stat-field="type">' + typeOpts + '</select>'
                    + '<input type="text" data-stat-field="label" value="' + escHtml(it.label) + '" placeholder="指标名称">'
                    + '<input type="text" data-stat-field="value" value="' + escHtml(it.value) + '" placeholder="' + (it.type === 'custom' ? '自定义数值' : '留空自动统计') + '"' + (it.type === 'custom' ? '' : ' disabled') + '>'
                    + '<input type="text" data-stat-field="suffix" value="' + escHtml(it.suffix) + '" placeholder="后缀(+/篇)">'
                    + '<div class="wsb-stat-item-ops">'
                    + '<button type="button" class="wsb-icon-btn" data-stat-act="up" data-stat-idx="' + idx + '"' + (idx === 0 ? ' disabled' : '') + '>↑</button>'
                    + '<button type="button" class="wsb-icon-btn" data-stat-act="down" data-stat-idx="' + idx + '"' + (idx === statItems.length - 1 ? ' disabled' : '') + '>↓</button>'
                    + '<button type="button" class="wsb-icon-btn is-danger" data-stat-act="del" data-stat-idx="' + idx + '">×</button>'
                    + '</div>'
                    + '</div>';
            }).join('');

            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">统计指标项（最多 12 项）</h4>'
                + '<div class="wsb-stats-items">' + (itemsHtml || '<div class="wsb-gallery-empty">暂无指标项，请点击下方添加。</div>') + '</div>'
                + '<div style="margin-top:10px"><button type="button" class="wi-btn wi-btn-s" data-add-stat="1">+ 添加统计指标</button></div>'
                + '</div>';
        } else if (block.type === 'shop_cdk_cards') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">商城卡密发放设置（需启用 WiShop 插件）</h4>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>模块标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '优惠卡密领取') + '"></div>'
                + '<div class="wsb-field"><label>副标题描述</label><input type="text" data-bind="desc" value="' + escHtml(c.desc || '') + '"></div>'
                + '</div>'
                + '<div class="wsb-field" style="margin-top:12px"><label>卡密列表（每行一个卡密，最多 24 个；前台自动校验实时状态）</label>'
                + '<textarea rows="6" class="wsb-code-textarea" data-bind="cdk_data" placeholder="每行粘贴一个在 WiShop 卡券管理生成的卡密">' + escHtml(c.cdk_data || '') + '</textarea></div>'
                + '</div>';
        } else if (block.type === 'shop_vip_cards') {
            body += '<div class="wsb-section">'
                + '<h4 class="wsb-section-title">VIP 会员套餐介绍（自动读取 WiShop VIP 配置）</h4>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>模块标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || 'VIP 会员特权') + '"></div>'
                + '<div class="wsb-field"><label>副标题描述</label><input type="text" data-bind="desc" value="' + escHtml(c.desc || '') + '"></div>'
                + '</div>'
                + '<p class="wsb-help" style="margin-top:8px">具体会员档位价格与权益请在「商城管理 → 商城设置 → VIP 会员配置」中维护。</p>'
                + '</div>';
        }

        return body;
    }

    /* =========================================================================
     * 渲染 10 类文章侧边栏小工具表单主体
     * ========================================================================= */
    function renderSidebarWidgetFields(widget, ctx) {
        var c = widget.config || {};
        var categories = (ctx && ctx.categories) || [];
        var body = '';

        if (widget.type === 'sidebar_post_pay') {
            body += '<div class="wsb-field"><label>卡片标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '资源下载') + '"></div>'
                + '<div class="wsb-field-grid-3" style="margin-top:8px">'
                + switchHtml('is_downurl_count', '显示资源数量', c.is_downurl_count !== false)
                + switchHtml('is_modified_date', '显示更新日期', c.is_modified_date !== false)
                + switchHtml('is_sales_count', '显示已售数量', c.is_sales_count !== false)
                + '</div>'
                + '<div class="wsb-field" style="margin-top:8px"><label>移动端 (&lt;992px) 自动展示位置</label><select data-bind="resize_position">'
                + '<option value="bottom"' + (c.resize_position !== 'top' ? ' selected' : '') + '>正文底部</option>'
                + '<option value="top"' + (c.resize_position === 'top' ? ' selected' : '') + '>正文顶部</option>'
                + '</select></div>'
                + '<div class="wsb-field" style="margin-top:8px"><label>底部声明文案（可选）</label><input type="text" data-bind="footer_text" value="' + escHtml(c.footer_text || '') + '" placeholder="例如：下载遇到问题请提交工单"></div>';
        } else if (widget.type === 'sidebar_toc') {
            body += '<div class="wsb-field"><label>小工具标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '文章目录') + '"></div>'
                + '<div class="wsb-field"><label>最大标题层级</label><select data-bind="max_depth" data-type="int">'
                + '<option value="2"' + (Number(c.max_depth) === 2 ? ' selected' : '') + '>仅提取 H2</option>'
                + '<option value="3"' + (Number(c.max_depth || 3) === 3 ? ' selected' : '') + '>提取 H2 与 H3</option>'
                + '</select></div>'
                + switchHtml('sticky', '滚动时吸顶固定', c.sticky !== false, '正文标题少于 2 个时自动隐藏。');
        } else if (widget.type === 'sidebar_author') {
            body += '<div class="wsb-field"><label>小工具标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '作者信息') + '"></div>'
                + '<div class="wsb-field"><label>作者简介文案（留空显示默认文案）</label><textarea rows="2" data-bind="bio" placeholder="可选个性化简介">' + escHtml(c.bio || '') + '</textarea></div>'
                + '<div class="wsb-field-grid-2">'
                + switchHtml('show_posts', '显示文章数', c.show_posts !== false)
                + switchHtml('show_comments', '显示评论数', c.show_comments !== false)
                + switchHtml('show_favs', '显示收藏数', c.show_favs !== false)
                + switchHtml('show_more_btn', '显示「TA的全部文章」按钮', c.show_more_btn !== false)
                + '</div>';
        } else if (widget.type === 'sidebar_posts') {
            body += '<div class="wsb-field"><label>小工具标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '相关文章') + '"></div>'
                + '<div class="wsb-field"><label>指定分类（留空自动取当前文章主分类）</label><select data-bind="category_slug">'
                + categorySelectOptions(categories, c.category_slug || '', '-- 自动跟随当前文章主分类 --')
                + '</select></div>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>排序方式</label><select data-bind="orderby">' + selectOptionsHtml(ORDERBY_SIDEBAR_POST_OPTIONS, c.orderby || 'date') + '</select></div>'
                + '<div class="wsb-field"><label>显示篇数 (1~12)</label><input type="number" data-bind="count" data-type="int" min="1" max="12" value="' + escHtml(c.count || 6) + '"></div>'
                + '</div>'
                + '<div style="margin-top:8px">' + switchHtml('show_thumb', '显示左侧缩略图', c.show_thumb !== false) + '</div>';
        } else if (widget.type === 'sidebar_ranking') {
            body += '<div class="wsb-field"><label>小工具标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '热门排行') + '"></div>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>排行依据</label><select data-bind="orderby">'
                + selectOptionsHtml([
                    { value: 'views', label: '阅读量排行' },
                    { value: 'likes', label: '点赞量排行' },
                    { value: 'favs', label: '收藏量排行' },
                    { value: 'comments', label: '评论数排行' },
                    { value: 'down_num', label: '下载量排行 (WiShop)' },
                    { value: 'pay_num', label: '销量排行 (WiShop)' }
                ], c.orderby || 'views')
                + '</select></div>'
                + '<div class="wsb-field"><label>显示条数 (1~12)</label><input type="number" data-bind="count" data-type="int" min="1" max="12" value="' + escHtml(c.count || 6) + '"></div>'
                + '</div>'
                + '<div style="margin-top:8px">' + switchHtml('show_metric', '右侧显示统计数字', c.show_metric !== false) + '</div>';
        } else if (widget.type === 'sidebar_search') {
            body += '<div class="wsb-field"><label>小工具标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '站内搜索') + '"></div>'
                + '<div class="wsb-field"><label>占位提示词</label><input type="text" data-bind="placeholder" value="' + escHtml(c.placeholder || '输入关键词搜索…') + '"></div>'
                + switchHtml('show_cat_select', '显示分类下拉框', !!c.show_cat_select);
        } else if (widget.type === 'sidebar_recent_comments') {
            body += '<div class="wsb-field"><label>小工具标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '最新评论') + '"></div>'
                + '<div class="wsb-field"><label>显示条数 (1~12)</label><input type="number" data-bind="count" data-type="int" min="1" max="12" value="' + escHtml(c.count || 5) + '"></div>'
                + switchHtml('exclude_author', '排除博主/作者本人回复', !!c.exclude_author);
        } else if (widget.type === 'sidebar_categories') {
            body += '<div class="wsb-field"><label>小工具标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '内容分类') + '"></div>'
                + '<div class="wsb-field"><label>最多展示分类数 (3~30)</label><input type="number" data-bind="limit" data-type="int" min="3" max="30" value="' + escHtml(c.limit || 10) + '"></div>'
                + '<div class="wsb-field-grid-2">'
                + switchHtml('show_count', '显示文章数', c.show_count !== false)
                + switchHtml('only_with_posts', '仅显示非空分类', c.only_with_posts !== false)
                + '</div>';
        } else if (widget.type === 'sidebar_tag_cloud') {
            body += '<div class="wsb-field"><label>小工具标题</label><input type="text" data-bind="title" value="' + escHtml(c.title || '热门标签') + '"></div>'
                + '<div class="wsb-field-grid-2">'
                + '<div class="wsb-field"><label>展示上限 (5~50)</label><input type="number" data-bind="limit" data-type="int" min="5" max="50" value="' + escHtml(c.limit || 20) + '"></div>'
                + '<div class="wsb-field"><label>排序方式</label><select data-bind="orderby">'
                + '<option value="count"' + (c.orderby !== 'name' ? ' selected' : '') + '>按文章热度</option>'
                + '<option value="name"' + (c.orderby === 'name' ? ' selected' : '') + '>按标签名称</option>'
                + '</select></div>'
                + '</div>';
        } else if (widget.type === 'sidebar_custom_html') {
            body += '<div class="wsb-field"><label>小工具标题（留空不显示标题栏）</label><input type="text" data-bind="title" value="' + escHtml(c.title || '') + '" placeholder="例如：交流群 / 精选推荐"></div>'
                + '<div class="wsb-field"><label>HTML 代码内容</label><textarea rows="5" class="wsb-code-textarea" data-bind="html" placeholder="支持任意合法 HTML 片段">' + escHtml(c.html || '') + '</textarea></div>'
                + switchHtml('card_wrap', '使用默认侧边栏卡片外框包裹', c.card_wrap !== false);
        }

        return body;
    }

    /* =========================================================================
     * 共享检查器事件绑定（支持 homepage.php 右栏 & customizer.php 左栏手风琴）
     * ========================================================================= */
    function bindInspectorEvents(container, getBlock, onChange, ctx) {
        if (!container) {
            return;
        }
        var uploadUrl = (ctx && ctx.uploadUrl) || '';

        var hiddenFileInput = document.createElement('input');
        hiddenFileInput.type = 'file';
        hiddenFileInput.accept = 'image/*';
        hiddenFileInput.style.display = 'none';
        document.body.appendChild(hiddenFileInput);
        var uploadCtx = null;

        hiddenFileInput.addEventListener('change', function () {
            var file = hiddenFileInput.files && hiddenFileInput.files[0];
            hiddenFileInput.value = '';
            if (!file || !uploadCtx || !uploadUrl) {
                return;
            }
            var target = uploadCtx;
            uploadCtx = null;
            showToast('正在上传图片…', 'info');
            uploadSingleImage(uploadUrl, file).then(function (res) {
                if (!res || !res.ok || !res.url) {
                    showToast((res && res.message) || '图片上传失败', 'err');
                    return;
                }
                var blk = getBlock(target.el);
                if (!blk) {
                    return;
                }
                if (target.rep) {
                    var listKey = target.rep === 'div_items' ? 'items' : target.rep;
                    if (Array.isArray(blk.config[listKey]) && blk.config[listKey][target.repIdx]) {
                        blk.config[listKey][target.repIdx][target.field] = res.url;
                    }
                } else {
                    blk.config[target.bindPath] = res.url;
                }
                onChange(blk, true);
                showToast('图片上传成功', 'ok');
            }).catch(function () {
                showToast('网络异常，图片上传失败', 'err');
            });
        });

        function applyFieldChange(el) {
            var block = getBlock(el);
            if (!block) {
                return;
            }
            if (!block.config) {
                block.config = {};
            }

            if (el.hasAttribute('data-block-enabled')) {
                block.enabled = !!el.checked;
                onChange(block, true);
                return;
            }

            // 1. 通用重复器字段（slides / div_items / buttons / groups）
            var repField = el.getAttribute('data-rep-field');
            if (repField) {
                var repCard = el.closest('[data-rep][data-rep-idx]');
                if (!repCard) {
                    return;
                }
                var repName = repCard.getAttribute('data-rep');
                var repIdx = parseInt(repCard.getAttribute('data-rep-idx'), 10);
                var arrKey = repName === 'div_items' ? 'items' : repName;
                if (Array.isArray(block.config[arrKey]) && block.config[arrKey][repIdx]) {
                    block.config[arrKey][repIdx][repField] = el.value;
                    // 颜色选择器与文本框互相联动
                    var colorWrap = el.closest('.wsb-color-input');
                    if (colorWrap) {
                        colorWrap.querySelectorAll('[data-rep-field="' + repField + '"]').forEach(function (peer) {
                            if (peer !== el && (peer.type !== 'color' || /^#[0-9a-fA-F]{6}$/.test(el.value))) {
                                peer.value = el.value;
                            }
                        });
                    }
                    onChange(block, false);
                }
                return;
            }

            // 2. stats items 行内字段
            var statField = el.getAttribute('data-stat-field');
            if (statField) {
                var row = el.closest('[data-stat-idx]');
                var sIdx = row ? parseInt(row.getAttribute('data-stat-idx'), 10) : -1;
                if (sIdx >= 0 && Array.isArray(block.config.items) && block.config.items[sIdx]) {
                    if (statField === 'enabled') {
                        block.config.items[sIdx].enabled = !!el.checked;
                    } else {
                        block.config.items[sIdx][statField] = el.value;
                    }
                    onChange(block, statField === 'type');
                }
                return;
            }

            // 3. 普通绑定字段
            var path = el.getAttribute('data-bind');
            if (!path) {
                return;
            }
            var type = el.getAttribute('data-type') || 'string';
            var val;
            if (type === 'bool') {
                val = !!el.checked;
            } else if (type === 'int') {
                val = parseInt(el.value, 10);
                if (isNaN(val)) {
                    val = 0;
                }
            } else {
                val = el.value;
            }
            block.config[path] = val;

            // 联动颜色选择器与输入框
            var cWrap = el.closest('.wsb-color-input');
            if (cWrap) {
                cWrap.querySelectorAll('[data-bind="' + path + '"]').forEach(function (peer) {
                    if (peer !== el && (peer.type !== 'color' || /^#[0-9a-fA-F]{6}$/.test(val))) {
                        peer.value = val;
                    }
                });
            }

            // 滑块读数同步
            if (el.type === 'range') {
                var scope = el.closest('.wsb-field') || container;
                var readout = scope.querySelector('[data-range-val="' + path + '"]');
                if (readout) {
                    var unit = el.getAttribute('data-unit') || '';
                    readout.textContent = val + unit;
                }
            }

            // 图片实时预览同步
            var mediaWrap = el.closest('[data-media-wrap]');
            if (mediaWrap) {
                var preview = mediaWrap.querySelector('.wsb-media-preview');
                if (preview) {
                    var img = preview.querySelector('img');
                    if (val) {
                        if (img) img.src = val;
                        preview.hidden = false;
                    } else {
                        preview.hidden = true;
                    }
                }
            }

            onChange(block, el.getAttribute('data-rerender') === '1');
        }

        function addHotTag(triggerEl) {
            var block = getBlock(triggerEl);
            var editor = triggerEl.closest('.wsb-tag-editor');
            var inp = editor ? editor.querySelector('.wsb-hottag-input') : null;
            if (!inp || !block) {
                return;
            }
            var val = (inp.value || '').trim();
            if (!val) {
                return;
            }
            if (!Array.isArray(block.config.hot_tags)) {
                block.config.hot_tags = [];
            }
            if (block.config.hot_tags.indexOf(val) === -1 && block.config.hot_tags.length < 24) {
                block.config.hot_tags.push(val);
                onChange(block, true);
            } else {
                inp.value = '';
            }
        }

        container.addEventListener('input', function (e) {
            if (e.target.classList && e.target.classList.contains('wsb-hottag-input')) {
                return;
            }
            if (e.target.type === 'checkbox' || e.target.tagName === 'SELECT') {
                return;
            }
            applyFieldChange(e.target);
        });

        container.addEventListener('change', function (e) {
            if (e.target.classList && e.target.classList.contains('wsb-hottag-input')) {
                return;
            }
            applyFieldChange(e.target);
        });

        container.addEventListener('keydown', function (e) {
            if (e.target.classList && e.target.classList.contains('wsb-hottag-input') && e.key === 'Enter') {
                e.preventDefault();
                addHotTag(e.target);
            }
        });

        container.addEventListener('click', function (e) {
            // 重复器图片上传
            var repUp = e.target.closest('.wsb-rep-upload');
            if (repUp) {
                uploadCtx = {
                    el: repUp,
                    rep: repUp.getAttribute('data-rep'),
                    repIdx: parseInt(repUp.getAttribute('data-rep-idx'), 10),
                    field: repUp.getAttribute('data-rep-field')
                };
                hiddenFileInput.click();
                return;
            }

            // 普通图片上传
            var upBtn = e.target.closest('.wsb-upload-trigger');
            if (upBtn) {
                uploadCtx = { el: upBtn, bindPath: upBtn.getAttribute('data-target-bind') };
                hiddenFileInput.click();
                return;
            }

            // 清空图片
            var clearBtn = e.target.closest('.wsb-clear-media');
            if (clearBtn) {
                var blkC = getBlock(clearBtn);
                if (blkC) {
                    blkC.config[clearBtn.getAttribute('data-target-bind')] = '';
                    onChange(blkC, true);
                }
                return;
            }

            // 添加热词
            var addHt = e.target.closest('[data-add-hottag]');
            if (addHt) {
                addHotTag(addHt);
                return;
            }

            // 删除热词
            var delTagBtn = e.target.closest('[data-del-hottag]');
            if (delTagBtn) {
                var blkHt = getBlock(delTagBtn);
                var tIdx = parseInt(delTagBtn.getAttribute('data-del-hottag'), 10);
                if (blkHt && Array.isArray(blkHt.config.hot_tags) && tIdx >= 0) {
                    blkHt.config.hot_tags.splice(tIdx, 1);
                    onChange(blkHt, true);
                }
                return;
            }

            // 快速点击热词
            var quickTagBtn = e.target.closest('[data-quick-hottag]');
            if (quickTagBtn) {
                var blkQ = getBlock(quickTagBtn);
                if (!blkQ) {
                    return;
                }
                var word = quickTagBtn.getAttribute('data-quick-hottag');
                if (!Array.isArray(blkQ.config.hot_tags)) {
                    blkQ.config.hot_tags = [];
                }
                var pos = blkQ.config.hot_tags.indexOf(word);
                if (pos !== -1) {
                    blkQ.config.hot_tags.splice(pos, 1);
                } else if (blkQ.config.hot_tags.length < 24) {
                    blkQ.config.hot_tags.push(word);
                }
                onChange(blkQ, true);
                return;
            }

            // 多选芯片组
            var chipBtn = e.target.closest('[data-chip-val]');
            if (chipBtn) {
                var wrap = chipBtn.closest('[data-multi-chips]');
                var blkM = getBlock(chipBtn);
                if (wrap && blkM) {
                    var bindPath = wrap.getAttribute('data-multi-chips');
                    var chipType = wrap.getAttribute('data-chip-type') || 'string';
                    var rawVal = chipBtn.getAttribute('data-chip-val');
                    var val = chipType === 'int' ? parseInt(rawVal, 10) : rawVal;
                    if (!Array.isArray(blkM.config[bindPath])) {
                        blkM.config[bindPath] = [];
                    }
                    var arr = blkM.config[bindPath];
                    var idx = arr.indexOf(val);
                    if (idx !== -1) {
                        arr.splice(idx, 1);
                    } else {
                        arr.push(val);
                    }
                    onChange(blkM, true);
                }
                return;
            }

            // 通用重复器新增
            var repAdd = e.target.closest('[data-rep-add]');
            if (repAdd) {
                var blkR = getBlock(repAdd);
                if (!blkR) {
                    return;
                }
                var repKey = repAdd.getAttribute('data-rep-add');
                var realKey = repKey === 'div_items' ? 'items' : repKey;
                if (!Array.isArray(blkR.config[realKey])) {
                    blkR.config[realKey] = [];
                }
                var list = blkR.config[realKey];
                var limits = { slides: 12, div_items: 8, buttons: 4, groups: 8 };
                if (list.length >= (limits[repKey] || 10)) {
                    showToast('已达到该列表最大条数上限', 'err');
                    return;
                }
                if (repKey === 'slides') {
                    list.push({ img: '', title: '新幻灯片', desc: '', href: '', target: '_self', btn_text: '' });
                } else if (repKey === 'div_items') {
                    list.push({ title: '新特性项', icon: 'spark', color: '#3b82f6', desc: '特性介绍文案', link: '', target: '_self' });
                } else if (repKey === 'buttons') {
                    list.push({ title: '新按钮', icon: 'spark', link: '#', target: '_self', color: 'primary' });
                } else if (repKey === 'groups') {
                    list.push({ category_slug: '', orderby: 'date', title: '' });
                }
                onChange(blkR, true);
                return;
            }

            // 通用重复器排序/删除
            var repAct = e.target.closest('[data-rep-act]');
            if (repAct) {
                var blkRA = getBlock(repAct);
                if (!blkRA) {
                    return;
                }
                var act = repAct.getAttribute('data-rep-act');
                var rName = repAct.getAttribute('data-rep');
                var rIdx = parseInt(repAct.getAttribute('data-rep-idx'), 10);
                var rArrKey = rName === 'div_items' ? 'items' : rName;
                var rList = blkRA.config[rArrKey] || [];
                if (rIdx < 0 || rIdx >= rList.length) {
                    return;
                }
                if (act === 'up' && rIdx > 0) {
                    var t1 = rList[rIdx - 1];
                    rList[rIdx - 1] = rList[rIdx];
                    rList[rIdx] = t1;
                } else if (act === 'down' && rIdx < rList.length - 1) {
                    var t2 = rList[rIdx + 1];
                    rList[rIdx + 1] = rList[rIdx];
                    rList[rIdx] = t2;
                } else if (act === 'del') {
                    rList.splice(rIdx, 1);
                }
                onChange(blkRA, true);
                return;
            }

            // 统计项增删/移动
            if (e.target.closest('[data-add-stat]')) {
                var blkS = getBlock(e.target);
                if (!blkS) {
                    return;
                }
                if (!Array.isArray(blkS.config.items)) {
                    blkS.config.items = [];
                }
                if (blkS.config.items.length >= 12) {
                    showToast('最多支持 12 个统计指标', 'err');
                    return;
                }
                blkS.config.items.push({ type: 'custom', label: '自定义指标', value: '100', suffix: '+', enabled: true });
                onChange(blkS, true);
                return;
            }

            var statActBtn = e.target.closest('[data-stat-act]');
            if (statActBtn) {
                var blkSA = getBlock(statActBtn);
                if (!blkSA) {
                    return;
                }
                var sAct = statActBtn.getAttribute('data-stat-act');
                var sIdx = parseInt(statActBtn.getAttribute('data-stat-idx'), 10);
                var items = blkSA.config.items || [];
                if (sIdx < 0 || sIdx >= items.length) {
                    return;
                }
                if (sAct === 'up' && sIdx > 0) {
                    var tmp = items[sIdx - 1];
                    items[sIdx - 1] = items[sIdx];
                    items[sIdx] = tmp;
                } else if (sAct === 'down' && sIdx < items.length - 1) {
                    var tmp2 = items[sIdx + 1];
                    items[sIdx + 1] = items[sIdx];
                    items[sIdx] = tmp2;
                } else if (sAct === 'del') {
                    items.splice(sIdx, 1);
                }
                onChange(blkSA, true);
            }
        });
    }

    // 导出共享引擎供 customizer.js 与其他模块复用
    window.WiStudioEngine = {
        escHtml: escHtml,
        deepClone: deepClone,
        showToast: showToast,
        uploadSingleImage: uploadSingleImage,
        HOME_BLOCK_ORDER: HOME_BLOCK_ORDER,
        HOME_BLOCK_META: HOME_BLOCK_META,
        SIDEBAR_WIDGET_ORDER: SIDEBAR_WIDGET_ORDER,
        SIDEBAR_WIDGET_META: SIDEBAR_WIDGET_META,
        defaultHomeConfig: defaultHomeConfig,
        defaultSidebarConfig: defaultSidebarConfig,
        blockSummary: blockSummary,
        sidebarSummary: sidebarSummary,
        renderHomeBlockFields: renderHomeBlockFields,
        renderSidebarWidgetFields: renderSidebarWidgetFields,
        bindInspectorEvents: bindInspectorEvents
    };

    /* =========================================================================
     * 1. 主页组件库可视化编排器（panels/homepage.php）
     * ========================================================================= */
    function initHomepageStudio() {
        var root = document.getElementById('wiHomepageStudio');
        var cfg = window.WiStudioBuilderConfig;
        if (!root || !cfg) {
            return;
        }

        var state = {
            blocks: Array.isArray(cfg.blocks) ? deepClone(cfg.blocks) : [],
            selectedId: null,
            dirty: false,
            saving: false
        };
        if (state.blocks.length > 0) {
            state.selectedId = state.blocks[0].id;
        }

        var listEl = document.getElementById('wsbBlockList');
        var countEl = document.getElementById('wsbBlockCount');
        var inspectorEl = document.getElementById('wsbInspector');
        var dirtyEl = document.getElementById('wsbDirtyBadge');
        var saveBtn = document.getElementById('wsbSaveBtn');
        var resetBtn = document.getElementById('wsbResetBtn');
        var paletteToggle = document.getElementById('wsbPaletteToggle');
        var paletteGrid = document.getElementById('wsbPaletteGrid');

        function setDirty(flag) {
            state.dirty = !!flag;
            if (dirtyEl) {
                dirtyEl.hidden = !state.dirty;
            }
        }

        function findBlock(id) {
            for (var i = 0; i < state.blocks.length; i++) {
                if (state.blocks[i].id === id) {
                    return { block: state.blocks[i], index: i };
                }
            }
            return null;
        }

        function generateId(type) {
            var base = type.replace(/_/g, '-');
            var n = 1;
            var exists = {};
            state.blocks.forEach(function (b) { exists[b.id] = true; });
            while (exists[base + '-' + n]) {
                n++;
            }
            return base + '-' + n;
        }

        function renderList() {
            var enabledCount = state.blocks.filter(function (b) { return b.enabled !== false; }).length;
            if (countEl) {
                countEl.textContent = enabledCount + ' / ' + state.blocks.length + ' 启用';
            }
            if (!listEl) {
                return;
            }
            if (state.blocks.length === 0) {
                listEl.innerHTML = '<li class="wsb-gallery-empty">暂无组件，请点击下方「+ 添加组件」创建主页内容。</li>';
                return;
            }
            var html = '';
            state.blocks.forEach(function (block, idx) {
                var meta = HOME_BLOCK_META[block.type] || { label: block.type, icon: '' };
                var isSelected = block.id === state.selectedId;
                var cls = 'wsb-block-card' + (isSelected ? ' is-selected' : '') + (block.enabled === false ? ' is-disabled' : '');
                html += '<li class="' + cls + '" data-id="' + escHtml(block.id) + '" draggable="true">'
                    + '<span class="wsb-drag-handle" title="拖拽排序">⋮⋮</span>'
                    + '<span class="wsb-block-icon">' + meta.icon + '</span>'
                    + '<div class="wsb-block-info">'
                    + '<div class="wsb-block-name">' + escHtml(meta.label) + '</div>'
                    + '<div class="wsb-block-meta">' + escHtml(blockSummary(block)) + '</div>'
                    + '</div>'
                    + '<div class="wsb-block-ops">'
                    + '<label class="wsb-switch is-sm" title="启用/停用" data-no-select="1">'
                    + '<input type="checkbox" class="wsb-block-toggle" data-id="' + escHtml(block.id) + '"' + (block.enabled !== false ? ' checked' : '') + '>'
                    + '<span class="wsb-switch-track"></span>'
                    + '</label>'
                    + '<button type="button" class="wsb-icon-btn" data-act="up" data-id="' + escHtml(block.id) + '" title="上移"' + (idx === 0 ? ' disabled' : '') + '>↑</button>'
                    + '<button type="button" class="wsb-icon-btn" data-act="down" data-id="' + escHtml(block.id) + '" title="下移"' + (idx === state.blocks.length - 1 ? ' disabled' : '') + '>↓</button>'
                    + '<button type="button" class="wsb-icon-btn" data-act="dup" data-id="' + escHtml(block.id) + '" title="复制组件">⧉</button>'
                    + '<button type="button" class="wsb-icon-btn is-danger" data-act="del" data-id="' + escHtml(block.id) + '" title="删除组件">×</button>'
                    + '</div>'
                    + '</li>';
            });
            listEl.innerHTML = html;
        }

        function renderInspector() {
            if (!inspectorEl) {
                return;
            }
            var found = state.selectedId ? findBlock(state.selectedId) : null;
            if (!found) {
                inspectorEl.innerHTML = '<div class="wsb-inspector-empty">请在左侧选择一个组件进行可视化配置，或点击「+ 添加组件」。</div>';
                return;
            }
            var block = found.block;
            var meta = HOME_BLOCK_META[block.type] || { label: block.type, desc: '' };

            var head = '<div class="wsb-inspector-head">'
                + '<div class="wsb-inspector-title">'
                + '<span class="wsb-block-icon">' + (meta.icon || '') + '</span>'
                + '<div><h3>' + escHtml(meta.label) + '</h3><div class="wi-muted">' + escHtml(meta.desc || '') + '</div></div>'
                + '<span class="wsb-inspector-id">' + escHtml(block.id) + '</span>'
                + '</div>'
                + '<label class="wsb-switch">'
                + '<input type="checkbox" data-block-enabled="1"' + (block.enabled !== false ? ' checked' : '') + '>'
                + '<span class="wsb-switch-track"></span>'
                + '<span class="wsb-switch-state">' + (block.enabled !== false ? '已启用' : '已停用') + '</span>'
                + '</label>'
                + '</div>';

            var body = '<div class="wsb-inspector-body">' + renderHomeBlockFields(block, cfg) + '</div>';
            inspectorEl.innerHTML = head + body;
        }

        function renderAll() {
            renderList();
            renderInspector();
        }

        if (listEl) {
            listEl.addEventListener('click', function (e) {
                if (e.target.closest('[data-no-select]')) {
                    return;
                }
                var actBtn = e.target.closest('[data-act]');
                if (actBtn) {
                    e.stopPropagation();
                    var act = actBtn.getAttribute('data-act');
                    var id = actBtn.getAttribute('data-id');
                    var found = findBlock(id);
                    if (!found) {
                        return;
                    }
                    var idx = found.index;
                    if (act === 'up' && idx > 0) {
                        var tmpU = state.blocks[idx - 1];
                        state.blocks[idx - 1] = state.blocks[idx];
                        state.blocks[idx] = tmpU;
                        setDirty(true);
                        renderList();
                    } else if (act === 'down' && idx < state.blocks.length - 1) {
                        var tmpD = state.blocks[idx + 1];
                        state.blocks[idx + 1] = state.blocks[idx];
                        state.blocks[idx] = tmpD;
                        setDirty(true);
                        renderList();
                    } else if (act === 'dup') {
                        if (state.blocks.length >= 40) {
                            showToast('最多允许配置 40 个主页组件', 'err');
                            return;
                        }
                        var copy = deepClone(found.block);
                        copy.id = generateId(copy.type);
                        state.blocks.splice(idx + 1, 0, copy);
                        state.selectedId = copy.id;
                        setDirty(true);
                        renderAll();
                    } else if (act === 'del') {
                        var meta = HOME_BLOCK_META[found.block.type] || { label: found.block.type };
                        if (!window.confirm('确认移除「' + meta.label + '」组件？')) {
                            return;
                        }
                        state.blocks.splice(idx, 1);
                        if (state.selectedId === id) {
                            state.selectedId = state.blocks[idx] ? state.blocks[idx].id : (state.blocks[idx - 1] ? state.blocks[idx - 1].id : null);
                        }
                        setDirty(true);
                        renderAll();
                    }
                    return;
                }

                var card = e.target.closest('.wsb-block-card');
                if (card) {
                    var cid = card.getAttribute('data-id');
                    if (cid && cid !== state.selectedId) {
                        state.selectedId = cid;
                        renderAll();
                    }
                }
            });

            listEl.addEventListener('change', function (e) {
                var toggle = e.target.closest('.wsb-block-toggle');
                if (!toggle) {
                    return;
                }
                var id = toggle.getAttribute('data-id');
                var found = findBlock(id);
                if (!found) {
                    return;
                }
                found.block.enabled = !!toggle.checked;
                setDirty(true);
                renderList();
                if (state.selectedId === id) {
                    renderInspector();
                }
            });

            var dragId = null;
            listEl.addEventListener('dragstart', function (e) {
                var card = e.target.closest('.wsb-block-card');
                if (!card) {
                    return;
                }
                dragId = card.getAttribute('data-id');
                card.classList.add('is-dragging');
                if (e.dataTransfer) {
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', dragId);
                }
            });

            listEl.addEventListener('dragover', function (e) {
                e.preventDefault();
                var card = e.target.closest('.wsb-block-card');
                listEl.querySelectorAll('.wsb-block-card').forEach(function (el) {
                    el.classList.remove('is-drop-before', 'is-drop-after');
                });
                if (!card || card.getAttribute('data-id') === dragId) {
                    return;
                }
                var rect = card.getBoundingClientRect();
                var after = (e.clientY - rect.top) > (rect.height / 2);
                card.classList.add(after ? 'is-drop-after' : 'is-drop-before');
            });

            listEl.addEventListener('drop', function (e) {
                e.preventDefault();
                var card = e.target.closest('.wsb-block-card');
                if (!card || !dragId) {
                    return;
                }
                var targetId = card.getAttribute('data-id');
                if (!targetId || targetId === dragId) {
                    return;
                }
                var from = findBlock(dragId);
                var to = findBlock(targetId);
                if (!from || !to) {
                    return;
                }
                var rect = card.getBoundingClientRect();
                var after = (e.clientY - rect.top) > (rect.height / 2);
                var moved = state.blocks.splice(from.index, 1)[0];
                var newTo = findBlock(targetId);
                var insertAt = newTo ? (newTo.index + (after ? 1 : 0)) : state.blocks.length;
                state.blocks.splice(insertAt, 0, moved);
                setDirty(true);
                renderList();
            });

            listEl.addEventListener('dragend', function () {
                dragId = null;
                listEl.querySelectorAll('.wsb-block-card').forEach(function (el) {
                    el.classList.remove('is-dragging', 'is-drop-before', 'is-drop-after');
                });
            });
        }

        if (paletteToggle && paletteGrid) {
            paletteToggle.addEventListener('click', function () {
                paletteGrid.hidden = !paletteGrid.hidden;
            });
            paletteGrid.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-add-type]');
                if (!btn) {
                    return;
                }
                if (state.blocks.length >= 40) {
                    showToast('最多允许配置 40 个主页组件', 'err');
                    return;
                }
                var type = btn.getAttribute('data-add-type');
                var defaults = (cfg.blockDefaults && cfg.blockDefaults[type] && Object.keys(cfg.blockDefaults[type]).length > 0)
                    ? deepClone(cfg.blockDefaults[type])
                    : defaultHomeConfig(type);
                var newBlock = {
                    id: generateId(type),
                    type: type,
                    enabled: true,
                    config: defaults
                };
                state.blocks.push(newBlock);
                state.selectedId = newBlock.id;
                paletteGrid.hidden = true;
                setDirty(true);
                renderAll();
                showToast('已添加组件：' + (HOME_BLOCK_META[type] ? HOME_BLOCK_META[type].label : type), 'info');
            });
        }

        bindInspectorEvents(
            inspectorEl,
            function () {
                var found = state.selectedId ? findBlock(state.selectedId) : null;
                return found ? found.block : null;
            },
            function (_blk, needRerender) {
                setDirty(true);
                renderList();
                if (needRerender) {
                    renderInspector();
                }
            },
            cfg
        );

        function saveLayout() {
            if (state.saving) {
                return;
            }
            state.saving = true;
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.textContent = '正在保存…';
            }
            var fd = new FormData();
            fd.append('layout_json', JSON.stringify(state.blocks));
            fetch(cfg.saveUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                credentials: 'same-origin',
                body: fd
            }).then(function (res) {
                return res.json();
            }).then(function (data) {
                if (data && data.ok) {
                    if (Array.isArray(data.blocks)) {
                        state.blocks = data.blocks;
                        if (state.selectedId && !findBlock(state.selectedId)) {
                            state.selectedId = state.blocks[0] ? state.blocks[0].id : null;
                        }
                    }
                    setDirty(false);
                    renderAll();
                    showToast(data.message || '主页布局已保存并发布', 'ok');
                } else {
                    showToast((data && data.message) || '保存失败，请重试', 'err');
                }
            }).catch(function () {
                showToast('网络请求失败，请检查登录状态后重试', 'err');
            }).finally(function () {
                state.saving = false;
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = '保存并发布主页';
                }
            });
        }

        if (saveBtn) {
            saveBtn.addEventListener('click', saveLayout);
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                if (!window.confirm('确认恢复默认主页布局？当前自定义编排将被覆盖。')) {
                    return;
                }
                resetBtn.disabled = true;
                fetch(cfg.resetUrl, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin'
                }).then(function (res) {
                    return res.json();
                }).then(function (data) {
                    if (data && data.ok && Array.isArray(data.blocks)) {
                        state.blocks = data.blocks;
                        state.selectedId = state.blocks[0] ? state.blocks[0].id : null;
                        setDirty(false);
                        renderAll();
                        showToast(data.message || '已恢复默认主页布局', 'ok');
                    } else {
                        showToast((data && data.message) || '恢复失败', 'err');
                    }
                }).catch(function () {
                    showToast('网络异常，恢复失败', 'err');
                }).finally(function () {
                    resetBtn.disabled = false;
                });
            });
        }

        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                saveLayout();
            }
        });

        window.addEventListener('beforeunload', function (e) {
            if (state.dirty) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        renderAll();
    }

    /* =========================================================================
     * 2. 站点视觉设置交互（panels/settings.php：随机缩略图画廊 / 单图上传 / 版权占位符）
     * ========================================================================= */
    function initSettingsEnhancements() {
        var cfg = window.WiSettingsConfig;
        if (!cfg) {
            return;
        }

        var galleryRoot = document.getElementById('wsbRandomThumbsGallery');
        if (galleryRoot) {
            var hiddenInput = document.getElementById('wsbRandomThumbsJson');
            var gridEl = document.getElementById('wsbRandomThumbsGrid');
            var uploadBtn = document.getElementById('wsbRandomThumbsUploadBtn');
            var fileInput = document.getElementById('wsbRandomThumbsFile');
            var urlInput = document.getElementById('wsbRandomThumbsUrlInput');
            var addUrlBtn = document.getElementById('wsbRandomThumbsAddUrlBtn');
            var clearBtn = document.getElementById('wsbRandomThumbsClearBtn');

            var thumbs = [];
            try {
                var parsed = JSON.parse((hiddenInput && hiddenInput.value) || '[]');
                if (Array.isArray(parsed)) {
                    thumbs = parsed;
                }
            } catch (err) {
                thumbs = [];
            }

            function syncAndRenderGallery() {
                if (hiddenInput) {
                    hiddenInput.value = JSON.stringify(thumbs);
                }
                if (!gridEl) {
                    return;
                }
                if (thumbs.length === 0) {
                    gridEl.innerHTML = '<div class="wsb-gallery-empty">暂未设置随机缩略图（将使用主题默认封面图）。建议上传 5~10 张统一风格配图。</div>';
                    return;
                }
                gridEl.innerHTML = thumbs.map(function (url, idx) {
                    return '<div class="wsb-gallery-item">'
                        + '<img src="' + escHtml(url) + '" alt="随机缩略图 ' + (idx + 1) + '" loading="lazy">'
                        + '<div class="wsb-gallery-item-actions">'
                        + '<button type="button" class="wsb-gallery-del" data-del-thumb="' + idx + '" title="移除">×</button>'
                        + '</div>'
                        + '</div>';
                }).join('');
            }

            if (gridEl) {
                gridEl.addEventListener('click', function (e) {
                    var del = e.target.closest('[data-del-thumb]');
                    if (!del) {
                        return;
                    }
                    var idx = parseInt(del.getAttribute('data-del-thumb'), 10);
                    if (idx >= 0 && idx < thumbs.length) {
                        thumbs.splice(idx, 1);
                        syncAndRenderGallery();
                    }
                });
            }

            if (uploadBtn && fileInput) {
                uploadBtn.addEventListener('click', function () {
                    fileInput.click();
                });
                fileInput.addEventListener('change', function () {
                    var files = Array.prototype.slice.call(fileInput.files || []);
                    fileInput.value = '';
                    if (files.length === 0) {
                        return;
                    }
                    uploadBtn.disabled = true;
                    var done = 0;
                    var added = 0;
                    var seq = Promise.resolve();
                    files.forEach(function (file) {
                        seq = seq.then(function () {
                            showToast('正在上传 (' + (done + 1) + '/' + files.length + ')…', 'info');
                            return uploadSingleImage(cfg.uploadUrl, file).then(function (res) {
                                done++;
                                if (res && res.ok && res.url && thumbs.indexOf(res.url) === -1 && thumbs.length < 60) {
                                    thumbs.push(res.url);
                                    added++;
                                    syncAndRenderGallery();
                                } else if (res && !res.ok) {
                                    showToast(res.message || '部分图片上传失败', 'err');
                                }
                            });
                        });
                    });
                    seq.finally(function () {
                        uploadBtn.disabled = false;
                        if (added > 0) {
                            showToast('成功上传 ' + added + ' 张图片，记得点击下方「保存设置」生效', 'ok');
                        }
                    });
                });
            }

            if (addUrlBtn && urlInput) {
                addUrlBtn.addEventListener('click', function () {
                    var u = (urlInput.value || '').trim();
                    if (!u) {
                        return;
                    }
                    if (!/^(https?:\/\/|\/)/i.test(u)) {
                        showToast('请输入以 https://、http:// 或 / 开头的图片地址', 'err');
                        return;
                    }
                    if (thumbs.indexOf(u) === -1 && thumbs.length < 60) {
                        thumbs.push(u);
                        syncAndRenderGallery();
                    }
                    urlInput.value = '';
                });
            }

            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    if (thumbs.length === 0) {
                        return;
                    }
                    if (!window.confirm('确认清空全部随机缩略图？')) {
                        return;
                    }
                    thumbs = [];
                    syncAndRenderGallery();
                });
            }

            syncAndRenderGallery();
        }

        var logoUploadBtn = document.getElementById('wsbVideoLogoUploadBtn');
        var logoFileInput = document.getElementById('wsbVideoLogoFile');
        var logoInput = document.getElementById('wsbVideoLogoInput');
        var logoClearBtn = document.getElementById('wsbVideoLogoClearBtn');
        var logoPreview = document.getElementById('wsbVideoLogoPreview');

        function syncLogoPreview() {
            if (!logoPreview || !logoInput) {
                return;
            }
            var val = (logoInput.value || '').trim();
            var img = logoPreview.querySelector('img');
            if (val) {
                if (img) img.src = val;
                logoPreview.hidden = false;
            } else {
                logoPreview.hidden = true;
            }
        }

        if (logoInput) {
            logoInput.addEventListener('input', syncLogoPreview);
        }
        if (logoClearBtn && logoInput) {
            logoClearBtn.addEventListener('click', function () {
                logoInput.value = '';
                syncLogoPreview();
            });
        }
        if (logoUploadBtn && logoFileInput && logoInput) {
            logoUploadBtn.addEventListener('click', function () {
                logoFileInput.click();
            });
            logoFileInput.addEventListener('change', function () {
                var file = logoFileInput.files && logoFileInput.files[0];
                logoFileInput.value = '';
                if (!file) {
                    return;
                }
                logoUploadBtn.disabled = true;
                showToast('正在上传 Logo…', 'info');
                uploadSingleImage(cfg.uploadUrl, file).then(function (res) {
                    if (res && res.ok && res.url) {
                        logoInput.value = res.url;
                        syncLogoPreview();
                        showToast('Logo 上传成功', 'ok');
                    } else {
                        showToast((res && res.message) || '上传失败', 'err');
                    }
                }).catch(function () {
                    showToast('网络异常，上传失败', 'err');
                }).finally(function () {
                    logoUploadBtn.disabled = false;
                });
            });
        }

        var copyrightTa = document.getElementById('wsbCopyrightText');
        if (copyrightTa) {
            document.querySelectorAll('[data-insert-token]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var token = btn.getAttribute('data-insert-token') || '';
                    var start = copyrightTa.selectionStart || 0;
                    var end = copyrightTa.selectionEnd || 0;
                    var val = copyrightTa.value;
                    copyrightTa.value = val.slice(0, start) + token + val.slice(end);
                    copyrightTa.focus();
                    copyrightTa.selectionStart = copyrightTa.selectionEnd = start + token.length;
                });
            });
        }

        document.querySelectorAll('.wsb-switch input[type="checkbox"]').forEach(function (box) {
            var stateEl = box.parentNode && box.parentNode.querySelector('.wsb-switch-state');
            if (!stateEl) {
                return;
            }
            var syncText = function () {
                stateEl.textContent = box.checked ? '启用' : '禁用';
            };
            box.addEventListener('change', syncText);
            syncText();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initHomepageStudio();
            initSettingsEnhancements();
        });
    } else {
        initHomepageStudio();
        initSettingsEnhancements();
    }
})();
