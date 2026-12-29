<?php
/**
 * Who may use Client View, and which members they may open.
 */
if (!defined('ABSPATH')) {
    exit;
}

class DCU_CV_Access {
    const GROUPS_OPTION = 'dcu_cv_staff_groups';

    /** Per-user setting: 'yes', 'no', or empty to follow role and group. */
    const USER_META = '_dcu_cv_access';

    /** "Sales Team" on decorativeconcreteu.com, same default as DCU HubSpot Sync. */
    const DEFAULT_GROUP = 25633;

    /** LearnDash groups whose members are staff. */
    public static function staff_groups() {
        $saved = get_option(self::GROUPS_OPTION, null);
        if ($saved === null) {
            $saved = [(int) get_option('dcu_hs_sales_reps_group_id', self::DEFAULT_GROUP)];
        }
        return array_values(array_filter(array_map('absint', (array) $saved)));
    }

    public static function user_setting($user_id) {
        $value = get_user_meta((int) $user_id, self::USER_META, true);
        return in_array($value, ['yes', 'no'], true) ? $value : '';
    }

    /** Who gets the picker. "Not allowed" on a user beats role and group. */
    public static function can_use($user_id) {
        return self::user_setting($user_id) !== 'no' && self::is_staff($user_id);
    }

    /**
     * Staff: administrators, staff groups, and anyone set to "Allowed". Staff
     * accounts can't be opened, even when their own Client View is turned off.
     */
    public static function is_staff($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !get_userdata($user_id)) {
            return false;
        }
        $staff = user_can($user_id, 'manage_options')
            || self::user_setting($user_id) === 'yes'
            || self::in_staff_group($user_id);
        return (bool) apply_filters('dcu_cv_is_staff', $staff, $user_id);
    }

    private static function in_staff_group($user_id) {
        foreach (self::staff_groups() as $group_id) {
            if (get_post_type($group_id) !== 'groups' || get_post_status($group_id) !== 'publish') {
                continue;
            }
            // LearnDash stores membership in this user meta key.
            if (get_user_meta($user_id, 'learndash_group_users_' . $group_id, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Members only. Staff, admins and anyone who can edit the site are never
     * available, so a visit can't be used to gain access.
     */
    public static function can_view($staff_id, $member_id) {
        $staff_id  = (int) $staff_id;
        $member_id = (int) $member_id;
        if (!$member_id || $staff_id === $member_id || !get_userdata($member_id) || !self::can_use($staff_id)) {
            return false;
        }
        if (self::is_staff($member_id)) {
            return false;
        }
        foreach (['edit_posts', 'list_users', 'edit_users', 'upload_files', 'manage_woocommerce'] as $cap) {
            if (user_can($member_id, $cap)) {
                return false;
            }
        }
        // Hook for limiting a rep to assigned members later.
        return (bool) apply_filters('dcu_cv_can_view_member', true, $staff_id, $member_id);
    }

    /** Search by name, email, username or company. */
    public static function search($staff_id, $term) {
        global $wpdb;
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            $ids = DCU_CV_Log::recent_members($staff_id, 16);
        } else {
            $where = [];
            $args  = [];
            // Every word must match something, so "jane acme" finds Jane at Acme.
            foreach (array_slice(preg_split('/\s+/', $term), 0, 5) as $word) {
                $like    = '%' . $wpdb->esc_like($word) . '%';
                $where[] = "(u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s OR EXISTS (
                    SELECT 1 FROM {$wpdb->usermeta} m WHERE m.user_id = u.ID
                    AND m.meta_key IN ('first_name','last_name','billing_company') AND m.meta_value LIKE %s))";
                array_push($args, $like, $like, $like, $like);
            }
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT u.ID FROM {$wpdb->users} u WHERE " . implode(' AND ', $where) . ' ORDER BY u.display_name LIMIT 60',
                $args
            ));
        }
        $out = [];
        foreach ($ids as $id) {
            if (self::can_view($staff_id, $id)) {
                $out[] = self::describe($id);
            }
            if (count($out) >= 25) {
                break;
            }
        }
        return $out;
    }

    public static function describe($user_id) {
        $user = get_userdata($user_id);
        $name = trim($user->first_name . ' ' . $user->last_name);
        return [
            'id'      => (int) $user_id,
            'name'    => $name !== '' ? $name : $user->display_name,
            'email'   => $user->user_email,
            'company' => (string) get_user_meta($user_id, 'billing_company', true),
        ];
    }
}
