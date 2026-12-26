<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

require_once dirname(__DIR__) . '/services/LotteryService.php';

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\LotteryService;
use Utils\Helper;

$editId = max(0, (int) $request->get('edit', 0));
$viewId = max(0, (int) $request->get('view', 0));
$page = max(1, (int) $request->get('paged', 1));

$editing = $editId > 0 ? LotteryService::get($editId) : null;
$viewing = $viewId > 0 ? LotteryService::get($viewId) : null;
$viewParticipants = $viewing ? LotteryService::participants($viewId, 300) : [];
$listData = LotteryService::listAll($page, 20);

$recentPosts = Db::db()->fetchAll(
    Db::db()->select('cid', 'title')->from('table.contents')
        ->where('type = ?', 'post')
        ->where('status = ?', 'publish')
        ->order('created', TypechoDb::SORT_DESC)
        ->limit(100)
) ?: [];

$panelBaseUrl = Helper::url('WiAdmin/panels/lottery.php');
$saveUrl = $security->getIndex('/action/wiadmin?do=lottery-save');
$deleteUrl = $security->getIndex('/action/wiadmin?do=lottery-delete');
$drawUrl = $security->getIndex('/action/wiadmin?do=lottery-draw');

$modeLabels = [
    'comment' => '评论参与',
    'like'    => '点赞参与',
    'both'    => '评论或点赞',
];
$statusLabels = [
    'active'    => ['进行中', 'success'],
    'completed' => ['已开奖', 'info'],
    'cancelled' => ['已取消', 'muted'],
];

include __DIR__ . '/_top.php';
wiadmin_page_title('互动抽奖管理', '在文章正文插入短代码 [wi-lottery id="活动ID"]，支持评论自动入池、前台点赞参与与后台一键随机开奖');
?>

<?php if ($viewing): ?>
    <div class="wi-card" style="padding:18px;margin-bottom:16px;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
            <div>
                <h3 style="margin:0;"><?php echo wiadmin_h($viewing['title']); ?> <code style="font-size:12px;">[wi-lottery id="<?php echo (int) $viewing['id']; ?>"]</code></h3>
                <p class="wi-muted" style="margin:6px 0 0;">奖品：<?php echo wiadmin_h($viewing['prize_name']); ?> × <?php echo (int) $viewing['prize_count']; ?> ｜ 方式：<?php echo wiadmin_h($modeLabels[$viewing['participate_mode']] ?? '全部'); ?> ｜ 截止：<?php echo $viewing['end_time'] > 0 ? wiadmin_dt($viewing['end_time']) : '不限期'; ?></p>
            </div>
            <div style="display:flex;gap:8px;">
                <?php if ($viewing['status'] === 'active'): ?>
                    <form method="post" action="<?php echo wiadmin_h($drawUrl); ?>" onsubmit="return confirm('确认立即随机抽取中奖者并结束本次活动？');">
                        <input type="hidden" name="id" value="<?php echo (int) $viewing['id']; ?>">
                        <button type="submit" class="wi-btn wi-btn-primary">立即随机开奖</button>
                    </form>
                <?php endif; ?>
                <a class="wi-btn" href="<?php echo wiadmin_h($panelBaseUrl); ?>">返回列表</a>
            </div>
        </div>
        <table class="wi-table" style="width:100%;">
            <thead>
                <tr>
                    <th style="width:70px;">ID</th>
                    <th>参与者</th>
                    <th style="width:110px;">参与方式</th>
                    <th style="width:130px;">IP</th>
                    <th style="width:100px;">结果</th>
                    <th style="width:150px;">参与时间</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($viewParticipants)): ?>
                    <tr><td colspan="6" class="wi-muted" style="text-align:center;padding:20px;">暂无参与者</td></tr>
                <?php else: ?>
                    <?php foreach ($viewParticipants as $pt): ?>
                        <tr>
                            <td>#<?php echo (int) $pt['id']; ?></td>
                            <td><?php echo wiadmin_h($pt['user_name']); ?><?php if ((int) $pt['uid'] > 0): ?> <span class="wi-muted">(UID <?php echo (int) $pt['uid']; ?>)</span><?php endif; ?></td>
                            <td><?php echo $pt['participation_type'] === 'comment' ? '评论参与' : '点赞参与'; ?></td>
                            <td><code><?php echo wiadmin_h($pt['user_ip']); ?></code></td>
                            <td><?php echo !empty($pt['is_winner']) ? wiadmin_badge('中奖', 'success') : wiadmin_badge('已参与', 'muted'); ?></td>
                            <td><?php echo wiadmin_dt($pt['created_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:minmax(300px,380px) 1fr;gap:16px;align-items:start;">
    <div class="wi-card" style="padding:18px;">
        <h3 style="margin:0 0 14px;"><?php echo $editing ? ('编辑抽奖 #' . (int) $editing['id']) : '新建互动抽奖'; ?></h3>
        <form method="post" action="<?php echo wiadmin_h($saveUrl); ?>">
            <input type="hidden" name="id" value="<?php echo $editing ? (int) $editing['id'] : 0; ?>">
            <div style="margin-bottom:10px;">
                <label style="display:block;font-weight:600;margin-bottom:4px;">活动标题 *</label>
                <input type="text" name="title" required maxlength="160" value="<?php echo wiadmin_h($editing['title'] ?? ''); ?>" style="width:100%;">
            </div>
            <div style="margin-bottom:10px;">
                <label style="display:block;font-weight:600;margin-bottom:4px;">活动规则描述</label>
                <textarea name="description" rows="3" style="width:100%;"><?php echo wiadmin_h($editing['description'] ?? ''); ?></textarea>
            </div>
            <div style="margin-bottom:10px;">
                <label style="display:block;font-weight:600;margin-bottom:4px;">关联文章（评论自动入池用）</label>
                <select name="cid" style="width:100%;">
                    <option value="0">不限定文章</option>
                    <?php foreach ($recentPosts as $rp): ?>
                        <option value="<?php echo (int) $rp['cid']; ?>"<?php echo ((int) ($editing['cid'] ?? 0) === (int) $rp['cid']) ? ' selected' : ''; ?>>#<?php echo (int) $rp['cid']; ?> <?php echo wiadmin_h($rp['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr 90px;gap:10px;margin-bottom:10px;">
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">奖品名称 *</label>
                    <input type="text" name="prize_name" required maxlength="160" value="<?php echo wiadmin_h($editing['prize_name'] ?? ''); ?>" style="width:100%;">
                </div>
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">数量</label>
                    <input type="number" name="prize_count" min="1" max="500" value="<?php echo (int) ($editing['prize_count'] ?? 1); ?>" style="width:100%;">
                </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px;">
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">参与方式</label>
                    <select name="participate_mode" style="width:100%;">
                        <option value="both"<?php echo (($editing['participate_mode'] ?? 'both') === 'both') ? ' selected' : ''; ?>>评论或点赞</option>
                        <option value="comment"<?php echo (($editing['participate_mode'] ?? '') === 'comment') ? ' selected' : ''; ?>>仅评论参与</option>
                        <option value="like"<?php echo (($editing['participate_mode'] ?? '') === 'like') ? ' selected' : ''; ?>>仅点赞参与</option>
                    </select>
                </div>
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">状态</label>
                    <select name="status" style="width:100%;">
                        <option value="active"<?php echo (($editing['status'] ?? 'active') === 'active') ? ' selected' : ''; ?>>进行中</option>
                        <option value="completed"<?php echo (($editing['status'] ?? '') === 'completed') ? ' selected' : ''; ?>>已开奖</option>
                        <option value="cancelled"<?php echo (($editing['status'] ?? '') === 'cancelled') ? ' selected' : ''; ?>>已取消</option>
                    </select>
                </div>
            </div>
            <div style="margin-bottom:14px;">
                <label style="display:block;font-weight:600;margin-bottom:4px;">截止时间（留空不限期）</label>
                <input type="datetime-local" name="end_time" value="<?php echo wiadmin_h(wiadmin_dt_input($editing['end_time'] ?? 0)); ?>" style="width:100%;">
            </div>
            <div style="display:flex;gap:8px;">
                <button type="submit" class="wi-btn wi-btn-primary"><?php echo $editing ? '更新活动' : '创建活动'; ?></button>
                <?php if ($editing): ?><a class="wi-btn" href="<?php echo wiadmin_h($panelBaseUrl); ?>">取消编辑</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="wi-card" style="overflow-x:auto;">
        <table class="wi-table" style="width:100%;">
            <thead>
                <tr>
                    <th style="width:60px;">ID</th>
                    <th>活动 / 短代码</th>
                    <th>奖品</th>
                    <th style="width:95px;">参与/中奖</th>
                    <th style="width:80px;">状态</th>
                    <th style="width:170px;">操作</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($listData['items'])): ?>
                    <tr><td colspan="6" class="wi-muted" style="text-align:center;padding:24px;">暂无抽奖活动</td></tr>
                <?php else: ?>
                    <?php foreach ($listData['items'] as $lot): ?>
                        <?php $stMeta = $statusLabels[$lot['status']] ?? ['未知', 'muted']; ?>
                        <tr>
                            <td>#<?php echo (int) $lot['id']; ?></td>
                            <td>
                                <strong><?php echo wiadmin_h($lot['title']); ?></strong><br>
                                <code style="font-size:11px;">[wi-lottery id="<?php echo (int) $lot['id']; ?>"]</code>
                                <span class="wi-muted" style="font-size:11px;"> · <?php echo wiadmin_h($lot['post_title']); ?></span>
                            </td>
                            <td><?php echo wiadmin_h($lot['prize_name']); ?> × <?php echo (int) $lot['prize_count']; ?></td>
                            <td><?php echo (int) $lot['participant_count']; ?> / <strong><?php echo (int) $lot['winner_count']; ?></strong></td>
                            <td><?php echo wiadmin_badge($stMeta[0], $stMeta[1]); ?></td>
                            <td>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <a class="wi-btn wi-btn-sm" href="<?php echo wiadmin_h($panelBaseUrl . '&view=' . (int) $lot['id']); ?>">详情/开奖</a>
                                    <a class="wi-btn wi-btn-sm" href="<?php echo wiadmin_h($panelBaseUrl . '&edit=' . (int) $lot['id']); ?>">编辑</a>
                                    <form method="post" action="<?php echo wiadmin_h($deleteUrl); ?>" style="display:inline;" onsubmit="return confirm('确认删除该抽奖活动及全部参与记录？');">
                                        <input type="hidden" name="id" value="<?php echo (int) $lot['id']; ?>">
                                        <button type="submit" class="wi-btn wi-btn-sm wi-btn-danger">删除</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/_bottom.php'; ?>
