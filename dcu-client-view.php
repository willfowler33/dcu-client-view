<?php
/**
 * Plugin Name: DCU Client View
 * Plugin URI: https://decorativeconcreteu.com
 * Description: Lets approved TCP staff pick a member from the front end and use DCU as that member, starting at /my-account/, without using wp-admin.
 * Version: 1.3.0
 * Author: The Concrete Protector
 * Author URI: https://theconcreteprotector.com
 * License: GPL v2 or later
 * Text Domain: dcu-client-view
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('DCU_CV_VERSION', '1.3.0');
define('DCU_CV_DIR', plugin_dir_path(__FILE__));
define('DCU_CV_URL', plugin_dir_url(__FILE__));

require_once DCU_CV_DIR . 'includes/class-access.php';
require_once DCU_CV_DIR . 'includes/class-log.php';
require_once DCU_CV_DIR . 'includes/class-visit.php';
require_once DCU_CV_DIR . 'includes/class-guard.php';
require_once DCU_CV_DIR . 'includes/class-frontend.php';
require_once DCU_CV_DIR . 'includes/class-settings.php';
require_once DCU_CV_DIR . 'includes/class-user-access.php';

register_activation_hook(__FILE__, ['DCU_CV_Log', 'install']);

// Runs before other plugins act on the request, so nothing sees the wrong user.
add_action('plugins_loaded', function () {
    DCU_CV_Log::maybe_install();
    DCU_CV_Visit::boot();
    DCU_CV_Guard::boot();
    DCU_CV_Frontend::boot();
    DCU_CV_Settings::boot();
    DCU_CV_User_Access::boot();
}, -9999);
