<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

$wsJsFile = dirname(__DIR__) . '/assets/wishop-admin.js';
$wsJsVer = is_file($wsJsFile) ? (string) @filemtime($wsJsFile) : \TypechoPlugin\WiShop\Db::VERSION;
?>
        </div>
    </div>
</main>
<script src="<?php $options->pluginUrl('WiShop/assets/wishop-admin.js?v=' . $wsJsVer); ?>"></script>
<?php
include __TYPECHO_ROOT_DIR__ . '/admin/copyright.php';
include __TYPECHO_ROOT_DIR__ . '/admin/common-js.php';
include __TYPECHO_ROOT_DIR__ . '/admin/footer.php';
?>
