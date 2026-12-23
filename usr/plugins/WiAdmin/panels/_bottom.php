<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}
?>
        </div>
    </div>
</main>
<script src="<?php $options->pluginUrl('WiAdmin/assets/admin.js?v=' . \TypechoPlugin\WiAdmin\Db::VERSION); ?>"></script>
<?php
include __TYPECHO_ROOT_DIR__ . '/admin/copyright.php';
include __TYPECHO_ROOT_DIR__ . '/admin/common-js.php';
include __TYPECHO_ROOT_DIR__ . '/admin/footer.php';
?>
