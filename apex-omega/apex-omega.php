<?php
/**
 * Plugin Name:       APEX Ω — Advanced WordPress Statistics Control System
 * Plugin URI:        https://etehadwp.com/plugins/apex-omega
 * Description:       مدیریت دقیق، امن و زمان‌بندی‌شده آمار بازدید، امتیاز ستاره‌ای و آراء آهنگ‌ها با سازگاری کامل با kk Star Ratings. کنترل نوسان، تاریخچه کامل و بازگردانی هوشمند.
 * Version:           2.2.39
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            اتحاد وردپرس | EtehadWP
 * Author URI:        https://etehadwp.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       apex-omega
 * Domain Path:       /languages
 * Tags:              statistics, views, kksr, scheduling, music
 */

if (!defined('ABSPATH')) {
    http_response_code(404);
    exit;
}

define('APEX_OMEGA_VERSION', '2.2.39');define('APEX_OMEGA_FILE', __FILE__);
define('APEX_OMEGA_DIR', plugin_dir_path(__FILE__));
define('APEX_OMEGA_URL', plugin_dir_url(__FILE__));
define('APEX_OMEGA_BASENAME', plugin_basename(__FILE__));
define('APEX_OMEGA_MIN_PHP', '7.4');
define('APEX_OMEGA_MIN_WP', '5.8');

// PHP version check
if (version_compare(PHP_VERSION, APEX_OMEGA_MIN_PHP, '<')) {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-error"><p>' . esc_html__('APEX Ω نیاز به PHP 7.4 یا بالاتر دارد.', 'apex-omega') . '</p></div>';
    });
    return;
}

/**
 * ── محافظ «خطای مهم در این وب‌سایت» ──────────────────────────────────────────
 * هر Fatal error (کمبود حافظه، تابع ناموجود، محدودیت هاست، باگ ناشناخته) در فایل
 * جداگانهٔ محافظ ثبت می‌شود. اگر ۳ بار در ۱۰ دقیقه رخ دهد، افزونه خودش را برای
 * ۳۰ دقیقه غیرفعال می‌کند و ادمین با یک کلیک (یا خودکار) دوباره روشن می‌شود —
 * سایت هرگز برای ساعت‌ها با صفحهٔ خطا نمی‌ماند.
 */
if (!function_exists('apex_omega_fatal_guard')) {
    function apex_omega_fatal_guard(): void {
        static $done = false;
        if ($done) return;
        $done = true;
        register_shutdown_function(function () {
            $e = error_get_last();
            if (!$e) return;
            if (!in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) return;
            $msg = (string)($e['message'] ?? '');
            $file = (string)($e['file'] ?? '');
            // 2.2.34: روی هاست‌های واقعی Fatal معمولاً در wp-includes/class-wpdb.php یا
            // functions.php رخ می‌دهد (وقتی یک کوئری سنگین حافظه را می‌خورد)، پس شرط قبلی
            // «فقط فایل خود افزونه» خطاهای مهم را از دست می‌داد. حالا همهٔ Fatalها ثبت
            // می‌شوند و آن‌هایی که مسیرشان به افزونه/الگوی «apex_omega» می‌خورد «مال ما»
            // علامت می‌خورند (با شمارش جدا) تا حالت ایمن فقط برای خطاهای خودمان فعال شود.
            $ours = (stripos($file, 'apex-omega') !== false)
                || (stripos($file, 'apex_omega') !== false)
                || (stripos($msg, 'apex') !== false);
            $data = get_option('apex_omega_fatal_log', []);
            if (!is_array($data) || !isset($data['events'])) $data = ['events' => []];
            // 2.2.38: «۲۲۴MB در class-wpdb» یک خطای تکراریِ ساعت‌به‌ساعت است؛ اگر هر بار
            // یک UPDATE بزرگ در option بنویسیم، خودش بار حافظه/دیتابیس می‌سازد.
            // پس رکورد یکسان (همان پیام + فایل) فقط هر ۵ دقیقه یک‌بار ثبت می‌شود.
            $sig = md5($msg . '|' . basename($file) . ':' . (int)($e['line'] ?? 0));
            if ($sig === (string) ($data['last_sig'] ?? '') && (time() - (int) ($data['last_sig_at'] ?? 0)) < 300) {
                // رکورد یکسان در ۵ دقیقهٔ اخیر ثبت شده است: نه رکورد تازه، نه UPDATE تازه.
                // (نوشتن مکرر همین option همان چیزی بود که لاگ را ۸KB می‌کرد و خودش
                //  یک آپدیت سنگین روی wp_options می‌ساخت.)
                return;
            }
            $data['last_sig'] = $sig;
            $data['last_sig_at'] = time();
            $data['count'] = (int) ($data['count'] ?? 0) + 1;
            $data['events'][] = ['at' => time(), 'ours' => $ours, 'msg' => substr($msg, 0, 200), 'file' => basename($file) . ':' . (int)($e['line'] ?? 0)];
            $data['events'] = array_slice($data['events'], -15);
            $data['last'] = end($data['events']);
            $data['last_any'] = end($data['events']);
            // حالت ایمن فقط برای ۳ خطای «مربوط به خود افزونه» در ۱۰ دقیقه
            $recent_ours = array_filter($data['events'], function ($x) {
                return (time() - (int)$x['at']) < 600 && !empty($x['ours']);
            });
            if (count($recent_ours) >= 3) {
                $data['disabled_until'] = time() + 1800;
                update_option('apex_omega_safe_mode', $data['disabled_until'], false);
            }
            // 2.2.37: خطای حافظه در wpdb یعنی «این هاست زیر بار سنگین می‌شکند» ⟶
            // خودکار حالت سبک روشن شود (قابل خاموش کردن با یک کلیک).
            if (stripos($msg, 'memory size') !== false) {
                update_option('apex_omega_light_mode', 1, false);
                update_option('apex_omega_light_auto_on', ['at' => time(), 'why' => substr($msg, 0, 160)], false);
            }
            // 2.2.36: قفل «عملیات سنگین».
            // Fatal کمبود حافظه در فایل خود افزونه نیست (class-wpdb.php) و به همین
            // دلیل حالت ایمن را فعال نمی‌کرد؛ ولی باید جلوی تکرارش را بگیریم:
            // تا ۳۰ دقیقه عملیات دسته‌ای سنگین رد می‌شود و صفحه‌ها سبک رندر می‌شوند.
            if (stripos($msg, 'memory size') !== false) {
                $recent_mem = array_filter($data['events'], function ($x) {
                    return (time() - (int)$x['at']) < 600 && stripos((string)($x['msg'] ?? ''), 'memory size') !== false;
                });
                if (count($recent_mem) >= 2) {
                    update_option('apex_omega_heavy_block_until', time() + 1800, false);
                    update_option('apex_omega_heavy_block_why', ['at' => time(), 'why' => 'memory-fatal'], false);
                }
            }
            update_option('apex_omega_fatal_log', $data, false);
        });
    }
}
if (!defined('APEX_OMEGA_SAFE_MODE')) apex_omega_fatal_guard();
if (!defined('APEX_OMEGA_SAFE_MODE')) {
    $__apex_safe_until = (int) get_option('apex_omega_safe_mode', 0);
    if ($__apex_safe_until && $__apex_safe_until > time()) {
        define('APEX_OMEGA_SAFE_MODE', true);
        add_action('admin_notices', function () use ($__apex_safe_until) {
            if (!current_user_can('manage_options')) return;
            $log = get_option('apex_omega_fatal_log', []);
            $last = is_array($log) && !empty($log['last']) ? $log['last'] : [];
            echo '<div class="notice notice-error"><p><strong>APEX Ω:</strong> '
                . esc_html('به دلیل چند خطای پیاپی، افزونه موقتاً در حالت ایمن است و کاری انجام نمی‌دهد. ')
                . (!empty($last['msg']) ? '<code>' . esc_html($last['msg']) . '</code> <small>(' . esc_html($last['file'] ?? '') . ')</small> ' : '')
                . '<a class="button button-small" href="' . esc_url(wp_nonce_url(admin_url('admin.php?apex_safe_off=1'), 'apex_safe_off')) . '">'
                . esc_html('خاموش کردن حالت ایمن و فعال‌سازی مجدد') . '</a></p></div>';
        });
        add_action('admin_init', function () {
            if (!empty($_GET['apex_safe_off']) && current_user_can('manage_options') && check_admin_referer('apex_safe_off')) {
                delete_option('apex_omega_safe_mode');
                delete_option('apex_omega_fatal_log');
                wp_safe_redirect(admin_url('admin.php?page=apex-omega'));
                exit;
            }
        });
        return; // هیچ کلاسی لود نمی‌شود، هیچ قلابی ثبت نمی‌شود
    }
}

require_once APEX_OMEGA_DIR . 'includes/helpers.php';
require_once APEX_OMEGA_DIR . 'includes/class-debug.php'; // 2.2.32 — ردگیر خطای مهم
// 2.2.34: لاگ داخلی در wp-content/apex-omega-error.log — بدون نیاز به debug.log هاست
if (class_exists('\\ApexOmega\\Core\\Trace') && method_exists('\\ApexOmega\\Core\\Trace', 'install_error_logger')) {
    \ApexOmega\Core\Trace::install_error_logger();
    // 2.2.35: ردیاب کوئری — برای فهمیدن «کدام کوئری ۲۲۴MB خواست»
    \ApexOmega\Core\Trace::install_query_trace();
}
require_once APEX_OMEGA_DIR . 'includes/class-database.php';
require_once APEX_OMEGA_DIR . 'includes/class-validator.php';
require_once APEX_OMEGA_DIR . 'includes/class-adapter-kksr.php';
require_once APEX_OMEGA_DIR . 'includes/class-adapter-views.php';
require_once APEX_OMEGA_DIR . 'includes/class-history.php';
require_once APEX_OMEGA_DIR . 'includes/class-scheduler.php';
require_once APEX_OMEGA_DIR . 'includes/class-tier.php';
require_once APEX_OMEGA_DIR . 'includes/class-analytics.php';
require_once APEX_OMEGA_DIR . 'includes/class-export.php';
require_once APEX_OMEGA_DIR . 'includes/class-ai.php';
require_once APEX_OMEGA_DIR . 'includes/class-artist.php';
require_once APEX_OMEGA_DIR . 'includes/class-provider.php';
require_once APEX_OMEGA_DIR . 'includes/class-evergreen.php';
require_once APEX_OMEGA_DIR . 'includes/class-autowatch.php';
require_once APEX_OMEGA_DIR . 'includes/class-comment.php';
require_once APEX_OMEGA_DIR . 'includes/class-activator.php';
require_once APEX_OMEGA_DIR . 'includes/class-deactivator.php';
require_once APEX_OMEGA_DIR . 'includes/class-rest.php';
require_once APEX_OMEGA_DIR . 'includes/class-rest-v2.php';
require_once APEX_OMEGA_DIR . 'includes/class-simulator.php';
require_once APEX_OMEGA_DIR . 'includes/class-queue-worker.php';
require_once APEX_OMEGA_DIR . 'includes/class-cli.php';
if (defined('WP_CLI') && WP_CLI) {
    add_action('init', function(){ if (class_exists('\\ApexOmega\\Core\\CLI')) \ApexOmega\Core\CLI::register(); }, 20);
}
require_once APEX_OMEGA_DIR . 'includes/class-ajax.php';
require_once APEX_OMEGA_DIR . 'includes/class-apex-omega.php';

if (is_admin()) {
    require_once APEX_OMEGA_DIR . 'admin/class-admin.php';
    require_once APEX_OMEGA_DIR . 'admin/class-metabox.php';
    require_once APEX_OMEGA_DIR . 'admin/class-bulk.php';
}

require_once APEX_OMEGA_DIR . 'public/class-public.php';

function apex_omega(): \ApexOmega\Core\Plugin {
    static $instance = null;
    if (null === $instance) {
        $instance = new \ApexOmega\Core\Plugin();
    }
    return $instance;
}

register_activation_hook(__FILE__, ['\ApexOmega\Core\Activator', 'activate']);
register_deactivation_hook(__FILE__, ['\ApexOmega\Core\Deactivator', 'deactivate']);
register_uninstall_hook(__FILE__, ['\ApexOmega\Core\Activator', 'uninstall']);

add_action('plugins_loaded', function () {
    load_plugin_textdomain('apex-omega', false, dirname(APEX_OMEGA_BASENAME) . '/languages');
    apex_omega()->init();
    // 1.9.4: مهاجرت DB خودکار بدون نیاز به reactivate (jobs + is_complete)
    add_action('init', function() {
        $dbv = get_option('apex_omega_db_version', '0');
        if (version_compare($dbv, \ApexOmega\Core\Database::VERSION, '<')) {
            \ApexOmega\Core\Database::create_tables();
        }
    }, 15);
    // مهاجرت آدرس AI: api.gapgpt.app از دسترس خارج شد → api.gapgpt.ir (کلید و مدل دست‌نخورده)
    \ApexOmega\Core\AI_Helper::migrate_endpoint();
    // مهاجرت 1.9.3 → 2.1.7: سقف 1.5M → 10M + پاکسازی حالت ساده/حرفه‌ای منسوخ + فعال‌سازی نگهبان خودکار
    add_action('init', function() {
        $stored = get_option(\ApexOmega\Core\TierManager::OPTION_TIERS, null);
        // FIX 2.2.10: مهاجرت معکوس قبلی — اگر max قدیمی 1.5M بود، به 10M مهاجرت کن
        if (is_array($stored) && !empty($stored)) {
            $max = 0; foreach ($stored as $t) $max = max($max, (int)($t['views_max'] ?? 0));
            if ($max > 0 && $max < 9000000 && $max <= 1500000) {
                update_option(\ApexOmega\Core\TierManager::OPTION_TIERS, \ApexOmega\Core\TierManager::default_tiers(), false);
            }
        }
        if (get_option('apex_omega_ui_mode', null) !== null) delete_option('apex_omega_ui_mode');
    }, 20);
});
