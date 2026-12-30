<?php
/**
 * The picker and the "Viewing as" bar. Loads on theme pages and inside the DCU
 * dashboard, which replaces the theme and has its own hooks.
 */
if (!defined('ABSPATH')) {
    exit;
}

class DCU_CV_Frontend {
    private static $printed = false;

    public static function boot() {
        if (!DCU_CV_Visit::staff_id() || is_admin()) {
            return;
        }
        add_action('wp_enqueue_scripts', function () {
            wp_enqueue_style('dcu-client-view', DCU_CV_URL . 'assets/client-view.css', [], DCU_CV_VERSION);
            wp_enqueue_script('dcu-client-view', DCU_CV_URL . 'assets/client-view.js', [], DCU_CV_VERSION, true);
        });
        add_action('wp_footer', [__CLASS__, 'render'], 5);

        add_action('dcu_hs_spa_head', function () {
            echo '<link rel="stylesheet" href="' . esc_url(DCU_CV_URL . 'assets/client-view.css?v=' . DCU_CV_VERSION) . '">' . "\n";
        });
        add_action('dcu_hs_spa_footer', function () {
            self::render();
            echo '<script src="' . esc_url(DCU_CV_URL . 'assets/client-view.js?v=' . DCU_CV_VERSION) . '" defer></script>' . "\n";
        });
    }

    public static function render() {
        if (self::$printed) {
            return;
        }
        self::$printed = true;
        $viewing = DCU_CV_Visit::active();
        ?>
        <div id="dcu-cv" data-url="<?php echo esc_url(home_url('/')); ?>" data-key="<?php echo esc_attr(DCU_CV_Visit::key()); ?>"
            <?php if ($viewing) : ?>data-seconds="<?php echo esc_attr(max(0, DCU_CV_Visit::expires() - time())); ?>"<?php endif; ?>>
            <?php if ($viewing) : $m = DCU_CV_Access::describe(DCU_CV_Visit::member_id()); ?>
                <div class="dcu-cv-bar" role="region" aria-label="Client View">
                    <div class="dcu-cv-who">
                        <strong>Viewing as <?php echo esc_html($m['name']); ?></strong>
                        <span><?php echo esc_html(implode(' | ', array_filter([$m['company'], $m['email'], 'Changes save to this account']))); ?></span>
                    </div>
                    <div class="dcu-cv-actions">
                        <button type="button" class="dcu-cv-btn" data-dcu-cv-open>Switch client</button>
                        <a class="dcu-cv-btn dcu-cv-btn-main" href="<?php echo esc_url(DCU_CV_Visit::end_url()); ?>">Return to my account</a>
                    </div>
                </div>
            <?php else : ?>
                <button type="button" class="dcu-cv-launch" data-dcu-cv-open>View as client</button>
            <?php endif; ?>
            <dialog class="dcu-cv-dialog" aria-labelledby="dcu-cv-title">
                <div class="dcu-cv-head">
                    <h2 id="dcu-cv-title">View as client</h2>
                    <button type="button" class="dcu-cv-close" data-dcu-cv-close>Close</button>
                </div>
                <label for="dcu-cv-search">Name, company or email</label>
                <input id="dcu-cv-search" type="search" autocomplete="off" role="combobox" aria-expanded="true"
                    aria-controls="dcu-cv-list" aria-autocomplete="list">
                <p class="dcu-cv-status" aria-live="polite"></p>
                <ul id="dcu-cv-list" role="listbox" aria-label="Clients"></ul>
            </dialog>
            <form method="post" action="<?php echo esc_url(home_url('/')); ?>" hidden>
                <input type="hidden" name="dcu_cv" value="start">
                <input type="hidden" name="dcu_cv_key" value="<?php echo esc_attr(DCU_CV_Visit::key()); ?>">
                <input type="hidden" name="member" value="">
            </form>
        </div>
        <?php
    }
}
