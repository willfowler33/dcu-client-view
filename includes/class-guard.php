<?php
/**
 * Visits are view only. Anything that would change the member's account, buy
 * something, sign something or complete training is stopped and logged.
 *
 * Saves are refused unless listed here, so a new plugin is safe by default.
 */
if (!defined('ABSPATH')) {
    exit;
}

class DCU_CV_Guard {
    const FEEDBACK_OPTION = 'dcu_cv_allow_4ls';

    /** Requests that only load data, even though they use POST. */
    private const READ_ACTIONS = [
        'heartbeat',
        'as_async_request_queue_runner', // WooCommerce background jobs, not the member.
        'dcu_spa_get_training_html',
        'dcu_spa_get_course_steps',
        'dcu_agreements_get_my_agreements',
        'ld30_ajax_pager',
        'ld30_ajax_profile_search',
    ];

    /** Links (not forms) that change a cart, order, subscription or download count. */
    private const CHANGE_PARAMS = [
        'add-to-cart', 'remove_item', 'undo_item', 'apply_coupon', 'remove_coupon', 'cancel_order',
        'order_again', 'pay_for_order', 'change_subscription_to', 'resubscribe', 'subscription_renewal',
        'subscription_renewal_early', 'switch-subscription', 'change_payment_method', 'download_file',
    ];

    private const CHANGE_PATHS = '#/(customer-logout|delete-payment-method|set-default-payment-method|add-payment-method)(/|$)#';

    public static function boot() {
        if (!DCU_CV_Visit::active()) {
            return;
        }
        add_action('init', [__CLASS__, 'check'], -9000);
        add_filter('wp_redirect', [__CLASS__, 'check_redirect'], 9999);
        // Badge popups mark badges as seen. Leave them for the member.
        add_action('wp_enqueue_scripts', function () {
            wp_dequeue_script('dcu-achievement-toasts');
        }, 9999);
        add_action('init', function () {
            if (class_exists('DCU_HS_Achievement_Toasts')) {
                remove_action('dcu_hs_spa_footer', [DCU_HS_Achievement_Toasts::get_instance(), 'print_in_spa']);
            }
        }, 99);
    }

    public static function check() {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path   = (string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

        if (wp_doing_ajax()) {
            $action  = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
            $allowed = (array) apply_filters('dcu_cv_allowed_ajax_actions', self::READ_ACTIONS);
            if (in_array($action, $allowed, true)) {
                return;
            }
            if ($action === 'fourl_feedback_submit' && get_option(self::FEEDBACK_OPTION)) {
                DCU_CV_Log::add(DCU_CV_Visit::staff_id(), DCU_CV_Visit::member_id(), 'allowed', '4Ls feedback sent');
                return;
            }
            self::stop('ajax: ' . $action);
        }
        if (isset($_GET['wc-ajax'])) {
            if ($_GET['wc-ajax'] === 'get_refreshed_fragments') {
                return;
            }
            self::stop('wc-ajax');
        }
        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) || isset($_GET['_method'])
            || !empty($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'])) {
            self::stop($method . ' ' . $path);
        }
        foreach (self::CHANGE_PARAMS as $param) {
            if (isset($_GET[$param])) {
                self::stop('link: ' . $param);
            }
        }
        $route = isset($_GET['rest_route']) && is_string($_GET['rest_route']) ? $_GET['rest_route'] : $path;
        if (preg_match(self::CHANGE_PATHS, $path)) {
            self::stop('page: ' . $path);
        }
        // One-click sign-in to ibrainos.com would outlive the visit.
        if (strpos($route, '/ibrain-tile/') !== false && !preg_match('#/key/?$#', $route)) {
            self::stop('IBrain OS sign-in');
        }
    }

    /** Stop signed-in handoffs to other websites. Returning can't end those. */
    public static function check_redirect($location) {
        $host = wp_parse_url($location, PHP_URL_HOST);
        if ($host && strcasecmp($host, (string) wp_parse_url(home_url(), PHP_URL_HOST)) !== 0
            && preg_match('/[?&](sso|token|jwt)=/i', $location)) {
            self::stop('sign-in to ' . $host);
        }
        return $location;
    }

    private static function stop($detail) {
        DCU_CV_Log::add(DCU_CV_Visit::staff_id(), DCU_CV_Visit::member_id(), 'blocked', $detail);
        $message = 'Client View is view only, so nothing was changed. Return to your account, or ask the member to do this step.';
        nocache_headers();
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $path   = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (wp_doing_ajax() || isset($_GET['wc-ajax']) || isset($_GET['rest_route'])
            || strpos($path, '/' . rest_get_url_prefix() . '/') !== false || strpos($accept, 'application/json') === 0) {
            wp_send_json(['success' => false, 'code' => 'dcu_cv_view_only', 'message' => $message, 'data' => $message], 403);
        }
        wp_die(esc_html($message), 'Client View', ['response' => 403, 'back_link' => true]);
    }
}
