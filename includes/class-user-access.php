<?php
/**
 * Turn Client View on or off for one person: a checkbox on the user's profile, a
 * column in the Users list, and bulk actions. Administrators only.
 */
if (!defined('ABSPATH')) {
    exit;
}

class DCU_CV_User_Access {
    private const LABELS = ['yes' => 'Allowed', 'no' => 'Not allowed'];
    private const BULK   = ['dcu_cv_yes' => 'yes', 'dcu_cv_no' => 'no'];

    public static function boot() {
        if (!is_admin()) {
            return;
        }
        add_action('show_user_profile', [__CLASS__, 'field']);
        add_action('edit_user_profile', [__CLASS__, 'field']);
        // WordPress checks the profile form's nonce before these run.
        add_action('personal_options_update', [__CLASS__, 'save']);
        add_action('edit_user_profile_update', [__CLASS__, 'save']);
        add_filter('manage_users_columns', [__CLASS__, 'column']);
        add_filter('manage_users_custom_column', [__CLASS__, 'cell'], 10, 3);
        add_filter('bulk_actions-users', [__CLASS__, 'bulk_actions']);
        add_action('load-users.php', [__CLASS__, 'bulk']);
        add_action('admin_notices', [__CLASS__, 'notice']);
    }

    private static function allowed() {
        return current_user_can('manage_options');
    }

    private static function set($user_id, $value) {
        if (!get_userdata($user_id) || DCU_CV_Access::can_use($user_id) === ($value === 'yes')) {
            return;
        }
        if ($value === 'no') {
            delete_user_meta($user_id, DCU_CV_Access::USER_META);
        } else {
            update_user_meta($user_id, DCU_CV_Access::USER_META, $value);
        }
        DCU_CV_Log::add(get_current_user_id(), $user_id, 'access', self::LABELS[$value]);
    }

    public static function field($user) {
        if (!self::allowed()) {
            return;
        }
        ?>
        <h2>Client View</h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">Access</th>
                <td>
                    <input type="hidden" name="dcu_cv_access" value="no">
                    <label for="dcu_cv_access"><input type="checkbox" name="dcu_cv_access" id="dcu_cv_access" value="yes" <?php checked(DCU_CV_Access::can_use($user->ID)); ?>> Allow this person to view DCU as a client</label>
                    <p class="description">Off by default. Turn it on for TCP staff only, because it lets them act as any member.</p>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function save($user_id) {
        if (!self::allowed() || !isset($_POST['dcu_cv_access']) || !is_string($_POST['dcu_cv_access'])) {
            return;
        }
        $value = sanitize_key($_POST['dcu_cv_access']);
        if (isset(self::LABELS[$value])) {
            self::set((int) $user_id, $value);
        }
    }

    public static function column($columns) {
        if (self::allowed()) {
            $columns['dcu_cv'] = 'Client View';
        }
        return $columns;
    }

    public static function cell($output, $column, $user_id) {
        if ($column !== 'dcu_cv') {
            return $output;
        }
        return DCU_CV_Access::can_use($user_id) ? 'Yes' : 'No';
    }

    public static function bulk_actions($actions) {
        if (self::allowed()) {
            $actions['dcu_cv_yes'] = 'Client View: allow';
            $actions['dcu_cv_no']  = 'Client View: do not allow';
        }
        return $actions;
    }

    /**
     * Runs on load-users.php, not handle_bulk_actions-users. WordPress drops the
     * nonce before that filter and never checks it for custom actions.
     */
    public static function bulk() {
        $action = '';
        foreach (['action', 'action2'] as $field) {
            if (isset($_REQUEST[$field]) && is_string($_REQUEST[$field]) && isset(self::BULK[$_REQUEST[$field]])) {
                $action = $_REQUEST[$field];
                break;
            }
        }
        if ($action === '') {
            return;
        }
        check_admin_referer('bulk-users');
        if (!self::allowed()) {
            wp_die('You are not allowed to change Client View access.', 403);
        }
        $user_ids = isset($_REQUEST['users']) ? array_filter(array_map('absint', (array) $_REQUEST['users'])) : [];
        foreach ($user_ids as $id) {
            self::set($id, self::BULK[$action]);
        }
        $back = remove_query_arg(['action', 'action2', 'users', '_wpnonce', '_wp_http_referer', 'dcu_cv_updated'], wp_get_referer() ?: admin_url('users.php'));
        wp_safe_redirect(add_query_arg('dcu_cv_updated', count($user_ids), $back));
        exit;
    }

    public static function notice() {
        if (isset($_GET['dcu_cv_updated']) && self::allowed() && get_current_screen()->id === 'users') {
            echo '<div class="notice notice-success is-dismissible"><p>Client View updated for ' . absint($_GET['dcu_cv_updated']) . ' selected user(s).</p></div>';
        }
    }
}
