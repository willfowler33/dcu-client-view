<?php
/**
 * During a visit, staff can do what the member can do. This class records who
 * really did it, and protects the member's own sign-in details.
 */
if (!defined('ABSPATH')) {
    exit;
}

class DCU_CV_Guard {
    /** Requests that only load data, left out of the log. */
    private const READ_ACTIONS = [
        'heartbeat',
        'as_async_request_queue_runner', // WooCommerce background jobs, not the member.
        'dcu_spa_get_training_html',
        'dcu_spa_get_course_steps',
        'dcu_agreements_get_my_agreements',
        'ld30_ajax_pager',
        'ld30_ajax_profile_search',
    ];

    /** Links (not forms) that change something. */
    private const CHANGE_PARAMS = [
        'add-to-cart', 'remove_item', 'undo_item', 'apply_coupon', 'remove_coupon', 'cancel_order',
        'order_again', 'change_subscription_to', 'resubscribe', 'subscription_renewal',
        'subscription_renewal_early', 'switch-subscription', 'download_file',
    ];

    public static function boot() {
        if (!DCU_CV_Visit::active()) {
            return;
        }
        add_action('init', [__CLASS__, 'record'], -9000);
        add_filter('wp_redirect', [__CLASS__, 'record_sign_in'], 9999);
        add_filter('wp_pre_insert_user_data', [__CLASS__, 'protect_login'], 9999, 3);
        add_filter('wp_is_application_passwords_available_for_user', '__return_false', 9999);
        add_action('woocommerce_checkout_order_processed', [__CLASS__, 'note_order']);
        add_action('woocommerce_store_api_checkout_order_processed', [__CLASS__, 'note_order']);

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

    private static function log($event, $detail) {
        return DCU_CV_Log::add(DCU_CV_Visit::staff_id(), DCU_CV_Visit::member_id(), $event, $detail);
    }

    public static function record() {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path   = (string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

        // WooCommerce's own sign out link means "leave this account".
        if (preg_match('#/customer-logout/?$#', $path)) {
            wp_safe_redirect(DCU_CV_Visit::end_url());
            exit;
        }
        if (strpos($path . ($_GET['rest_route'] ?? ''), '/ibrain-tile/') !== false && !preg_match('#/key/?$#', $path)) {
            self::log('change', 'IBrain OS sign-in');
            return;
        }
        if (wp_doing_ajax()) {
            $action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
            if (!in_array($action, self::READ_ACTIONS, true)) {
                self::log('change', $action);
            }
            return;
        }
        if (isset($_GET['wc-ajax'])) {
            if ($_GET['wc-ajax'] !== 'get_refreshed_fragments' && is_string($_GET['wc-ajax'])) {
                self::log('change', 'WooCommerce: ' . sanitize_text_field(wp_unslash($_GET['wc-ajax'])));
            }
            return;
        }
        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) || isset($_GET['_method'])) {
            self::log('change', $method . ' ' . sanitize_text_field(rawurldecode($path)));
            return;
        }
        foreach (self::CHANGE_PARAMS as $param) {
            if (isset($_GET[$param])) {
                self::log('change', 'link: ' . $param);
                return;
            }
        }
    }

    /** One-click sign-in to another site. */
    public static function record_sign_in($location) {
        $host = wp_parse_url($location, PHP_URL_HOST);
        if ($host && strcasecmp($host, (string) wp_parse_url(home_url(), PHP_URL_HOST)) !== 0
            && preg_match('/[?&](sso|token|jwt)=/i', $location)) {
            self::log('change', 'signed in to ' . $host);
        }
        return $location;
    }

    /**
     * Changing the email or password would lock the member out, or let someone
     * sign in as them with no visit, time limit or log.
     */
    public static function protect_login($data, $update, $user_id) {
        if (!$update) {
            return $data;
        }
        $user = get_userdata($user_id);
        if ($user && ((isset($data['user_email']) && strcasecmp($data['user_email'], $user->user_email) !== 0)
            || (isset($data['user_pass']) && $data['user_pass'] !== $user->user_pass))) {
            self::log('blocked', 'email or password change');
            $message = "The member's email and password can't be changed in Client View. Nothing was saved.";
            if (wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
                wp_send_json(['success' => false, 'code' => 'dcu_cv_login', 'message' => $message, 'data' => $message], 403);
            }
            wp_die(esc_html($message), 'Client View', ['response' => 403, 'back_link' => true]);
        }
        return $data;
    }

    /** @param WC_Order|int $order */
    public static function note_order($order) {
        $order = is_object($order) ? $order : wc_get_order($order);
        if (!$order) {
            return;
        }
        $staff = get_userdata(DCU_CV_Visit::staff_id());
        $order->update_meta_data('_dcu_cv_staff_id', $staff->ID);
        $order->save();
        $order->add_order_note('Placed by ' . $staff->display_name . ' (' . $staff->user_email . ') for the member in Client View.');
        self::log('change', 'order ' . $order->get_id());
    }
}
