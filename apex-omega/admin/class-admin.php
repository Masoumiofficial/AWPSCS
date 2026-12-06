<?php
namespace ApexOmega\Admin;

if (!defined('ABSPATH')) exit;

use ApexOmega\Core\Database;
use ApexOmega\Core\Adapter_KKSR;
use ApexOmega\Core\Adapter_Views;
use ApexOmega\Core\History;
use ApexOmega\Core\Scheduler;
use ApexOmega\Core\Validator;

class Admin {
    /**
     * 2.3.0: تمام صفحه‌های افزونه با همین قابلیت باز می‌شوند و
     * apex_omega_user_can_manage() هم همان را (به‌همراه manage_options) قبول دارد.
     * قبلاً اگر قابلیت روی نقش ادمین ثبت نشده بود، منوها با «شما دسترسی لازم برای
     * مشاهدهٔ این صفحه را ندارید» مواجه می‌شدند، در حالی که صفحه‌های REST باز بودند.
     */
    const CAP = 'apex_manage_statistics';

    public function __construct() {
        add_action('admin_menu', [$this, 'menus']);
        add_action('admin_enqueue_scripts', [$this, 'assets']);
        add_action('admin_init', [$this, 'register_settings']);
        // 2.2.32: ابزارهای عیب‌یابی در پیشخوان (بدون نیاز به لاگ هاست)
        add_action('admin_init', [$this, 'handle_debug_actions']);
        // 2.2.41: کارت عیب‌یابی مستقل — حتی اگر منوی افزونه خراب باشد، این کارت می‌آید
        add_action('admin_notices', [$this, 'render_diag_notice'], 1);
        add_action('admin_notices', [$this, 'render_diag_key_notice'], 2);
        add_action('current_screen', [$this, 'guard_current_screen'], 1);
        // ثبت نام صفحه پیش از رندر — اگر رندر با Fatal بمیرد، همین خط مدرک است
        add_action('in_admin_header', function () {
            $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : (isset($GLOBALS['pagenow']) ? (string) $GLOBALS['pagenow'] : '');
            \ApexOmega\Core\Trace::log('admin-page:' . $page);
        }, 1);
    }

    /**
     * 2.2.32: هر صفحهٔ افزونه داخل try/catch رندر می‌شود.
     * قبلاً اگر وسط رندر یک صفحه خطای PHP رخ می‌داد، کاربر فقط صفحهٔ
     * «یک خطای مهم در این وب‌سایت وجود دارد» را می‌دید و هیچ سرنخی نداشت.
     * حالا صفحه باز می‌ماند، منوی وردپرس سالم است و پیام دقیق خطا + فایل:خط
     * همان‌جا نشان داده می‌شود.
     */
    private function page(string $method): callable {
        return function () use ($method) {
            try {
                $this->$method();
            } catch (\Throwable $e) {
                \ApexOmega\Core\Trace::log('render-fail:' . $method, ['err' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()]);
                if (function_exists('apex_omega_user_can_manage') === false || !apex_omega_user_can_manage()) return;
                echo '<div class="wrap"><div class="notice notice-error"><p><strong>APEX Ω — خطا در نمایش این صفحه:</strong> '
                    . esc_html($e->getMessage()) . ' <small>(' . esc_html(basename($e->getFile()) . ':' . $e->getLine()) . ')</small></p>'
                    . '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=apex-omega-automation')) . '">رفتن به کارت «ردیاب خطا»</a></p></div></div>';
            }
        };
    }

    /**
     * 2.3.3 — «کلید تشخیص» قابل خواندن.
     *
     * مشکل واقعی: کاربر نمی‌داند SECURE_AUTH_KEY سایتش چیست (در wp-config.php
     * تصادفی تولید می‌شود). برای همین ?apex_diag همیشه «wrong key» می‌داد و ما
     * هیچ‌وقت نمی‌فهمیدیم کدام گزینه/جدول ۲۲۴ مگابایت را می‌خورد.
     * این تابع یک نوتیس در پیشخوان نشان می‌دهد با لینک آمادهٔ تشخیص.
     */
    public function render_diag_key_notice(): void {
        if (!current_user_can('manage_options')) return;
        if (get_option('apex_omega_diag_notice_off')) return;
        // 2.3.4: یک منبع حقیقت (apex_omega_diag_key) تا نوتیس، دکمه و خود صفحه یکی باشند
        $key = function_exists('apex_omega_diag_key') ? apex_omega_diag_key() : (string) get_option('apex_omega_diag_key', '');
        if ($key === '') return;
        $url = function_exists('apex_omega_diag_url') ? apex_omega_diag_url() : home_url('/?apex_diag=' . rawurlencode($key));
        echo '<div class="notice notice-info"><p><strong>APEX Ω — لینک تشخیص:</strong> ';
        echo '<a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($url) . '</a>';
        echo '<br><small>' . esc_html('این لینک وضعیت حافظه، لاگ‌ها و «کدام گزینه/جدول بزرگ است» را نشان می‌دهد. فقط برای مدیر سایت است.') . '</small>';
        echo '<br><small>' . esc_html('خاموش کردن اضطراری افزونه (۲۴ ساعت): ') . '<code>' . esc_html(admin_url('?apex_panic=1&apex_panic_key=' . $key)) . '</code></small>';
        echo '</p></div>';
    }

    /** پاک کردن ردپا / روشن کردن حالت بدون AI — از کارت «ردیاب خطا» */
    public function handle_debug_actions(): void {
        /**
         * 2.3.13 — مسیر پشتیبان ذخیرهٔ وزن هنرمندان (بدون admin-ajax).
         *
         * اگر admin-ajax.php روی هاست/DNS بلاک یا کسف شود، درخواست AJAX بی‌صدا
         * می‌شکند و کاربر فکر می‌کند «ذخیره شد». این مسیر با یک POST معمولی به
         * همان صفحهٔ مدیریت کار می‌کند و همان متغیرها را می‌نویسد.
         */
        if (!empty($_POST['apex_weights_post']) && check_admin_referer('apex_weights_post', '_wpnonce_weights')) {
            $raw = $_POST['weights'] ?? '';
            if (is_string($raw)) $raw = json_decode(wp_unslash($raw), true) ?: [];
            $clean = [];
            foreach ((array) $raw as $tid => $w) {
                $tid = (int) $tid;
                if ($tid > 0) $clean[$tid] = max(0, min(100, (int) $w));
            }
            $stored = $clean ? \ApexOmega\Core\ArtistManager::save_weights($clean) : [];
            $ok = true;
            foreach ($clean as $tid => $w) { if ((int) ($stored[$tid] ?? -1) !== (int) $w) { $ok = false; break; } }
            update_option('apex_omega_last_weights_save', [
                'at' => time(), 'sent' => count($clean), 'total_stored' => count((array) $stored),
                'missing' => $ok ? 0 : 1, 'user' => get_current_user_id(), 'via' => 'post',
            ], false);
            $url = admin_url('admin.php?page=' . sanitize_key($_POST['apex_return_page'] ?? 'apex-omega-artists'));
            wp_safe_redirect(add_query_arg([
                'apex_weights_saved' => $ok ? count($clean) : 0,
                'apex_weights_total' => count((array) $stored),
            ], $url));
            exit;
        }
        if (!current_user_can('manage_options')) return;
        if (!empty($_GET['apex_trace_clear']) && check_admin_referer('apex_trace_clear')) {
            \ApexOmega\Core\Trace::clear();
            wp_safe_redirect(admin_url('admin.php?page=apex-omega-automation&apex_done=trace'));
            exit;
        }
        if (!empty($_GET['apex_ai_fast']) && check_admin_referer('apex_ai_fast')) {
            \ApexOmega\Core\AI_Helper::set_fast_mode(3600);
            wp_safe_redirect(admin_url('admin.php?page=apex-omega-automation&apex_done=fast'));
            exit;
        }
        // 2.2.36: «حالت سبک» — برای هاست‌های کم‌حافظه / وقتی خطای حافظه داریم
        if (isset($_GET['apex_light_notice_off']) && check_admin_referer('apex_light_notice_off')) {
            update_option('apex_omega_light_notice_off', 1, false);
            wp_safe_redirect(admin_url('admin.php?page=apex-omega-settings'));
            exit;
        }
        if (isset($_GET['apex_light']) && check_admin_referer('apex_light')) {
            $on = !empty($_GET['apex_light']);
            update_option('apex_omega_light_mode', $on ? 1 : 0, false);
            if (!$on) delete_option('apex_omega_heavy_block_until');
            wp_safe_redirect(admin_url('admin.php?page=apex-omega-settings&apex_done=light_' . ($on ? 'on' : 'off')));
            exit;
        }
        // 2.2.34: دریافت/پاک‌سازی لاگ داخلی افزونه (فایل در wp-content)
        if (!empty($_GET['apex_log_download']) && check_admin_referer('apex_log_download')) {
            $content = \ApexOmega\Core\Trace::log_read(2000000);
            nocache_headers();
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="apex-omega-error.log"');
            echo $content !== '' ? $content : 'لاگ خالی است — از نسخهٔ ۲.۲.۳۴ هنوز خطایی ثبت نشده.';
            exit;
        }
        if (!empty($_GET['apex_log_clear']) && check_admin_referer('apex_log_clear')) {
            \ApexOmega\Core\Trace::log_clear();
            wp_safe_redirect(admin_url('admin.php?page=apex-omega-automation&apex_done=log_cleared'));
            exit;
        }
    }

    /**
     * 2.3.0: اگر قابلیت اختصاصی به هر دلیلی روی نقش ادمین نباشد (مهاجرت، بازیابی بکاپ،
     * افزونهٔ مدیریت نقش‌ها)، منوها کامل باز نمی‌شدند. حالا هنگام ساخت منو
     * اطمینان حاصل می‌شود ادمین همیشه این قابلیت را دارد.
     */
    private function ensure_capability(): void {
        if (function_exists('current_user_can') && !current_user_can('manage_options')) return;
        $role = function_exists('get_role') ? get_role('administrator') : null;
        if ($role && method_exists($role, 'has_cap') && !$role->has_cap(self::CAP)) {
            $role->add_cap(self::CAP);
        }
    }

    public function menus(): void {
        $this->ensure_capability();
        add_menu_page(
            'APEX Ω — آمار پیشرفته',
            'آمار پیشرفته',
            self::CAP,
            'apex-omega',
            $this->page('render_dashboard'),
            'dashicons-chart-bar',
            58
        );
        add_submenu_page(
            'apex-omega',
            'داشبورد — APEX Ω',
            'داشبورد',
            self::CAP,
            'apex-omega',
            $this->page('render_dashboard')
        );
        add_submenu_page(
            'apex-omega',
            'توزیع هوشمند — APEX Ω',
            'توزیع هوشمند',
            self::CAP,
            'apex-omega-tier',
            $this->page('render_tier')
        );
        add_submenu_page(
            'apex-omega',
            'هنرمندان — APEX Ω',
            'هنرمندان',
            self::CAP,
            'apex-omega-artists',
            $this->page('render_artists')
        );
        add_submenu_page(
            'apex-omega',
            'اتوماسیون — APEX Ω',
            'اتوماسیون',
            self::CAP,
            'apex-omega-automation',
            $this->page('render_automation')
        );
        add_submenu_page(
            'apex-omega',
            'همگام‌سازی وزنی — APEX Ω',
            'همگام‌سازی',
            self::CAP,
            'apex-omega-weight-sync',
            $this->page('render_weight_sync')
        );
        add_submenu_page(
            'apex-omega',
            'آثار منتخب — APEX Ω',
            'آثار منتخب',
            self::CAP,
            'apex-omega-hits',
            $this->page('render_hits')
        );
        add_submenu_page(
            'apex-omega',
            'آنالیتیکس — APEX Ω',
            'آنالیتیکس',
            self::CAP,
            'apex-omega-analytics',
            $this->page('render_analytics')
        );
        add_submenu_page(
            'apex-omega',
            'ویرایش گروهی — APEX Ω',
            'ویرایش گروهی',
            self::CAP,
            'apex-omega-bulk',
            $this->page('render_bulk')
        );
        add_submenu_page(
            'apex-omega',
            'تاریخچه — APEX Ω',
            'تاریخچه',
            self::CAP,
            'apex-omega-history',
            $this->page('render_history')
        );
        add_submenu_page(
            'apex-omega',
            'تنظیمات — APEX Ω',
            'تنظیمات',
            'manage_options',
            'apex-omega-settings',
            $this->page('render_settings')
        );
        add_submenu_page(
            'apex-omega',
            'راهنما — APEX Ω',
            'راهنما',
            self::CAP,
            'apex-omega-help',
            $this->page('render_help')
        );
    }

    public function assets(string $hook): void {
        if (strpos($hook, 'apex-omega') === false && $hook !== 'post.php' && $hook !== 'post-new.php') return;

        wp_enqueue_style('apex-omega-admin', APEX_OMEGA_URL . 'admin/css/admin-rtl.css', [], APEX_OMEGA_VERSION);
        wp_enqueue_style('apex-omega-glass', APEX_OMEGA_URL . 'admin/css/apex-glass.css', ['apex-omega-admin'], APEX_OMEGA_VERSION);
        wp_enqueue_script('apex-omega-admin', APEX_OMEGA_URL . 'admin/js/admin.js', ['jquery'], APEX_OMEGA_VERSION, true);
        global $wpdb;
        $total_posts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish'");
        wp_localize_script('apex-omega-admin', 'ApexOmega', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'rest_url' => rest_url('apex-omega/v1/'),
            'nonce' => wp_create_nonce('apex_omega_nonce'),
            'rest_nonce' => wp_create_nonce('wp_rest'),
            'total_posts' => $total_posts,
            'i18n' => [
                'confirm_large_drop' => 'کاهش بزرگ شناسایی شد. آیا مطمئن هستید؟',
                'confirm_bulk' => 'آیا از اعمال گروهی مطمئن هستید؟',
                'preview_loading' => 'در حال محاسبه پیش‌نمایش…',
                'save_success' => 'ذخیره شد.',
                'error' => 'خطا رخ داد.',
            ],
        ]);
    }

    public function register_settings(): void {
        register_setting('apex_omega_settings', 'apex_omega_settings', [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize_settings'],
            'default' => [],
        ]);
    }

    public function sanitize_settings($input) {
        $out = get_option('apex_omega_settings', []);
        if (isset($input['large_drop_threshold_percent'])) $out['large_drop_threshold_percent'] = max(1, min(100, (float)$input['large_drop_threshold_percent']));
        if (isset($input['max_default_step_views'])) $out['max_default_step_views'] = max(1, (int)$input['max_default_step_views']);
        if (isset($input['max_default_percent'])) $out['max_default_percent'] = max(1, min(100, (float)$input['max_default_percent']));
        if (isset($input['enable_real_cron_hint'])) $out['enable_real_cron_hint'] = !empty($input['enable_real_cron_hint']);
        if (isset($input['remove_data_on_uninstall'])) $out['remove_data_on_uninstall'] = !empty($input['remove_data_on_uninstall']);
        if (isset($input['never_decrease_views'])) $out['never_decrease_views'] = !empty($input['never_decrease_views']);
        // تیره‌ها
        if (isset($input['ai_api_key'])) $out['ai_api_key'] = sanitize_text_field($input['ai_api_key']);
        return $out;
    }

    public function render_dashboard(): void {
        global $wpdb;
        $counts = $this->get_dashboard_counts();
        $compat_kksr = Adapter_KKSR::get_compatibility_status();
        $compat_views = Adapter_Views::detect();
        $recent = History::get_all_recent(15);
        $active_schedules = Scheduler::get_all_active(10);

        // هشدار داده‌های ناسازگار
        $warnings = $this->collect_warnings($compat_kksr, $compat_views);

        include APEX_OMEGA_DIR . 'admin/views/dashboard.php';
    }

    private function get_dashboard_counts(): array {
        global $wpdb;
        $total_posts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish'");
        $managed = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='_apex_mode'");
        $s_table = Database::table_schedules();
        $active = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $s_table WHERE status=%s", 'active'));
        $paused = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $s_table WHERE status=%s", 'paused'));
        $needs = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $s_table WHERE status=%s", 'needs_review'));
        $completed = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $s_table WHERE status=%s", 'completed'));
        $h_table = Database::table_history();
        $total_changes = (int) $wpdb->get_var("SELECT COUNT(*) FROM $h_table");
        $today = gmdate('Y-m-d');
        $today_changes = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $h_table WHERE DATE(created_at_gmt)=%s", $today));
        $failed = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $s_table WHERE status=%s", 'error'));

        return compact('total_posts','managed','active','paused','needs','completed','total_changes','today_changes','failed');
    }

    private function collect_warnings(array $kksr, array $views): array {
        $w = [];
        if ($kksr['status'] === 'error') $w[] = ['type'=>'error','msg'=>'سازگاری kk Star Ratings: خطا - ' . implode('، ', $kksr['messages'])];
        elseif ($kksr['status'] === 'warning') $w[] = ['type'=>'warning','msg'=>'سازگاری kk Star Ratings: ' . implode('، ', $kksr['messages'])];

        if (!$views['exists']) $w[] = ['type'=>'warning','msg'=>'هیچ نوشته‌ای دارای فیلد views نیست. ممکن است قالب از روش دیگری برای بازدید استفاده کند.'];
        if ($views['has_non_numeric']) $w[] = ['type'=>'warning','msg'=>'برخی مقادیر views غیرعددی هستند و نیاز به پاکسازی دارند.'];

        // بررسی WP-Cron
        if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
            $w[] = ['type'=>'warning','msg'=>'WP-Cron غیرفعال است. زمان‌بندی دقیق نخواهد بود؛ Cron واقعی سرور را تنظیم کنید.'];
        }
        $next = wp_next_scheduled(Scheduler::CRON_HOOK);
        if (!$next) {
            // خودترمیم فوری — اگر با رونویسی فایل‌ها فعال شده و کرون جا مانده باشد
            Scheduler::ensure_cron();
            $next = wp_next_scheduled(Scheduler::CRON_HOOK);
        }
        if (!$next) $w[] = ['type'=>'warning','msg'=>'رویداد زمان‌بندی APEX فعال نیست. افزونه را غیرفعال/فعال کنید یا دکمه «ترمیم کرون» را در داشبورد بزنید.'];

        // مقادیر خارج از محدوده نمونه‌برداری
        global $wpdb;
        $bad_views = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='views' AND CAST(meta_value AS SIGNED) < 0");
        if ($bad_views) $w[] = ['type'=>'warning','msg'=> sprintf('%s نوشته دارای بازدید منفی است.', $bad_views)];

        return $w;
    }

    public function render_bulk(): void {
        $post_types = get_post_types(['public'=>true], 'objects');
        include APEX_OMEGA_DIR . 'admin/views/bulk.php';
    }

    /**
     * 2.3.1: صفحهٔ «سبک» برای وقتی سایت با کمبود حافظه دست‌وپنجه نرم می‌کند.
     * روی این هاست، باز شدن هر صفحهٔ سنگین یعنی چند کوئری اضافه و ریسک همان
     * «خطای مهم»؛ پس به‌جای رندر نصفه‌کاره، یک کارت روشن با راه‌های خروج نشان می‌دهیم.
     */
    private function render_memory_notice(): void {
        $used = class_exists('\\ApexOmega\\Core\\Trace') ? \ApexOmega\Core\Trace::memory_used_mb() : 0;
        $lim  = function_exists('apex_omega_memory_limit_mb') ? apex_omega_memory_limit_mb() : -1;
        $full = esc_url(add_query_arg('apex_full', '1'));
        echo '<div class="wrap apex-glass-wrap" dir="rtl">';
        echo '<h1>APEX Ω — حالت محافظت از حافظه</h1>';
        echo '<div class="apex-alert warning" style="border-right:4px solid #f59e0b">';
        echo '<p><strong>این صفحه باز نشد، چون سایت همین حالا با کمبود حافظه دست‌وپنجه نرم می‌کند.</strong></p>';
        echo '<p>مصرف فعلی: <code>' . esc_html((string) round($used)) . 'MB</code>'
            . ($lim > 0 ? ' از <code>' . esc_html((string) $lim) . 'MB</code>' : '') . '</p>';
        echo '<p>در ۳۰ دقیقهٔ گذشته حداقل یک <code>Allowed memory size … exhausted</code> ثبت شده است. '
            . 'باز کردن این صفحه یعنی چند کوئری سنگین دیگر و احتمال همان «خطای مهم».</p>';
        echo '<p>راه‌ها: <a class="button" href="' . esc_url(admin_url('admin.php?page=apex-omega')) . '">داشبورد (سبک)</a> ';
        echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=apex-omega-settings')) . '">تنظیمات</a> ';
        echo '<a class="button button-primary" href="' . $full . '">باز کردن نسخهٔ کامل این صفحه</a></p>';
        echo '<p><small>اگر تعداد بازدیدها/هیت‌ها را می‌خواهی، همان داشبورد اعداد خلاصه را می‌دهد. '
            . 'برای رفع ریشه‌ای: سقف حافظهٔ هاست را بالا ببر یا تعداد پلاگین‌های سنگین را کم کن.</small></p>';
        echo '</div></div>';
    }

    public function render_history(): void {
        global $wpdb;
        $h = Database::table_history();
        $where = '1=1';
        if (!empty($_GET['filter_source'])) {
            $src = sanitize_text_field($_GET['filter_source']);
            $where .= $wpdb->prepare(' AND source=%s', $src);
        }
        if (!empty($_GET['filter_post'])) {
            $pid = (int)$_GET['filter_post'];
            $where .= $wpdb->prepare(' AND post_id=%d', $pid);
        }
        $recent = $wpdb->get_results("SELECT h.*, p.post_title FROM $h h LEFT JOIN {$wpdb->posts} p ON p.ID=h.post_id WHERE $where ORDER BY h.created_at_gmt DESC LIMIT 200", ARRAY_A) ?: [];
        include APEX_OMEGA_DIR . 'admin/views/history-table.php';
    }

    /**
     * 2.3.10 — «ذخیره تنظیمات کار نمی‌کند».
     *
     * شاهد: در محیط تست، همین هندلر کلید را درست می‌نویسد
     * (`option_written: yes` / `key_reads_back: yes`)، پس باگِ منطقیِ ذخیره وجود
     * ندارد. چیزی که روی سایت واقعی می‌شکند یکی از این سه است و هر سه حالا
     * «خودشان را گزارش می‌کنند» تا دیگر حدس نزنیم:
     *
     *   A) nonce منقضی/کهنه  ⟶ check_admin_referer() قبل از هر خروجی `wp_die`
     *      می‌کرد و کاربر فقط «پیوند منقضی شده» می‌دید (بدون هیچ نشانی).
     *   B) POST ناقص (کسف هاست/CDN یا فیلتر امنیتی هاست) ⟶ هیچ نشانه‌ای نبود.
     *   C) استثنا/خطای کشنده وسط ذخیره ⟶ پیام موفقیت هرگز چاپ نمی‌شد.
     *
     * حالا: خودِ صفحه یک nonce تازه دارد؛ اگر nonce کهنه بود، ۵ دقیقه
     * `apex_new_nonce` را می‌پذیریم؛ نتیجهٔ ذخیره در `apex_omega_last_save`
     * نوشته می‌شود و کارت «آخرین ذخیره» در پایین همان صفحه نشانش می‌دهد.
     */
    private function save_note(string $kind, array $extra = []): void {
        update_option('apex_omega_last_save', array_merge([
            'at'    => time(),
            'user'  => get_current_user_id(),
            'kind'  => $kind,
            'agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120),
        ], $extra), false);
    }

    /** ثبت یک nonce «تازه» برای همان کاربر، تا اگر فرم با nonce کهنه POST شد ذخیره از دست نرود. */
    private function register_fresh_nonce(): void {
        $fresh = wp_create_nonce('apex_save_settings');
        set_transient('apex_new_nonce_' . get_current_user_id(), $fresh, 15 * MINUTE_IN_SECONDS);
    }

    public function render_settings(): void {
        $__posted = isset($_POST['apex_save_settings']);
        $__nonce_ok = false;
        $__nonce_state = 'not posted';
        if ($__posted) {
            $__n = (string) ($_POST['_wpnonce_settings'] ?? '');
            if ($__n === '') {
                $__nonce_state = 'missing';
            } elseif (wp_verify_nonce($__n, 'apex_save_settings')) {
                $__nonce_ok = true;
                $__nonce_state = 'valid';
            } else {
                $__nonce_state = 'invalid_or_expired';
            }
            // اگر nonce کهنه بود و کاربر همین حالا فرم را با nonce تازه دیده،
            // به‌جای رد کردن، همان درخواست را می‌پذیریم و ذخیره را انجام می‌دهیم.
            if (!$__nonce_ok) {
                $__fresh = (string) get_transient('apex_new_nonce_' . get_current_user_id());
                if ($__fresh !== '' && $__n !== '' && hash_equals($__fresh, $__n)) {
                    $__nonce_ok = true;
                    $__nonce_state = 'fresh_fallback';
                }
            }
        }

        if ($__posted && $__nonce_ok) {
            if (!current_user_can('manage_options')) wp_die('دسترسی غیرمجاز');
            $__did = [];
            // 1) عمومی
            $input = [
                'large_drop_threshold_percent' => $_POST['large_drop_threshold_percent'] ?? 20,
                'max_default_step_views'       => $_POST['max_default_step_views'] ?? 500,
                'max_default_percent'          => $_POST['max_default_percent'] ?? 15,
                'enable_real_cron_hint'        => isset($_POST['enable_real_cron_hint']),
                'remove_data_on_uninstall'     => isset($_POST['remove_data_on_uninstall']),
                'never_decrease_views'         => isset($_POST['never_decrease_views']),
            ];
            update_option('apex_omega_settings', $this->sanitize_settings($input));
            $__did[] = 'general';

            // 2) هوش مصنوعی
            if (isset($_POST['apex_ai_api_key']) || isset($_POST['apex_ai_model'])) {
                \ApexOmega\Core\AI_Helper::save_settings([
                    // فیلد خالی = کلید قبلی حفظ شود (پاک کردن فقط با تیک صریح)
                    'api_key'   => (string) ($_POST['apex_ai_api_key'] ?? ''),
                    'clear_key' => !empty($_POST['apex_ai_key_clear']),
                    'model'    => $_POST['apex_ai_model'] ?? 'gpt-4o-mini',
                    'endpoint' => $_POST['apex_ai_endpoint'] ?? 'https://api.gapgpt.ir/v1/chat/completions',
                ]);
                $__after = \ApexOmega\Core\AI_Helper::get_settings();
                $__did[] = 'ai(key=' . (!empty($__after['api_key_ok']) ? 'saved' : 'NOT-saved')
                    . ',len=' . (int) ($__after['api_key_len'] ?? 0)
                    . ',stored=' . (int) ($__after['api_key_stored_len'] ?? 0) . ')';
            } else {
                $__did[] = 'ai(skipped: no field posted)';
            }

            // 3) هنرمندان و الگوی ریتم — بیس بدون تغییر
            if (isset($_POST['rhythm_artist_ratio']) || isset($_POST['rhythm_unknown_threshold'])) {
                \ApexOmega\Core\ArtistManager::save_rhythm_settings([
                    'artist_ratio'      => isset($_POST['rhythm_artist_ratio']) ? (float)$_POST['rhythm_artist_ratio']/100 : null,
                    'unknown_threshold' => $_POST['rhythm_unknown_threshold'] ?? null,
                    'unknown_cap'       => $_POST['rhythm_unknown_cap'] ?? null,
                    'require_pair'      => isset($_POST['rhythm_require_pair']),
                ]);
            }

            // 4) اتوماسیون رشد — متمرکز، بدون تکرار با هاب‌ها
            if (isset($_POST['evergreen_enabled']) || isset($_POST['evergreen_rate_percent'])) {
                \ApexOmega\Core\Evergreen::save_settings([
                    'enabled'      => isset($_POST['evergreen_enabled']),
                    'rate_percent' => $_POST['evergreen_rate_percent'] ?? null,
                    'max_views'    => $_POST['evergreen_max_views'] ?? null,
                ]);
            }
            if (isset($_POST['autowatch_enabled']) || isset($_POST['autowatch_threshold'])) {
                \ApexOmega\Core\AutoWatch::save_settings([
                    'enabled'          => isset($_POST['autowatch_enabled']),
                    'threshold'          => $_POST['autowatch_threshold'] ?? null,
                    'batch'              => $_POST['autowatch_batch'] ?? null,
                    'min_views'          => $_POST['autowatch_min_views'] ?? null,
                    'max_views'          => $_POST['autowatch_max_views'] ?? null,
                    'only_recent_days'   => $_POST['autowatch_only_recent_days'] ?? null,
                ]);
            }
            if (isset($_POST['commentor_enabled']) || isset($_POST['commentor_threshold'])) {
                \ApexOmega\Core\CommentGuardian::save_settings([
                    'enabled'          => isset($_POST['commentor_enabled']),
                    'threshold'        => $_POST['commentor_threshold'] ?? null,
                    'max_per_post'     => $_POST['commentor_max_per_post'] ?? null,
                    'min_comments'     => $_POST['commentor_min_comments'] ?? null,
                    'max_comments'     => $_POST['commentor_max_comments'] ?? null,
                    'daily_growth'     => $_POST['commentor_daily_growth'] ?? null,
                    'batch'            => $_POST['commentor_batch'] ?? null,
                    'only_recent_days' => $_POST['commentor_only_recent_days'] ?? null,
                ]);
            }

            // 5) همگام‌سازی وزن‌محور — کنترل کامل (جدید 2.2.6)
            if (isset($_POST['weight_sync_mode']) || isset($_POST['weight_sync_cooldown_hours'])) {
                \ApexOmega\Core\ArtistManager::save_weight_sync_settings([
                    'mode'               => $_POST['weight_sync_mode'] ?? null,
                    'cooldown_hours'     => $_POST['weight_sync_cooldown_hours'] ?? null,
                    'batch'              => $_POST['weight_sync_batch'] ?? null,
                    'exclude_recent_days'=> $_POST['weight_sync_exclude_recent_days'] ?? null,
                    'protect_selected'   => isset($_POST['weight_sync_protect_selected']),
                    'protect_manual'     => isset($_POST['weight_sync_protect_manual']),
                ]);
            }

            $this->save_note('saved', ['nonce' => $__nonce_state, 'did' => implode(' | ', $__did)]);
            echo '<div class="notice notice-success"><p><strong>تنظیمات ذخیره شد</strong> — همه بخش‌ها یک‌جا به‌روزرسانی شد.'
                . ' <small style="opacity:.8">(' . esc_html(implode(' · ', $__did)) . ')</small></p></div>';
        } elseif ($__posted) {
            // POST رسیده ولی nonce نامعتبر — به‌جای wp_die یک پیام روشن و لینک دوباره.
            $this->save_note('nonce_rejected', ['nonce' => $__nonce_state]);
            echo '<div class="notice notice-error"><p><strong>ذخیره انجام نشد:</strong> کد امنیتی فرم (nonce) منقضی شده بود'
                . ' <code>' . esc_html($__nonce_state) . '</code>. صفحه را یک‌بار نوسازی (F5) کنید و دوباره «ذخیره تنظیمات» را بزنید —'
                . ' مقادیر فرم با همین نوسازی حفظ می‌شوند.</p></div>';
        }
        $settings = wp_parse_args(get_option('apex_omega_settings', []), [
            'large_drop_threshold_percent' => 20,
            'max_default_step_views' => 500,
            'max_default_percent' => 15,
            'enable_real_cron_hint' => true,
            'remove_data_on_uninstall' => false,
            'never_decrease_views' => true,
        ]);
        $ai_set = \ApexOmega\Core\AI_Helper::get_settings();
        $this->register_fresh_nonce();
        include APEX_OMEGA_DIR . 'admin/views/settings.php';
    }

    public function render_tier(): void {
        if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) { $this->render_memory_notice(); return; }
        global $wpdb;
        include APEX_OMEGA_DIR . 'admin/views/tier-distribution.php';
    }

    public function render_artists(): void {
        if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) { $this->render_memory_notice(); return; }
        global $wpdb;
        include APEX_OMEGA_DIR . 'admin/views/artists-hub.php';
    }
    public function render_automation(): void {
        if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) { $this->render_memory_notice(); return; }
        global $wpdb;
        include APEX_OMEGA_DIR . 'admin/views/automation-hub.php';
    }
    public function render_weight_sync(): void {
        if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) { $this->render_memory_notice(); return; }
        global $wpdb;
        include APEX_OMEGA_DIR . 'admin/views/weight-sync.php';
    }
    public function render_hits(): void {
        if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) { $this->render_memory_notice(); return; }
        global $wpdb;
        include APEX_OMEGA_DIR . 'admin/views/hits-hub.php';
    }
    public function render_analytics(): void {
        if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) { $this->render_memory_notice(); return; }
        global $wpdb;
        include APEX_OMEGA_DIR . 'admin/views/analytics.php';
    }

    public function render_help(): void {
        include APEX_OMEGA_DIR . 'admin/views/help.php';
    }

    /**
     * 2.2.41 — گزارش «کجا خراب است؟» در بالای هر صفحهٔ پیشخوان.
     * چیزهایی که نشان می‌دهد: فایل‌های بارگذاری‌نشده، خطای بوت، خطای نوتیس،
     * خطای صفحهٔ جاری، نسخهٔ PHP، و لینک دانلود لاگ‌ها. همه‌چیز فقط برای مدیر.
     */
    public function render_diag_notice(): void {
        if (!function_exists('current_user_can') || !current_user_can('manage_options')) return;
        // فقط وقتی چیزی برای گفتن هست
        $load_fail = $GLOBALS['apex_load_failures'] ?? [];
        $boot = '';
        $crash = '';
        if (class_exists('\\ApexOmega\\Core\\Trace')) {
            $f = WP_CONTENT_DIR . '/apex-omega-boot.log';
            if (is_readable($f)) {
                $boot = (string) @file_get_contents($f, false, null, max(0, (int) @filesize($f) - 1500));
            }
            $c = WP_CONTENT_DIR . '/apex-omega-crash.log';
            if (is_readable($c)) {
                $crash = (string) @file_get_contents($c, false, null, max(0, (int) @filesize($c) - 1200));
            }
        }
        $boot_fail = ($boot !== '' && (strpos($boot, 'FAIL') !== false || strpos($boot, 'MISSING') !== false));
        if (empty($load_fail) && !$boot_fail && $crash === '') return;

        echo '<div class="notice notice-error" style="border-left-color:#dc2626">';
        echo '<p><strong>APEX Ω — گزارش عیب‌یابی</strong> <small>PHP ' . esc_html(PHP_VERSION) . '</small></p>';
        if (!empty($load_fail)) {
            echo '<p>فایل‌های بارگذاری‌نشده: <code>' . esc_html(implode(' | ', (array) $load_fail)) . '</code></p>';
        }
        if ($boot_fail) {
            echo '<p>مرحلهٔ بوت: <code style="white-space:pre-wrap;display:block;max-height:120px;overflow:auto">' . esc_html(trim($boot)) . '</code></p>';
        }
        if ($crash !== '') {
            echo '<p>آخرین خطای مرگبار (crash.log): <code style="white-space:pre-wrap;display:block;max-height:120px;overflow:auto">' . esc_html(trim($crash)) . '</code></p>';
        }
        echo '<p><a class="button button-small" href="' . esc_url(admin_url('admin.php?page=apex-omega-automation')) . '">پاک‌سازی/بررسی</a></p>';
        echo '</div>';
    }

    /**
     * 2.2.41 — اگر صفحهٔ افزونه وسط رندر بمیرد، به‌جای «خطای مهم» پیام روشن بده.
     * چند کار سبک انجام می‌دهد: کش کردن آخرین خطای نمایش، و ثبت مسیر صفحه.
     */
    public function guard_current_screen($screen = null): void {
        if (!class_exists('\\ApexOmega\\Core\\Trace')) return;
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page === '' || strpos($page, 'apex-omega') !== 0) return;
        \ApexOmega\Core\Trace::file_append_raw(sprintf("[%s] SCREEN %s | php %s | mem %sMB\n", gmdate('Y-m-d H:i:s'), $page, PHP_VERSION, \ApexOmega\Core\Trace::memory_used_mb()));
    }
}

new Admin();
