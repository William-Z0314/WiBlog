<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

if (is_file(dirname(__DIR__) . '/Plugin.php')) {
    require_once dirname(__DIR__) . '/Plugin.php';
}
if (!class_exists('\\TypechoPlugin\\WiShop\\Db') && is_file(dirname(__DIR__) . '/Db.php')) {
    require_once dirname(__DIR__) . '/Db.php';
}

use TypechoPlugin\WiShop\Db;

Db::bootstrap();
Db::ensureTables();

$validGroups = [
    'basic'         => '商城基本设置',
    'vip'           => 'VIP 会员配置',
    'aff'           => '网站推广设置',
    'gateway'       => '支付接口配置',
    'post_defaults' => '默认发布字段',
];

$activeGroup = strtolower(trim((string) $request->get('tab', 'basic')));
if (!array_key_exists($activeGroup, $validGroups)) {
    $activeGroup = 'basic';
}

$s = Db::settings(true);
$baseUrl = \Utils\Helper::url('WiShop/panels/settings.php');
$saveActionUrl = $security->getIndex('/action/wishop?do=admin-settings-save');
$siteRoot = rtrim((string) $options->siteUrl, '/');

$wsSwitch = static function (string $name, bool $checked, string $label = '', string $extraAttr = ''): string {
    return '<label class="ws-switch">'
        . '<input type="hidden" name="' . wishop_h($name) . '" value="0">'
        . '<input type="checkbox" name="' . wishop_h($name) . '" value="1"'
        . ($checked ? ' checked' : '')
        . ($extraAttr !== '' ? ' ' . $extraAttr : '') . '>'
        . '<span class="ws-switch-track"></span>'
        . '<span class="ws-switch-text">' . wishop_h($label !== '' ? $label : ($checked ? '已启用' : '已关闭')) . '</span>'
        . '</label>';
};

$wsCallbackBox = static function (string $label, string $url): string {
    return '<div class="ws-cb-box">'
        . '<span class="ws-badge">' . wishop_h($label) . '</span>'
        . '<code>' . wishop_h($url) . '</code>'
        . '<button type="button" class="ws-btn ws-btn-xs" data-ws-copy data-ws-copy-text="' . wishop_h($url) . '">复制</button>'
        . '</div>';
};

include __DIR__ . '/_top.php';
?>

<div class="ws-settings-shell">
    <header class="ws-settings-header">
        <div>
            <h3>WiShop 商城设置中心</h3>
        </div>
        <div class="ws-head-actions">
            <a class="ws-btn ws-btn-s" href="<?php echo wishop_h(\Utils\Helper::url('WiShop/panels/cleanup.php')); ?>">导入 / 导出脱敏配置</a>
            <button type="submit" form="wsSettingsForm" class="ws-btn ws-btn-primary ws-btn-s">保存当前分组设置</button>
        </div>
    </header>

    <div class="ws-settings-body">
        <aside class="ws-settings-sidebar" aria-label="商城设置子分组">
            <nav class="ws-settings-nav">
                <?php foreach ($validGroups as $gKey => $gLabel): ?>
                    <a href="<?php echo wishop_h(wishop_build_url($baseUrl, ['tab' => $gKey])); ?>"
                       class="<?php echo $activeGroup === $gKey ? 'is-active' : ''; ?>">
                        <span><?php echo wishop_h($gLabel); ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="ws-alert" style="margin:0;font-size:11.5px;">
                保存任意设置后将自动刷新 APCu、<code>/dev/shm</code> 商城缓存并联动清理页面缓存。
            </div>
        </aside>

        <section class="ws-settings-main">
            <form id="wsSettingsForm" method="post" action="<?php echo wishop_h($saveActionUrl); ?>" data-ws-ajax-form data-ws-reload="0">
                <input type="hidden" name="group" value="<?php echo wishop_h($activeGroup); ?>">

                <?php if ($activeGroup === 'basic'): ?>
                    <div class="ws-panel-head">
                        <h4>商城基本设置</h4>
                        <p>配置全站商城运行模式、站内币汇率与套餐、每日签到、订单有效期及核心功能开关。</p>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">商城模式配置</div>
                        <div class="ws-ctrl">
                            <div class="ws-radios">
                                <label><input type="radio" name="shop_mode" data-ws-ctrl="shop_mode" value="all"<?php echo $s['shop_mode'] === 'all' ? ' checked' : ''; ?>> 全能商城模式（含游客免登录购）</label>
                                <label><input type="radio" name="shop_mode" data-ws-ctrl="shop_mode" value="user_mod"<?php echo $s['shop_mode'] === 'user_mod' ? ' checked' : ''; ?>> 用户模式（仅登录用户可购买）</label>
                                <label><input type="radio" name="shop_mode" data-ws-ctrl="shop_mode" value="close"<?php echo $s['shop_mode'] === 'close' ? ' checked' : ''; ?>> 关闭商城（纯内容博客模式）</label>
                            </div>
                            <p class="ws-desc">关闭后自动隐藏前台商城 UI、短代码与路由，全站零侵入。</p>
                        </div>
                    </div>

                    <div class="ws-field" data-ws-dep="shop_mode!=close">
                        <div class="ws-label">免费资源下载无需登录</div>
                        <div class="ws-ctrl">
                            <?php echo $wsSwitch('shop_free_nologin_down', !empty($s['shop_free_nologin_down']), '售价为 0 且不限普通用户的资源允许游客直接获取'); ?>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">文章订单有效期（天）</div>
                        <div class="ws-ctrl">
                            <input type="number" name="shop_post_pay_expire_day" min="0" max="36500" style="max-width:220px;" value="<?php echo (int) $s['shop_post_pay_expire_day']; ?>">
                            <p class="ws-desc">填写 <code>0</code> 表示购买后永久有效；填写正整数 N 表示自购买起 N 天内有效。</p>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">站内币名称 / 汇率 / 图标</div>
                        <div class="ws-ctrl ws-grid-3">
                            <div>
                                <label class="ws-sublabel">站内币名称</label>
                                <input type="text" name="shop_coin_name" maxlength="20" value="<?php echo wishop_h($s['shop_coin_name']); ?>" placeholder="金币">
                            </div>
                            <div>
                                <label class="ws-sublabel">充值比例（1元RMB = N币）</label>
                                <input type="number" name="shop_coin_rate" min="1" max="10000" value="<?php echo (int) $s['shop_coin_rate']; ?>">
                            </div>
                            <div>
                                <label class="ws-sublabel">内置 SVG 图标标识</label>
                                <select name="shop_coin_icon">
                                    <?php foreach (['coins' => 'coins (金币堆)', 'gem' => 'gem (宝石)', 'wallet' => 'wallet (钱包)', 'star' => 'star (积分星)', 'bolt' => 'bolt (能量)', 'crown' => 'crown (皇冠)'] as $ik => $il): ?>
                                        <option value="<?php echo wishop_h($ik); ?>"<?php echo $s['shop_coin_icon'] === $ik ? ' selected' : ''; ?>><?php echo wishop_h($il); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">单次充值数量范围</div>
                        <div class="ws-ctrl ws-grid-2">
                            <div>
                                <label class="ws-sublabel">最小充值数量（站内币）</label>
                                <input type="number" name="shop_coin_pay_min" min="1" value="<?php echo (int) $s['shop_coin_pay_min']; ?>">
                            </div>
                            <div>
                                <label class="ws-sublabel">最大充值数量（站内币）</label>
                                <input type="number" name="shop_coin_pay_max" min="1" value="<?php echo (int) $s['shop_coin_pay_max']; ?>">
                            </div>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">站内币充值快捷套餐</div>
                        <div class="ws-ctrl">
                            <input type="text" name="shop_coin_packages" value="<?php echo wishop_h($s['shop_coin_packages']); ?>" placeholder="1,10,50,100,300,500,1000,5000">
                            <p class="ws-desc">英文逗号分隔正整数，用于前台用户中心余额充值快捷金额按钮。</p>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">站内币充值说明</div>
                        <div class="ws-ctrl">
                            <textarea name="shop_coin_pay_desc" rows="4"><?php echo wishop_h($s['shop_coin_pay_desc']); ?></textarea>
                            <p class="ws-desc">每行一条，展示于余额充值页底部有序说明列表。</p>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">每日签到功能</div>
                        <div class="ws-ctrl">
                            <?php echo $wsSwitch('shop_checkin_enabled', !empty($s['shop_checkin_enabled']), '启用用户中心余额页与顶栏下拉卡签到领币', 'data-ws-ctrl="shop_checkin_enabled"'); ?>
                        </div>
                    </div>

                    <div class="ws-field" data-ws-dep="shop_checkin_enabled=1">
                        <div class="ws-label">每日签到赠送数量</div>
                        <div class="ws-ctrl">
                            <input type="number" name="shop_checkin_coin" step="0.1" min="0" style="max-width:220px;" value="<?php echo wishop_h($s['shop_checkin_coin']); ?>">
                            <p class="ws-desc">单位：<?php echo wishop_h($s['shop_coin_name']); ?>（支持 1~2 位小数，例如 <code>0.5</code>）。</p>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">自定义全站订单名称</div>
                        <div class="ws-ctrl">
                            <input type="text" name="shop_order_title" maxlength="32" style="max-width:340px;" value="<?php echo wishop_h($s['shop_order_title']); ?>">
                            <p class="ws-desc">提交给第三方支付平台显示的商品标题，建议不超过 8 个汉字避免风控。</p>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">前台模块与安全开关</div>
                        <div class="ws-ctrl ws-grid-2">
                            <div><?php echo $wsSwitch('shop_vip_price_page', !empty($s['shop_vip_price_page']), '启用独立 VIP 介绍页 (/vip-prices)'); ?></div>
                            <div><?php echo $wsSwitch('shop_tickets_enabled', !empty($s['shop_tickets_enabled']), '启用用户中心售后工单 Tab'); ?></div>
                            <div><?php echo $wsSwitch('shop_tougao_enabled', !empty($s['shop_tougao_enabled']), '启用用户中心我的投稿 Tab'); ?></div>
                            <div><?php echo $wsSwitch('shop_down_real_basename', !empty($s['shop_down_real_basename']), '代理下载保留原文件名（关闭则哈希混淆）'); ?></div>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">注册邀请码限制</div>
                        <div class="ws-ctrl">
                            <?php echo $wsSwitch('shop_invite_register_only', !empty($s['shop_invite_register_only']), '仅允许携带有效注册邀请码 (CDK 类型 3) 的用户注册', 'data-ws-ctrl="shop_invite_register_only"'); ?>
                        </div>
                    </div>

                    <div class="ws-field" data-ws-dep="shop_invite_register_only=1">
                        <div class="ws-label">邀请码购买引导外链</div>
                        <div class="ws-ctrl">
                            <input type="url" name="shop_invite_buy_url" value="<?php echo wishop_h($s['shop_invite_buy_url']); ?>" placeholder="https://...">
                        </div>
                    </div>

                <?php elseif ($activeGroup === 'vip'): ?>
                    <div class="ws-panel-head">
                        <h4>VIP 会员配置</h4>
                        <p>系统内置三级权限模型：普通用户 (<code>no</code>)、VIP 会员 (<code>vip</code>)、永久会员 (<code>boosvip</code>)。套餐天数为 <code>9999</code> 时自动归属永久会员。</p>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">仅限在线支付开通 VIP</div>
                        <div class="ws-ctrl">
                            <?php echo $wsSwitch('shop_vip_online_only', !empty($s['shop_vip_online_only']), '开启后禁止使用站内币余额支付开通或续费 VIP'); ?>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">会员组权限配置（3 级）</div>
                        <div class="ws-ctrl">
                            <?php $groups = is_array($s['shop_vip_groups'] ?? null) ? $s['shop_vip_groups'] : []; ?>
                            <div class="ws-inner-tabs" data-ws-tabs>
                                <div class="ws-inner-tab-bar">
                                    <button type="button" class="ws-inner-tab-btn is-active" data-ws-tab-btn="no">普通用户 (no)</button>
                                    <button type="button" class="ws-inner-tab-btn" data-ws-tab-btn="vip">VIP 会员 (vip)</button>
                                    <button type="button" class="ws-inner-tab-btn" data-ws-tab-btn="boosvip">永久会员 (boosvip)</button>
                                </div>
                                <?php foreach (['no' => '普通用户', 'vip' => 'VIP 会员', 'boosvip' => '永久会员'] as $gk => $gTitle): ?>
                                    <?php $gv = is_array($groups[$gk] ?? null) ? $groups[$gk] : ['name' => $gTitle, 'down_limit' => 5, 'desc' => '']; ?>
                                    <div class="ws-inner-tab-pane" data-ws-tab-pane="<?php echo wishop_h($gk); ?>"<?php echo $gk !== 'no' ? ' hidden' : ''; ?>>
                                        <div class="ws-grid-2" style="margin-bottom:10px;">
                                            <div>
                                                <label class="ws-sublabel">等级显示名称</label>
                                                <input type="text" name="shop_vip_groups[<?php echo wishop_h($gk); ?>][name]" value="<?php echo wishop_h($gv['name'] ?? $gTitle); ?>">
                                            </div>
                                            <div>
                                                <label class="ws-sublabel">每日免费资源下载上限（篇/天）</label>
                                                <input type="number" name="shop_vip_groups[<?php echo wishop_h($gk); ?>][down_limit]" min="0" max="99999" value="<?php echo (int) ($gv['down_limit'] ?? 5); ?>">
                                            </div>
                                        </div>
                                        <div>
                                            <label class="ws-sublabel">会员特权介绍（每行一条）</label>
                                            <textarea name="shop_vip_groups[<?php echo wishop_h($gk); ?>][desc]" rows="4"><?php echo wishop_h($gv['desc'] ?? ''); ?></textarea>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">VIP 开通套餐配置</div>
                        <div class="ws-ctrl" data-ws-repeater="shop_vip_packages">
                            <div class="ws-repeater-list">
                                <?php foreach ((is_array($s['shop_vip_packages'] ?? null) ? $s['shop_vip_packages'] : []) as $idx => $pkg): ?>
                                    <div class="ws-repeater-item">
                                        <div class="ws-repeater-fields">
                                            <div>
                                                <label class="ws-sublabel">套餐名称</label>
                                                <input type="text" data-ws-field="title" name="shop_vip_packages[<?php echo (int) $idx; ?>][title]" value="<?php echo wishop_h($pkg['title'] ?? ''); ?>" placeholder="包月会员">
                                            </div>
                                            <div>
                                                <label class="ws-sublabel">开通天数（9999=永久）</label>
                                                <input type="number" data-ws-field="day_num" name="shop_vip_packages[<?php echo (int) $idx; ?>][day_num]" min="1" max="9999" value="<?php echo (int) ($pkg['day_num'] ?? 30); ?>">
                                            </div>
                                            <div>
                                                <label class="ws-sublabel">站内币价格（<?php echo wishop_h($s['shop_coin_name']); ?>）</label>
                                                <input type="number" step="0.01" min="0.01" data-ws-field="coin_price" name="shop_vip_packages[<?php echo (int) $idx; ?>][coin_price]" value="<?php echo wishop_h($pkg['coin_price'] ?? 10); ?>">
                                            </div>
                                        </div>
                                        <div class="ws-repeater-ops">
                                            <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="up">↑</button>
                                            <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="down">↓</button>
                                            <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="ws-btn ws-btn-s" data-ws-repeater-add>+ 添加 VIP 套餐</button>
                            <template data-ws-repeater-tpl>
                                <div class="ws-repeater-item">
                                    <div class="ws-repeater-fields">
                                        <div><label class="ws-sublabel">套餐名称</label><input type="text" data-ws-field="title" value="" placeholder="季度会员"></div>
                                        <div><label class="ws-sublabel">开通天数（9999=永久）</label><input type="number" data-ws-field="day_num" min="1" max="9999" value="90"></div>
                                        <div><label class="ws-sublabel">站内币价格</label><input type="number" step="0.01" min="0.01" data-ws-field="coin_price" value="600"></div>
                                    </div>
                                    <div class="ws-repeater-ops">
                                        <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="up">↑</button>
                                        <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="down">↓</button>
                                        <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">会员开通协议说明</div>
                        <div class="ws-ctrl" data-ws-repeater="shop_vip_agreement">
                            <input type="hidden" name="shop_vip_agreement[_empty]" value="">
                            <div class="ws-repeater-list">
                                <?php foreach ((is_array($s['shop_vip_agreement'] ?? null) ? $s['shop_vip_agreement'] : []) as $idx => $line): ?>
                                    <?php $txt = is_array($line) ? (string) ($line['content'] ?? '') : (string) $line; ?>
                                    <div class="ws-repeater-item">
                                        <div class="ws-repeater-fields is-col-1">
                                            <input type="text" data-ws-field="content" name="shop_vip_agreement[<?php echo (int) $idx; ?>][content]" value="<?php echo wishop_h($txt); ?>">
                                        </div>
                                        <div class="ws-repeater-ops" style="flex-direction:row;">
                                            <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="up">↑</button>
                                            <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="down">↓</button>
                                            <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="ws-btn ws-btn-s" data-ws-repeater-add>+ 添加协议条款</button>
                            <template data-ws-repeater-tpl>
                                <div class="ws-repeater-item">
                                    <div class="ws-repeater-fields is-col-1">
                                        <input type="text" data-ws-field="content" value="" placeholder="输入单条会员开通协议文案">
                                    </div>
                                    <div class="ws-repeater-ops" style="flex-direction:row;">
                                        <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="up">↑</button>
                                        <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="down">↓</button>
                                        <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                <?php elseif ($activeGroup === 'aff'): ?>
                    <div class="ws-panel-head">
                        <h4>网站推广设置</h4>
                        <p>配置投稿作者分佣、会员下级邀请返佣、推广链接加密以及前台提现阈值与说明。</p>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">投稿作者佣金奖励</div>
                        <div class="ws-ctrl">
                            <?php echo $wsSwitch('shop_author_aff_enabled', !empty($s['shop_author_aff_enabled']), '文章被他人购买时自动按比例向作者结算分佣（含余额支付）', 'data-ws-ctrl="shop_author_aff_enabled"'); ?>
                        </div>
                    </div>

                    <div class="ws-field" data-ws-dep="shop_author_aff_enabled=1">
                        <div class="ws-label">投稿作者佣金比例</div>
                        <div class="ws-ctrl">
                            <input type="number" name="shop_author_aff_ratio" step="0.01" min="0" max="0.99" style="max-width:220px;" value="<?php echo wishop_h($s['shop_author_aff_ratio']); ?>">
                            <p class="ws-desc">范围 <code>0 ~ 0.99</code>，如 <code>0.8</code> 表示作者获得实付金额 80% 分成（填 0 关闭）。</p>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">会员推广奖励系统</div>
                        <div class="ws-ctrl">
                            <?php echo $wsSwitch('shop_aff_enabled', !empty($s['shop_aff_enabled']), '开启后用户中心显示「我的推广」并记录下级在线支付返佣', 'data-ws-ctrl="shop_aff_enabled"'); ?>
                        </div>
                    </div>

                    <div class="ws-field" data-ws-dep="shop_aff_enabled=1">
                        <div class="ws-label">推广链接加密 ID</div>
                        <div class="ws-ctrl">
                            <?php echo $wsSwitch('shop_aff_encrypt_uid', !empty($s['shop_aff_encrypt_uid']), '使用 AES-128-CBC 加密 ?aff= 参数（向下兼容明文数字 UID）'); ?>
                        </div>
                    </div>

                    <div class="ws-field" data-ws-dep="shop_aff_enabled=1">
                        <div class="ws-label">会员推广佣金比例</div>
                        <div class="ws-ctrl">
                            <input type="number" name="shop_aff_ratio" step="0.01" min="0" max="0.99" style="max-width:220px;" value="<?php echo wishop_h($s['shop_aff_ratio']); ?>">
                            <p class="ws-desc">仅针对在线支付成功订单（自动排除后台充值/卡密/余额支付）计算返佣。</p>
                        </div>
                    </div>

                    <div class="ws-field" data-ws-dep="shop_aff_enabled=1">
                        <div class="ws-label">最低提现金额限制（元）</div>
                        <div class="ws-ctrl">
                            <input type="number" name="shop_aff_min_withdraw" step="0.01" min="0.01" style="max-width:220px;" value="<?php echo wishop_h($s['shop_aff_min_withdraw']); ?>">
                            <p class="ws-desc">用户可提现总额达到此阈值方可一键提交提现申请。</p>
                        </div>
                    </div>

                    <div class="ws-field" data-ws-dep="shop_aff_enabled=1">
                        <div class="ws-label">提现说明文案</div>
                        <div class="ws-ctrl" data-ws-repeater="shop_aff_withdraw_desc">
                            <input type="hidden" name="shop_aff_withdraw_desc[_empty]" value="">
                            <div class="ws-repeater-list">
                                <?php foreach ((is_array($s['shop_aff_withdraw_desc'] ?? null) ? $s['shop_aff_withdraw_desc'] : []) as $idx => $line): ?>
                                    <?php $txt = is_array($line) ? (string) ($line['content'] ?? '') : (string) $line; ?>
                                    <div class="ws-repeater-item">
                                        <div class="ws-repeater-fields is-col-1">
                                            <input type="text" data-ws-field="content" name="shop_aff_withdraw_desc[<?php echo (int) $idx; ?>][content]" value="<?php echo wishop_h($txt); ?>">
                                        </div>
                                        <div class="ws-repeater-ops" style="flex-direction:row;">
                                            <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="up">↑</button>
                                            <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="down">↓</button>
                                            <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="ws-btn ws-btn-s" data-ws-repeater-add>+ 添加提现说明</button>
                            <template data-ws-repeater-tpl>
                                <div class="ws-repeater-item">
                                    <div class="ws-repeater-fields is-col-1">
                                        <input type="text" data-ws-field="content" value="" placeholder="输入提现规则说明">
                                    </div>
                                    <div class="ws-repeater-ops" style="flex-direction:row;">
                                        <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="up">↑</button>
                                        <button type="button" class="ws-btn ws-btn-xs" data-ws-repeater-op="down">↓</button>
                                        <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                <?php elseif ($activeGroup === 'gateway'): ?>
                    <div class="ws-panel-head">
                        <h4>支付接口配置（11 大通道）</h4>
                        <p>按需开启支付通道；站内币余额与卡密 CDK 无需外部接口即可闭环交易。开启外部网关后展示配置项与回调 URL。</p>
                    </div>

                    <div class="ws-gw-list">
                        <!-- 1. 站内币余额 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">站内币余额支付 <code>pay_type=99</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_site_coin_pay', !empty($s['is_site_coin_pay']), '启用余额支付', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <p class="ws-desc" style="margin:0;">文章购买与 VIP 开通（未开启“仅限在线支付开 VIP”时）可使用账户站内币余额事务行锁实时扣款。</p>
                            </div>
                        </div>

                        <!-- 2. 卡密 CDK -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">卡密 CDK 兑换 <code>pay_type=88</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_site_cdk_pay', !empty($s['is_site_cdk_pay']), '启用卡密兑换', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <div class="ws-ctrl">
                                    <label class="ws-sublabel">第三方发卡平台购买链接（选填）</label>
                                    <input type="url" name="site_cdk_pay_link" value="<?php echo wishop_h($s['site_cdk_pay_link']); ?>" placeholder="https://...">
                                    <p class="ws-desc">展示在用户中心余额/VIP 兑换表单旁的“购买卡密”按钮链接。</p>
                                </div>
                            </div>
                        </div>

                        <!-- 3. 支付宝官方 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">支付宝官方 <code>pay_type=1</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_alipay', !empty($s['is_alipay']), '启用支付宝官方', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <?php echo $wsCallbackBox('异步通知 Notify', $siteRoot . '/pay/callback/alipay/notify'); ?>
                                <?php echo $wsCallbackBox('同步跳转 Return', $siteRoot . '/pay/callback/alipay/return'); ?>
                                <div class="ws-ctrl ws-grid-3" style="margin-bottom:10px;">
                                    <div>
                                        <label class="ws-sublabel">应用 APPID</label>
                                        <input type="text" name="alipay_appid" value="<?php echo wishop_h($s['alipay_appid']); ?>">
                                    </div>
                                    <div>
                                        <label class="ws-sublabel">接口模式</label>
                                        <select name="alipay_api_type">
                                            <option value="web"<?php echo $s['alipay_api_type'] === 'web' ? ' selected' : ''; ?>>电脑网站支付 (web)</option>
                                            <option value="qr"<?php echo $s['alipay_api_type'] === 'qr' ? ' selected' : ''; ?>>当面付扫码 (qr)</option>
                                        </select>
                                    </div>
                                    <div style="padding-top:18px;">
                                        <?php echo $wsSwitch('alipay_is_mobile', !empty($s['alipay_is_mobile']), '开启手机网站 H5 支付'); ?>
                                    </div>
                                </div>
                                <div class="ws-ctrl ws-grid-2">
                                    <div>
                                        <label class="ws-sublabel">应用私钥 (RSA2 Private Key)</label>
                                        <textarea name="alipay_private_key" rows="3" class="ws-mono"><?php echo wishop_h($s['alipay_private_key']); ?></textarea>
                                    </div>
                                    <div>
                                        <label class="ws-sublabel">支付宝公钥 (RSA2 Public Key)</label>
                                        <textarea name="alipay_public_key" rows="3" class="ws-mono"><?php echo wishop_h($s['alipay_public_key']); ?></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 4. 微信官方 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">微信官方支付 <code>pay_type=2</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_weixinpay', !empty($s['is_weixinpay']), '启用微信官方', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <?php echo $wsCallbackBox('异步通知 Notify', $siteRoot . '/pay/callback/weixinpay/notify'); ?>
                                <div class="ws-ctrl ws-grid-2" style="margin-bottom:10px;">
                                    <div><label class="ws-sublabel">商户号 (mch_id)</label><input type="text" name="wechat_mch_id" value="<?php echo wishop_h($s['wechat_mch_id']); ?>"></div>
                                    <div><label class="ws-sublabel">应用 APPID</label><input type="text" name="wechat_appid" value="<?php echo wishop_h($s['wechat_appid']); ?>"></div>
                                    <div><label class="ws-sublabel">API 密钥 (key)</label><input type="password" name="wechat_api_key" value="<?php echo wishop_h($s['wechat_api_key']); ?>" autocomplete="new-password"></div>
                                    <div style="padding-top:20px;"><?php echo $wsSwitch('wechat_is_mobile', !empty($s['wechat_is_mobile']), '开启移动端 H5 支付'); ?></div>
                                </div>
                            </div>
                        </div>

                        <!-- 5. 虎皮椒微信 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">虎皮椒 · 微信 <code>pay_type=12</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_hupijiao_weixin', !empty($s['is_hupijiao_weixin']), '启用虎皮椒微信', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <?php echo $wsCallbackBox('异步通知 Notify', $siteRoot . '/pay/callback/hpjpay/notify_wx'); ?>
                                <div class="ws-ctrl ws-grid-3">
                                    <div><label class="ws-sublabel">AppID</label><input type="text" name="hpj_wx_appid" value="<?php echo wishop_h($s['hpj_wx_appid']); ?>"></div>
                                    <div><label class="ws-sublabel">AppSecret</label><input type="password" name="hpj_wx_secret" value="<?php echo wishop_h($s['hpj_wx_secret']); ?>" autocomplete="new-password"></div>
                                    <div><label class="ws-sublabel">网关 API 地址</label><input type="url" name="hpj_wx_api_url" value="<?php echo wishop_h($s['hpj_wx_api_url']); ?>" placeholder="https://api.xunhupay.com/payment/do.html"></div>
                                </div>
                            </div>
                        </div>

                        <!-- 6. 虎皮椒支付宝 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">虎皮椒 · 支付宝 <code>pay_type=11</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_hupijiao_alipay', !empty($s['is_hupijiao_alipay']), '启用虎皮椒支付宝', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <?php echo $wsCallbackBox('异步通知 Notify', $siteRoot . '/pay/callback/hpjpay/notify_ali'); ?>
                                <div class="ws-ctrl ws-grid-3">
                                    <div><label class="ws-sublabel">AppID</label><input type="text" name="hpj_ali_appid" value="<?php echo wishop_h($s['hpj_ali_appid']); ?>"></div>
                                    <div><label class="ws-sublabel">AppSecret</label><input type="password" name="hpj_ali_secret" value="<?php echo wishop_h($s['hpj_ali_secret']); ?>" autocomplete="new-password"></div>
                                    <div><label class="ws-sublabel">网关 API 地址</label><input type="url" name="hpj_ali_api_url" value="<?php echo wishop_h($s['hpj_ali_api_url']); ?>" placeholder="https://api.xunhupay.com/payment/do.html"></div>
                                </div>
                            </div>
                        </div>

                        <!-- 7. 迅虎微信 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">迅虎支付 · 微信 <code>pay_type=22</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_xunhupay_weixin', !empty($s['is_xunhupay_weixin']), '启用迅虎微信', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <?php echo $wsCallbackBox('异步通知 Notify', $siteRoot . '/pay/callback/xhpay/notify_wx'); ?>
                                <div class="ws-ctrl ws-grid-3">
                                    <div><label class="ws-sublabel">商户号 (mchid)</label><input type="text" name="xh_wx_mchid" value="<?php echo wishop_h($s['xh_wx_mchid']); ?>"></div>
                                    <div><label class="ws-sublabel">私钥 (private_key)</label><input type="password" name="xh_wx_key" value="<?php echo wishop_h($s['xh_wx_key']); ?>" autocomplete="new-password"></div>
                                    <div><label class="ws-sublabel">网关地址 (url_do)</label><input type="url" name="xh_wx_api_url" value="<?php echo wishop_h($s['xh_wx_api_url']); ?>"></div>
                                </div>
                            </div>
                        </div>

                        <!-- 8. 迅虎支付宝 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">迅虎支付 · 支付宝 <code>pay_type=21</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_xunhupay_alipay', !empty($s['is_xunhupay_alipay']), '启用迅虎支付宝', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <?php echo $wsCallbackBox('异步通知 Notify', $siteRoot . '/pay/callback/xhpay/notify_ali'); ?>
                                <div class="ws-ctrl ws-grid-3">
                                    <div><label class="ws-sublabel">商户号 (mchid)</label><input type="text" name="xh_ali_mchid" value="<?php echo wishop_h($s['xh_ali_mchid']); ?>"></div>
                                    <div><label class="ws-sublabel">私钥 (private_key)</label><input type="password" name="xh_ali_key" value="<?php echo wishop_h($s['xh_ali_key']); ?>" autocomplete="new-password"></div>
                                    <div><label class="ws-sublabel">网关地址 (url_do)</label><input type="url" name="xh_ali_api_url" value="<?php echo wishop_h($s['xh_ali_api_url']); ?>"></div>
                                </div>
                            </div>
                        </div>

                        <!-- 9. 易支付支付宝 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">易支付 · 支付宝 <code>pay_type=41</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_epay_alipay', !empty($s['is_epay_alipay']), '启用易支付支付宝', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <?php echo $wsCallbackBox('异步通知 Notify', $siteRoot . '/pay/callback/epay/notify_ali'); ?>
                                <?php echo $wsCallbackBox('同步跳转 Return', $siteRoot . '/pay/callback/epay/return'); ?>
                                <div class="ws-ctrl ws-grid-3">
                                    <div><label class="ws-sublabel">商户 ID (pid)</label><input type="text" name="epay_ali_pid" value="<?php echo wishop_h($s['epay_ali_pid']); ?>"></div>
                                    <div><label class="ws-sublabel">商户密钥 (key)</label><input type="password" name="epay_ali_key" value="<?php echo wishop_h($s['epay_ali_key']); ?>" autocomplete="new-password"></div>
                                    <div><label class="ws-sublabel">易支付接口地址 (apiurl)</label><input type="url" name="epay_ali_apiurl" value="<?php echo wishop_h($s['epay_ali_apiurl']); ?>" placeholder="https://pay.example.com/"></div>
                                </div>
                            </div>
                        </div>

                        <!-- 10. 易支付微信 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">易支付 · 微信 <code>pay_type=42</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_epay_weixin', !empty($s['is_epay_weixin']), '启用易支付微信', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <?php echo $wsCallbackBox('异步通知 Notify', $siteRoot . '/pay/callback/epay/notify_wx'); ?>
                                <?php echo $wsCallbackBox('同步跳转 Return', $siteRoot . '/pay/callback/epay/return'); ?>
                                <div class="ws-ctrl ws-grid-3">
                                    <div><label class="ws-sublabel">商户 ID (pid)</label><input type="text" name="epay_wx_pid" value="<?php echo wishop_h($s['epay_wx_pid']); ?>"></div>
                                    <div><label class="ws-sublabel">商户密钥 (key)</label><input type="password" name="epay_wx_key" value="<?php echo wishop_h($s['epay_wx_key']); ?>" autocomplete="new-password"></div>
                                    <div><label class="ws-sublabel">易支付接口地址 (apiurl)</label><input type="url" name="epay_wx_apiurl" value="<?php echo wishop_h($s['epay_wx_apiurl']); ?>" placeholder="https://pay.example.com/"></div>
                                </div>
                            </div>
                        </div>

                        <!-- 11. PayPal -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">PayPal <code>pay_type=55</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_paypal', !empty($s['is_paypal']), '启用 PayPal', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <?php echo $wsCallbackBox('同步回调 Return', $siteRoot . '/pay/callback/paypal/return'); ?>
                                <div class="ws-ctrl ws-grid-3" style="margin-bottom:10px;">
                                    <div><label class="ws-sublabel">API Username</label><input type="text" name="paypal_username" value="<?php echo wishop_h($s['paypal_username']); ?>"></div>
                                    <div><label class="ws-sublabel">API Password</label><input type="password" name="paypal_password" value="<?php echo wishop_h($s['paypal_password']); ?>" autocomplete="new-password"></div>
                                    <div><label class="ws-sublabel">API Signature</label><input type="password" name="paypal_signature" value="<?php echo wishop_h($s['paypal_signature']); ?>" autocomplete="new-password"></div>
                                </div>
                                <div class="ws-ctrl ws-grid-3">
                                    <div><label class="ws-sublabel">结算币种</label><input type="text" name="paypal_currency" maxlength="8" value="<?php echo wishop_h($s['paypal_currency']); ?>" placeholder="USD"></div>
                                    <div><label class="ws-sublabel">汇率（1 元 RMB 折算）</label><input type="number" step="0.0001" min="0.0001" name="paypal_rates" value="<?php echo wishop_h($s['paypal_rates']); ?>"></div>
                                    <div style="padding-top:20px;"><?php echo $wsSwitch('paypal_debug', !empty($s['paypal_debug']), '沙盒测试模式 (Sandbox)'); ?></div>
                                </div>
                            </div>
                        </div>

                        <!-- 12. USDT TRC20 -->
                        <div class="ws-gw-card">
                            <div class="ws-gw-head">
                                <div class="ws-gw-title">USDT (TRC20) <code>pay_type=100</code> <span class="ws-badge" data-ws-gw-badge></span></div>
                                <?php echo $wsSwitch('is_trc20_usdt_pay', !empty($s['is_trc20_usdt_pay']), '启用 USDT TRC20', 'data-ws-gw-toggle'); ?>
                            </div>
                            <div class="ws-gw-body">
                                <div class="ws-ctrl ws-grid-3">
                                    <div><label class="ws-sublabel">TRC20 收款钱包地址</label><input type="text" name="usdt_address" class="ws-mono" value="<?php echo wishop_h($s['usdt_address']); ?>" placeholder="T..."></div>
                                    <div><label class="ws-sublabel">汇率（1 元 RMB 折算 USDT）</label><input type="number" step="0.0001" min="0.0001" name="usdt_rates" value="<?php echo wishop_h($s['usdt_rates']); ?>"></div>
                                    <div style="padding-top:20px;"><?php echo $wsSwitch('usdt_auto_check', !empty($s['usdt_auto_check']), '启用 TronGrid 链上自动核单'); ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                <?php elseif ($activeGroup === 'post_defaults'): ?>
                    <div class="ws-panel-head">
                        <h4>文章默认发布字段</h4>
                        <p>配置在写作台新建文章时的默认商城字段初始值（实际仍保存在每篇文章的 <code>typecho_fields</code> 中）。</p>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">默认售价与折扣</div>
                        <div class="ws-ctrl ws-grid-3">
                            <div>
                                <label class="ws-sublabel">默认售价（<?php echo wishop_h($s['shop_coin_name']); ?>）</label>
                                <input type="number" step="0.01" min="0" name="default_shop_price" value="<?php echo wishop_h($s['default_shop_price']); ?>">
                            </div>
                            <div>
                                <label class="ws-sublabel">默认 VIP 折扣（0=免费 / 0.N=N折 / 1=原价）</label>
                                <input type="number" step="0.01" min="0" max="1" name="default_shop_vip_rate" value="<?php echo wishop_h($s['default_shop_vip_rate']); ?>">
                            </div>
                            <div>
                                <label class="ws-sublabel">默认初始已售数</label>
                                <input type="number" min="0" name="default_shop_paynum" value="<?php echo (int) $s['default_shop_paynum']; ?>">
                            </div>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">默认权限与模块开关</div>
                        <div class="ws-ctrl ws-grid-3">
                            <div><?php echo $wsSwitch('default_shop_status', !empty($s['default_shop_status']), '默认启用付费下载模块'); ?></div>
                            <div><?php echo $wsSwitch('default_shop_boosvip_free', !empty($s['default_shop_boosvip_free']), '默认永久会员免费'); ?></div>
                            <div><?php echo $wsSwitch('default_shop_close_novip_pay', !empty($s['default_shop_close_novip_pay']), '默认禁止普通用户购买'); ?></div>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">默认演示地址 &amp; DIY 按钮</div>
                        <div class="ws-ctrl ws-grid-2">
                            <div>
                                <label class="ws-sublabel">默认演示 / 预览 URL</label>
                                <input type="url" name="default_shop_demourl" value="<?php echo wishop_h($s['default_shop_demourl']); ?>" placeholder="https://...">
                            </div>
                            <div>
                                <label class="ws-sublabel">默认自定义按钮（按钮文案|URL）</label>
                                <input type="text" name="default_shop_diy_btn" value="<?php echo wishop_h($s['default_shop_diy_btn']); ?>" placeholder="查看文档|https://...">
                            </div>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">默认下载资源列表模板</div>
                        <div class="ws-ctrl" data-ws-repeater="default_shop_downurls">
                            <input type="hidden" name="default_shop_downurls[_empty]" value="">
                            <div class="ws-repeater-list">
                                <?php foreach ((is_array($s['default_shop_downurls'] ?? null) ? $s['default_shop_downurls'] : []) as $idx => $dl): ?>
                                    <div class="ws-repeater-item">
                                        <div class="ws-repeater-fields">
                                            <div><label class="ws-sublabel">资源名称</label><input type="text" data-ws-field="name" name="default_shop_downurls[<?php echo (int) $idx; ?>][name]" value="<?php echo wishop_h($dl['name'] ?? ''); ?>"></div>
                                            <div><label class="ws-sublabel">下载地址</label><input type="text" data-ws-field="url" name="default_shop_downurls[<?php echo (int) $idx; ?>][url]" value="<?php echo wishop_h($dl['url'] ?? ''); ?>"></div>
                                            <div><label class="ws-sublabel">提取密码</label><input type="text" data-ws-field="pwd" name="default_shop_downurls[<?php echo (int) $idx; ?>][pwd]" value="<?php echo wishop_h($dl['pwd'] ?? ''); ?>"></div>
                                        </div>
                                        <div class="ws-repeater-ops">
                                            <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="ws-btn ws-btn-s" data-ws-repeater-add>+ 添加默认下载项</button>
                            <template data-ws-repeater-tpl>
                                <div class="ws-repeater-item">
                                    <div class="ws-repeater-fields">
                                        <div><label class="ws-sublabel">资源名称</label><input type="text" data-ws-field="name" value="网盘下载"></div>
                                        <div><label class="ws-sublabel">下载地址</label><input type="text" data-ws-field="url" value="" placeholder="https://..."></div>
                                        <div><label class="ws-sublabel">提取密码</label><input type="text" data-ws-field="pwd" value="" placeholder="选填"></div>
                                    </div>
                                    <div class="ws-repeater-ops">
                                        <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="ws-field">
                        <div class="ws-label">默认扩展属性信息模板</div>
                        <div class="ws-ctrl" data-ws-repeater="default_shop_extra_info">
                            <input type="hidden" name="default_shop_extra_info[_empty]" value="">
                            <div class="ws-repeater-list">
                                <?php foreach ((is_array($s['default_shop_extra_info'] ?? null) ? $s['default_shop_extra_info'] : []) as $idx => $ex): ?>
                                    <div class="ws-repeater-item">
                                        <div class="ws-repeater-fields is-col-2">
                                            <div><label class="ws-sublabel">属性名（如：格式）</label><input type="text" data-ws-field="title" name="default_shop_extra_info[<?php echo (int) $idx; ?>][title]" value="<?php echo wishop_h($ex['title'] ?? ''); ?>"></div>
                                            <div><label class="ws-sublabel">属性值（如：ZIP）</label><input type="text" data-ws-field="desc" name="default_shop_extra_info[<?php echo (int) $idx; ?>][desc]" value="<?php echo wishop_h($ex['desc'] ?? ''); ?>"></div>
                                        </div>
                                        <div class="ws-repeater-ops">
                                            <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="ws-btn ws-btn-s" data-ws-repeater-add>+ 添加默认属性</button>
                            <template data-ws-repeater-tpl>
                                <div class="ws-repeater-item">
                                    <div class="ws-repeater-fields is-col-2">
                                        <div><label class="ws-sublabel">属性名</label><input type="text" data-ws-field="title" value="" placeholder="格式"></div>
                                        <div><label class="ws-sublabel">属性值</label><input type="text" data-ws-field="desc" value="" placeholder="ZIP"></div>
                                    </div>
                                    <div class="ws-repeater-ops">
                                        <button type="button" class="ws-btn ws-btn-xs ws-btn-danger" data-ws-repeater-op="remove">删</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="ws-form-foot">
                    <button type="submit" class="ws-btn ws-btn-primary">保存「<?php echo wishop_h($validGroups[$activeGroup]); ?>」</button>
                    <span class="ws-desc" style="margin:0;">CSRF 安全令牌已自动附带</span>
                </div>
            </form>
        </section>
    </div>
</div>

<?php include __DIR__ . '/_bottom.php'; ?>
