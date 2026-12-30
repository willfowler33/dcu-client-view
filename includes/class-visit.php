<?php
/**
 * The visit itself.
 *
 * The staff member stays signed in as themselves the whole time. The visit is a
 * note on their own login session, and WordPress is told to treat front-end
 * requests from that session as the member. No login cookie is ever created for
 * the member, so signing out, losing staff access, the time limit, or turning
 * this plugin off all end the visit immediately.
 *
 * wp-admin screens and wp-login.php always run as the real staff member, and so do
 * background requests that a wp-admin screen makes.
 */
if (!defined('ABSPATH')) {
    exit;
}

class DCU_CV_Visit {
    const KEY = 'dcu_client_view';

    private static $staff_id  = 0;
    private static $token     = '';
    private static $member_id = 0;
    private static $expires   = 0;

    public static function boot() {
        self::resolve();
        add_filter('determine_current_user', [__CLASS__, 'filter_user'], 9999);
        add_action('init', [__CLASS__, 'handle_request'], -9999);
        add_action('init', [__CLASS__, 'no_cache'], -9998);
        if (self::active()) {
            add_filter('logout_url', [__CLASS__, 'end_url'], 9999);
            // Nothing may sign the browser in as the member or sign the staff member out.
            add_filter('send_auth_cookies', '__return_false', 9999);
            // Don't mark the member as recently active in WooCommerce.
            add_action('init', function () {
                remove_action('wp', 'wc_current_user_is_active');
            }, 99);
        }
    }

    private static function resolve() {
        if (empty($_COOKIE[LOGGED_IN_COOKIE]) || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
            return;
        }
        $cookie   = $_COOKIE[LOGGED_IN_COOKIE];
        $staff_id = (int) wp_validate_auth_cookie($cookie, 'logged_in');
        $parts    = wp_parse_auth_cookie($cookie, 'logged_in');
        if (!$staff_id || empty($parts['token'])) {
            return;
        }
        $session = WP_Session_Tokens::get_instance($staff_id)->get($parts['token']);
        $visit   = $session[self::KEY] ?? null;

        if (!DCU_CV_Access::can_use($staff_id)) {
            // Staff access was removed mid-visit. Clear it so it can't resume later.
            if ($visit) {
                self::write(null, $staff_id, $parts['token']);
                DCU_CV_Log::add($staff_id, $visit['member'], 'revoked');
            }
            return;
        }
        self::$staff_id = $staff_id;
        self::$token    = $parts['token'];
        if (!$visit) {
            return;
        }
        if (time() >= (int) $visit['expires']) {
            self::write(null);
            DCU_CV_Log::add($staff_id, $visit['member'], 'expired');
            return;
        }
        // Checked on every request, so a role or group change applies at once.
        if (!DCU_CV_Access::can_view($staff_id, $visit['member'])) {
            self::write(null);
            DCU_CV_Log::add($staff_id, $visit['member'], 'revoked');
            return;
        }
        if (self::is_staff_screen()) {
            return;
        }
        self::$member_id = (int) $visit['member'];
        self::$expires   = (int) $visit['expires'];
    }

    private static function is_staff_screen() {
        $page = $GLOBALS['pagenow'] ?? '';
        if ($page === 'wp-login.php') {
            return true;
        }
        // Member pages post to these wp-admin files and to the REST API too.
        // The page that sent the request tells the two uses apart.
        $shared = wp_doing_ajax() || in_array($page, ['admin-post.php', 'async-upload.php'], true);
        if (is_admin() && !$shared) {
            return true;
        }
        $from = (string) wp_parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH);
        $rest = strpos($_SERVER['REQUEST_URI'] ?? '', '/' . rest_get_url_prefix() . '/') !== false || isset($_GET['rest_route']);
        return ($shared || $rest) && strpos($from, '/wp-admin/') !== false;
    }

    public static function filter_user($user_id) {
        return self::active() && (int) $user_id === self::$staff_id ? self::$member_id : $user_id;
    }

    /** True when this request is running as a member. */
    public static function active() {
        return self::$member_id > 0;
    }

    /** The real, signed-in staff member, or 0 when the visitor isn't staff. */
    public static function staff_id() {
        return self::$staff_id;
    }

    public static function member_id() {
        return self::$member_id;
    }

    public static function expires() {
        return self::$expires;
    }

    /* Requests ----------------------------------------------------------- */

    /** Ties each request to this staff login session. */
    public static function key() {
        return self::$staff_id ? wp_hash('dcu_cv|' . self::$staff_id . '|' . self::$token, 'nonce') : '';
    }

    public static function end_url() {
        return add_query_arg(['dcu_cv' => 'end', 'dcu_cv_key' => self::key()], home_url('/'));
    }

    public static function home() {
        $url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : '';
        return $url ?: home_url('/my-account/');
    }

    public static function handle_request() {
        $action = isset($_REQUEST['dcu_cv']) && is_string($_REQUEST['dcu_cv']) ? sanitize_key($_REQUEST['dcu_cv']) : '';
        if ($action === '' || is_admin()) {
            return;
        }
        $key = isset($_REQUEST['dcu_cv_key']) && is_string($_REQUEST['dcu_cv_key']) ? wp_unslash($_REQUEST['dcu_cv_key']) : '';
        if (!self::$staff_id || !hash_equals(self::key(), $key)) {
            // An old link after signing in again: nothing to do, go to the account page.
            if ($action === 'end') {
                self::go(self::home());
            }
            self::fail('Your session has changed. Reload the page and try again.');
        }
        $is_post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
        if ($action === 'end') {
            self::end();
            self::go(self::home());
        }
        if ($action === 'search' && $is_post) {
            nocache_headers();
            $term = isset($_POST['term']) && is_string($_POST['term']) ? sanitize_text_field(wp_unslash($_POST['term'])) : '';
            wp_send_json_success(DCU_CV_Access::search(self::$staff_id, $term));
        }
        if ($action === 'start' && $is_post) {
            self::start(absint($_POST['member'] ?? 0));
            self::go(self::home());
        }
        self::fail('That request was not recognized.');
    }

    private static function start($member_id) {
        if (!DCU_CV_Access::can_view(self::$staff_id, $member_id)) {
            self::fail('That account is not available in Client View.');
        }
        if (self::active()) {
            self::end();
        }
        // No record, no visit.
        if (!DCU_CV_Log::add(self::$staff_id, $member_id, 'start')) {
            self::fail('The visit could not be recorded, so it was not started.');
        }
        self::write([
            'member'  => $member_id,
            'expires' => time() + (int) apply_filters('dcu_cv_visit_seconds', 2 * HOUR_IN_SECONDS),
        ]);
        self::clear_browser_state();
    }

    private static function end() {
        if (!self::active()) {
            return;
        }
        self::write(null);
        DCU_CV_Log::add(self::$staff_id, self::$member_id, 'end');
        self::clear_browser_state();
    }

    private static function write($visit, $staff_id = 0, $token = '') {
        $token   = $token ?: self::$token;
        $manager = WP_Session_Tokens::get_instance($staff_id ?: self::$staff_id);
        $session = $manager->get($token);
        if (!$session) {
            return;
        }
        unset($session[self::KEY]);
        if ($visit) {
            $session[self::KEY] = $visit;
        }
        $manager->update($token, $session);
    }

    /** Keep the staff member's cart and cached pages apart from the member's. */
    private static function clear_browser_state() {
        $names = ['woocommerce_cart_hash', 'woocommerce_items_in_cart', 'wp_woocommerce_session_' . COOKIEHASH];
        foreach ($names as $name) {
            setcookie($name, '', time() - YEAR_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN);
        }
        do_action('litespeed_purge_private_all');
    }

    /** Staff pages are never cached, so one identity's page can't show in the other. */
    public static function no_cache() {
        if (!self::$staff_id) {
            return;
        }
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        do_action('litespeed_control_set_nocache', 'DCU Client View staff');
        if (!is_admin()) {
            add_action('send_headers', 'nocache_headers', 999);
        }
    }

    private static function go($url) {
        nocache_headers();
        wp_safe_redirect($url);
        exit;
    }

    private static function fail($message) {
        nocache_headers();
        if (($_REQUEST['dcu_cv'] ?? '') === 'search') {
            wp_send_json_error($message, 403);
        }
        wp_die(esc_html($message), 'Client View', ['response' => 403, 'back_link' => true]);
    }
}
