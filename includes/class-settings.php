<?php
/**
 * Settings > Client View: who has access, the 4Ls option, and the visit log.
 */
if (!defined('ABSPATH')) {
    exit;
}

class DCU_CV_Settings {
    public static function boot() {
        if (!is_admin()) {
            return;
        }
        add_action('admin_menu', function () {
            add_options_page('Client View', 'Client View', 'manage_options', 'dcu-client-view', [__CLASS__, 'render']);
        });
        add_action('admin_init', function () {
            register_setting('dcu_cv', DCU_CV_Access::GROUPS_OPTION, [
                'type'              => 'array',
                'sanitize_callback' => function ($v) {
                    return array_values(array_filter(array_map('absint', (array) $v)));
                },
            ]);
            register_setting('dcu_cv', DCU_CV_Guard::FEEDBACK_OPTION, ['type' => 'boolean', 'sanitize_callback' => 'absint']);
        });
    }

    private static function name($id) {
        $user = get_userdata($id);
        return $user ? $user->display_name . ' (' . $user->user_email . ')' : 'Deleted user ' . (int) $id;
    }

    public static function render() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $groups   = get_posts(['post_type' => 'groups', 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC']);
        $selected = DCU_CV_Access::staff_groups();
        ?>
        <div class="wrap">
            <h1>Client View</h1>
            <p>Administrators and the groups checked below get a "View as client" button on the front end. They can open any member who is not staff. Visits are view only and end after 2 hours.</p>
            <p>To allow or block one person, edit them under <a href="<?php echo esc_url(admin_url('users.php')); ?>">Users</a> and change <strong>Client View</strong>. To change several, check them in the Users list and use Bulk actions. That setting beats the groups below.</p>
            <form method="post" action="options.php">
                <?php settings_fields('dcu_cv'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">Staff groups</th>
                        <td>
                            <input type="hidden" name="<?php echo esc_attr(DCU_CV_Access::GROUPS_OPTION); ?>[]" value="0">
                            <?php foreach ($groups as $g) : ?>
                                <label style="display:block;margin-bottom:6px"><input type="checkbox" name="<?php echo esc_attr(DCU_CV_Access::GROUPS_OPTION); ?>[]" value="<?php echo (int) $g->ID; ?>" <?php checked(in_array((int) $g->ID, $selected, true)); ?>> <?php echo esc_html($g->post_title); ?></label>
                            <?php endforeach; ?>
                            <p class="description">Check employee groups only. Everyone in a checked group can open member accounts.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">4Ls feedback</th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr(DCU_CV_Guard::FEEDBACK_OPTION); ?>" value="1" <?php checked(get_option(DCU_CV_Guard::FEEDBACK_OPTION)); ?>> Let staff send 4Ls feedback for the member during a visit</label>
                            <p class="description">The feedback is saved to the member. The log below shows which staff member sent it.</p></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <h2>Latest visits</h2>
            <table class="widefat striped">
                <thead><tr><th>When</th><th>Staff</th><th>Member</th><th>Event</th><th>Detail</th></tr></thead>
                <tbody>
                <?php foreach (DCU_CV_Log::latest() as $row) : ?>
                    <tr>
                        <td><?php echo esc_html(get_date_from_gmt($row->created_at, 'M j, Y g:i a')); ?></td>
                        <td><?php echo esc_html(self::name($row->staff_id)); ?></td>
                        <td><?php echo esc_html(self::name($row->member_id)); ?></td>
                        <td><?php echo esc_html($row->event); ?></td>
                        <td><?php echo esc_html($row->detail); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
