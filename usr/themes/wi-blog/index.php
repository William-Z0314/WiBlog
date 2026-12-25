<?php
/**
 * WiBlog 现代主题（组件化可编排首页 · 亮暗双色 · 12 大核心模块）
 *
 * @package WiBlog
 * @author WiBlog
 * @version 2.2.0
 * @link https://github.com/William-Z0314/WiBlog
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

if (!function_exists('wi_theme_options')) {
    require_once __DIR__ . '/inc/theme-options.php';
}
if (!function_exists('wi_render_home_modules')) {
    require_once __DIR__ . '/inc/home-modules.php';
}

$this->need('header.php');

$homeLayout = wi_preview_home_layout();
?>

<main id="main" class="site-main home-main">
<?php wi_render_home_modules($this, $homeLayout); ?>
</main>

<?php $this->need('footer.php'); ?>
