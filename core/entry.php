<?php
// Run CMS entry points in the global scope. Their configuration files set globals.
if (PHP_SAPI === 'cli') {
    echo "SLAED Migration Tool ".\SlaedMove\toolVersion()."\nOpen migrate.php in a browser on the source site or in SLAED public/.\n";
    exit;
}
ini_set('display_errors','0');
ini_set('zend.exception_ignore_args','1');
ob_start();
\SlaedMove\rememberLanguage();
$wmPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$wmCms = \SlaedMove\detectSite(__DIR__);
$wmSource = $wmCms !== 'slaed';
if (PHP_INT_SIZE < 8) \SlaedMove\fail(\SlaedMove\tr('bits'));
if (!$wmSource && PHP_VERSION_ID < 80400) \SlaedMove\fail(\SlaedMove\tr('php'));
$sourceInfo = [];
try {
    if ($wmCms === 'wordpress') {
        define('DONOTCACHEPAGE', true);
        require_once __DIR__.'/wp-load.php';
        if (!is_user_logged_in()) {
            if (!$wmPost) {
                wp_safe_redirect(wp_login_url(site_url('/'.basename(__FILE__).(isset($_GET['wm_lang']) ? '?wm_lang='.\SlaedMove\language() : ''))));
                exit;
            }
            \SlaedMove\fail(\SlaedMove\tr('wpLogin'), 403);
        }
        if (!current_user_can('manage_options') || !current_user_can('export') || !current_user_can('list_users')) {
            \SlaedMove\fail(\SlaedMove\tr('wpRights'), 403);
        }
        if (is_multisite()) \SlaedMove\fail(\SlaedMove\tr('single'));
        if ($wmPost && !wp_verify_nonce((string)filter_input(INPUT_POST, 'token'), 'slaed-migrate')) \SlaedMove\fail(\SlaedMove\tr('session'), 403);
        $wmToken = wp_create_nonce('slaed-migrate');
        $sourceInfo = ['home'=>home_url(),'version'=>(string)$wp_version,'media'=>wp_get_upload_dir()['basedir'],'key'=>wp_salt('nonce').'|'.get_current_user_id()];
    } elseif ($wmCms === 'slaed') {
        define('BASE_DIR', str_replace('\\', '/', dirname(__DIR__)));
        define('PUBLIC_DIR', str_replace('\\', '/', __DIR__));
        define('ADMIN_FILE', true);
        $sgtime = microtime(true);
        require_once BASE_DIR.'/core/gate.php';
        if (getSiteGate() !== '') \SlaedMove\fail(\SlaedMove\tr('update'));
        checkSiteGate();
        require_once BASE_DIR.'/core/system.php';
        getLang('admin');
        checkAccess();
        if (!isAdmin(true)) \SlaedMove\fail(\SlaedMove\tr('admin'), 403);
        if ($wmPost && !checkAdminPost('wpmigrate')) \SlaedMove\fail(\SlaedMove\tr('retry'), 403);
        $wmToken = getSiteToken('wpmigrate');
    } elseif (in_array($wmCms,\SlaedMove\HOSTED,true)) {
        $sourceInfo=\SlaedMove\hostingOpen($wmCms);
    } elseif ($wmCms === 'joomla') {
        define('_JEXEC',1);
        define('JPATH_BASE',__DIR__.DIRECTORY_SEPARATOR.'administrator');
        require_once JPATH_BASE.'/includes/defines.php';
        require_once JPATH_BASE.'/includes/framework.php';
        $sourceInfo = \SlaedMove\joomlaOpen();
    } elseif ($wmCms === 'drupal') {
        $wmLoader = require __DIR__.'/autoload.php';
        $sourceInfo = \SlaedMove\drupalOpen($wmLoader);
    } elseif ($wmCms === 'dle') {
        define('DATALIFEENGINE',true);
        define('ROOT_DIR',__DIR__);
        define('ENGINE_DIR',ROOT_DIR.'/engine');
        require ENGINE_DIR.'/classes/plugins.class.php';
        require ENGINE_DIR.'/data/config.php';
        require ENGINE_DIR.'/init.php';
        $sourceInfo = \SlaedMove\dleOpen();
    }
    if ($wmSource && $wmCms !== 'wordpress') {
        $wmToken = hash_hmac('sha256','slaed-migrate|'.$wmCms.'|'.$sourceInfo['home'],$sourceInfo['key']);
        if ($wmPost && !hash_equals($wmToken,(string)filter_input(INPUT_POST,'token'))) \SlaedMove\fail(\SlaedMove\tr('session'),403);
    }
} catch (Throwable $e) {
    \SlaedMove\fail(\SlaedMove\tr('bootError'),503);
}
    ini_set('display_errors', '0');
    while (ob_get_level() && ob_end_clean()) {}
    header('Cache-Control: no-store, private, max-age=0');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    try {
        if (!$wmPost) {
            \SlaedMove\screen($wmSource, $wmToken);
            exit;
        }
        if ($wmSource) \SlaedMove\exportPage();
        else \SlaedMove\processJob();
    } catch (Throwable $wmError) {
        if (!$wmSource && isset($db->sqlconnid) && $db->sqlconnid->inTransaction()) $db->sqlconnid->rollBack();
        $wmMessage = \SlaedMove\tr('failed');
        if ($wmError instanceof \SlaedMove\MigrationError) $wmMessage = $wmError->getMessage();
        if ($wmError instanceof PDOException) $wmMessage = \SlaedMove\tr('db', $wmError->errorInfo[1] ?? $wmError->getCode());
        if (is_array($wmStep ?? null)) $wmMessage .= ' '.\SlaedMove\tr($wmStep[0]).' #'.$wmStep[1].'.';
        \SlaedMove\fail($wmMessage);
    }
    exit;
