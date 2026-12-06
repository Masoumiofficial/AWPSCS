<?php
/**
 * Plugin Name:       APEX Ω — Advanced WordPress Statistics Control System
 * Plugin URI:        https://etehadwp.com/plugins/apex-omega
 * Description:       مدیریت دقیق، امن و زمان‌بندی‌شده آمار بازدید، امتیاز ستاره‌ای و آراء آهنگ‌ها با سازگاری کامل با kk Star Ratings. کنترل نوسان، تاریخچه کامل و بازگردانی هوشمند.
 * Version:           2.3.13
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


define('APEX_OMEGA_VERSION', '2.3.13');define('APEX_OMEGA_FILE', __FILE__);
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
if (!function_exists('apex_omega_memory_limit_mb')) {
    /**
     * 2.3.1: سقف حافظه به مگابایت. `(int) ini_get('memory_limit')` برای «512M»
     * صفر برمی‌گرداند و همین باعث می‌شد لاگ‌ها limit=0MB بدهند.
     * -1 = نامحدود.
     */
    function apex_omega_memory_limit_mb(): int {
        $v = trim((string) @ini_get('memory_limit'));
        if ($v === '' || $v === '-1') return -1;
        $unit = strtolower(substr($v, -1));
        $num = (float) $v;
        if ($unit === 'g') $num *= 1024;
        elseif ($unit === 'm') $num *= 1;
        elseif ($unit === 'k') $num /= 1024;
        else $num /= 1048576; // بایت خالص
        return (int) round($num);
    }
}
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
            // 2.2.40: حافظهٔ «قبل از مرگ» را همین اول بگیر — بعد از ثبت خطا، هر کاری
            // (get_option / update_option) ممکن است روی هاست ۵۱۲MB دوباره Fatal بدهد.
            $mem_peak_mb = round(memory_get_peak_usage(true) / 1048576);
            $mem_now_mb  = round(memory_get_usage(true) / 1048576);
            // 2.3.1: (int) ini_get('memory_limit') برای «512M» عدد 0 می‌داد؛ به همین
            // دلیل همهٔ لاگ‌ها limit=0MB نشان می‌دادند و منطق «آیا جا برای نوشتن هست؟»
            // همیشه اشتباه تصمیم می‌گرفت. حالا واحدها را خودمان تبدیل می‌کنیم.
            $lim_mb = apex_omega_memory_limit_mb();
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
            // 2.2.40: فایل کوچک «crash» — مستقل از دیتابیس، تا حتی اگر DB نتواند بنویسد
            // (همان چیزی که در لاگ دیدیم: Fatal داخل UPDATE wp_options) مدرک داشته باشیم.
            if (function_exists('apex_omega_crash_append')) apex_omega_crash_append($msg, $file, (int) ($e['line'] ?? 0), $mem_now_mb, $mem_peak_mb, $lim_mb);
            // 2.3.1: ردپای درون‌حافظه‌ای (Trace) را همین‌جا بنویس — بعد از Fatal،
            // shutdown ممکن است با کمبود حافظه دوباره بمیرد و هیچ مدرکی نماند.
            if (class_exists('\\ApexOmega\\Core\\Trace') && method_exists('\\ApexOmega\\Core\\Trace', 'flush_log')) {
                \ApexOmega\Core\Trace::flush_log();
            }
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
            // 2.2.40: اگر حافظه به سقف چسبیده باشد، نوشتن در دیتابیس خودش Fatal بعدی را
            // می‌سازد. فایل crash همیشه نوشته شده است؛ اینجا فقط وقتی جا داریم بنویس.
            if ($lim_mb < 0 || $mem_now_mb < ($lim_mb * 0.9)) {
                update_option('apex_omega_fatal_log', $data, false);
            }
        });
    }
}
if (!function_exists('apex_omega_crash_append')) {
    /**
     * 2.2.40: فایل `wp-content/apex-omega-crash.log` — فقط در لحظهٔ Fatal نوشته می‌شود.
     * عمداً هیچ وابستگی‌ای به کلاس‌ها/دیتابیس ندارد تا حتی وقتی افزونه نصفه لود شده
     * یا دیتابیس در حال مرگ است، مدرک باقی بماند.
     */
    function apex_omega_crash_append(string $msg, string $file, int $line, $mem = 0, $peak = 0, $lim = 0): void {
        $dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : sys_get_temp_dir();
        $f = rtrim($dir, '/\\') . '/apex-omega-crash.log';
        if (@filesize($f) > 262144) @unlink($f);
        $line_str = sprintf(
            "[%s] %s | mem=%sMB peak=%sMB limit=%sMB | page=%s | ajax=%s cron=%s | user=%d | plugin=%s\n",
            gmdate('Y-m-d H:i:s'),
            preg_replace('/\s+/', ' ', $msg . ' @ ' . basename($file) . ':' . $line),
            $mem, $peak, $lim,
            isset($_SERVER['REQUEST_URI']) ? substr((string) $_SERVER['REQUEST_URI'], 0, 120) : '-',
            (defined('DOING_AJAX') && DOING_AJAX) ? 'yes' : 'no',
            (defined('DOING_CRON') && DOING_CRON) ? 'yes' : 'no',
            function_exists('get_current_user_id') ? (int) get_current_user_id() : 0,
            defined('APEX_OMEGA_VERSION') ? APEX_OMEGA_VERSION : '?'
        );
        @file_put_contents($f, $line_str, FILE_APPEND | LOCK_EX);
    }
}
if (!defined('APEX_OMEGA_SAFE_MODE')) apex_omega_fatal_guard();
/**
 * 2.2.40 — کلید فرار: اگر بعد از نصب، پیشخوان یا سایت بالا نیامد، این آدرس‌ها
 * یک‌بار کار می‌کنند و افزونه را برای ۲۴ ساعت خاموش می‌کنند (بدون نیاز به FTP):
 *   https://example.com/wp-admin/?apex_panic=1&apex_panic_key=<SECURE_AUTH_KEY>
 * برای جلوگیری از سوءاستفاده، به کلید امنیتی خود سایت گره خورده است.
 */
if (!empty($_GET['apex_panic']) && !defined('APEX_OMEGA_SAFE_MODE')) {
    $k = (string) ($_GET['apex_panic_key'] ?? '');
    $expect = defined('SECURE_AUTH_KEY') ? (string) SECURE_AUTH_KEY : '';
    // 2.3.3: همان کلید جایگزین قابل‌خواندن (?apex_diag) اینجا هم پذیرفته می‌شود،
    // وگرنه کاربری که SECURE_AUTH_KEY را نمی‌داند هیچ راه اضطراری‌ای نداشت.
    $alt_panic = (string) get_option('apex_omega_diag_key', '');
    if (($expect !== '' && $k !== '' && hash_equals($expect, $k))
        || ($alt_panic !== '' && $k !== '' && hash_equals($alt_panic, $k))) {
        update_option('apex_omega_safe_mode', time() + DAY_IN_SECONDS, false);
        update_option('apex_omega_panic_at', time(), false);
        if (!headers_sent()) header('Content-Type: text/plain; charset=utf-8');
        echo 'APEX Ω: safe mode ON for 24h. Plugin is disabled.';
        exit;
    }
}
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

/**
 * 2.3.5 — «حالت نجات» (EMERGENCY).
 *
 * شاهد از سایت واقعی (لاگ ۲.۳.۴، سقف ۱۰۲۴M):
 *
 *   Allowed memory size of 1073741824 bytes exhausted
 *   (tried to allocate 469766144 bytes) @ class-wpdb.php:1277
 *   mem=134MB  peak=1142MB  page=/wp-admin/
 *
 * نکتهٔ کلیدی: ۴۶۹۷۶۶۱۴۴ بایت دقیقاً ۴۴۸ مگابایت است. سقف ۱۰۲۴M بود و
 * ۱۳۴M مصرف شده بود، یعنی ۸۹۰M فضا داشتیم؛ ولی php یک تخصیص ۴۴۸M را نتوانست
 * بدهد. تخصیصی با این اندازهٔ گرد، نتیجهٔ «خواندن یک ستون بزرگ» است؛ و چون
 * اندازه‌اش با بالا رفتن سقف دو برابر شد (۲۲۴M @512 → ۴۴۸M @1024)، یعنی
 * همان عملیات است که به سقف حافظه مقیاس می‌دهد.
 * کاربر هم می‌گوید فقط پیشخوان خراب است؛ سایت جلو باز است.
 *
 * کاری که این حالت می‌کند: افزونه در پیشخوان کاری نمی‌کند (هیچ قلاب سنگینی،
 * هیچ کوئری، هیچ نوتیس) تا سایت از «خطای مهم» بیرون بیاید. بعد از ۱۵ دقیقه یا
 * با یک لینک، خودش خاموش می‌شود.
 *
 * فعال‌سازی:
 *   /wp-admin/?apex_rescue=1&apex_rescue_key=<کلید سایت>
 *   (کلید همان کلید تشخیص است: ?apex_diag=...)
 * خاموش‌سازی:
 *   /wp-admin/?apex_rescue=off&apex_rescue_key=<کلید سایت>
 * تشخیص حالت و مقصرها:
 *   /?apex_diag=<کلید>   ← بخش emergency
 */
if (!function_exists('apex_omega_rescue_active')) {
    function apex_omega_rescue_active(): bool {
        $until = (int) get_option('apex_omega_rescue_until', 0);
        if ($until && $until > time()) return true;
        if ($until) delete_option('apex_omega_rescue_until');
        return false;
    }
}

if (!function_exists('apex_omega_rescue_set')) {
    function apex_omega_rescue_set(bool $on, int $minutes = 15): void {
        if ($on) {
            update_option('apex_omega_rescue_until', time() + $minutes * 60, false);
            update_option('apex_omega_rescue_at', ['at' => time(), 'minutes' => $minutes], false);
        } else {
            delete_option('apex_omega_rescue_until');
            delete_option('apex_omega_rescue_at');
        }
    }
}

/**
 * لینک نجات با همان کلید قابل‌خواندن تشخیص (بدون SECURE_AUTH_KEY).
 */
if (!function_exists('apex_omega_rescue_url')) {
    function apex_omega_rescue_url(string $mode = 'on'): string {
        $k = function_exists('apex_omega_diag_key') ? apex_omega_diag_key() : '';
        $base = function_exists('admin_url') ? admin_url('/') : '/wp-admin/';
        $q = $mode === 'off' ? 'apex_rescue=off' : 'apex_rescue=1';
        return $base . '?' . $q . ($k !== '' ? '&apex_rescue_key=' . rawurlencode($k) : '');
    }
}

/**
 * پردازش خودِ لینک نجات. این بلوک باید قبل از هر چیزِ سنگین اجرا شود تا در
 * همان ریکوئستی که پیشخوان می‌میرد هم کار کند.
 */
if (!empty($_GET['apex_rescue'])) {
    $__rk = (string) ($_GET['apex_rescue_key'] ?? '');
    $__rk2 = ($__rk !== '' && strpos($__rk, ' ') !== false) ? str_replace(' ', '+', $__rk) : $__rk;
    $__alt = (string) get_option('apex_omega_diag_key', '');
    $__sec = defined('SECURE_AUTH_KEY') ? (string) SECURE_AUTH_KEY : '';
    $__ok = ($__alt !== '' && $__rk !== '' && hash_equals($__alt, $__rk))
        || ($__sec !== '' && $__rk !== '' && hash_equals($__sec, $__rk))
        || ($__sec !== '' && $__rk2 !== '' && hash_equals($__sec, $__rk2));
    if (!headers_sent()) header('Content-Type: text/plain; charset=utf-8');
    if (!$__ok) {
        echo 'APEX Ω rescue: wrong key.' . "\n";
        echo 'site key: ' . ($__alt !== '' ? $__alt : '(not created yet — open the plugin admin page)') . "\n";
        exit;
    }
    $__off = ($_GET['apex_rescue'] === 'off');
    apex_omega_rescue_set(!$__off, 15);
    echo $__off
        ? 'APEX Ω rescue: OFF. افزونه به حالت عادی برگشت.' . "\n"
        : 'APEX Ω rescue: ON for 15 minutes. افزونه در پیشخوان هیچ کاری نمی‌کند؛ سایت باید باز شود.' . "\n";
    echo 'diagnostics: ' . (function_exists('apex_omega_diag_url') ? apex_omega_diag_url() : '?apex_diag=' . $__alt) . "\n";
    exit;
}

if (is_admin() && apex_omega_rescue_active()) {
    // در حالت نجات هیچ کلاسی بارگذاری نمی‌شود، هیچ قلابی ثبت نمی‌شود، هیچ کوئری‌ای
    // زده نمی‌شود. فقط یک نوتیس سبک که بگوید چطور برگردد.
    add_action('admin_notices', function () {
        if (!function_exists('current_user_can') || !current_user_can('manage_options')) return;
        $until = (int) get_option('apex_omega_rescue_until', 0);
        $left = max(0, (int) ceil(($until - time()) / 60));
        echo '<div class="notice notice-warning"><p><strong>APEX Ω — حالت نجات فعال است.</strong> '
            . esc_html('افزونه در پیشخوان کاری انجام نمی‌دهد تا سایت از خطای مهم بیرون بیاید. ')
            . esc_html('خودکار تا ' . $left . ' دقیقهٔ دیگر خاموش می‌شود. ')
            . '<a class="button button-small" href="' . esc_url(apex_omega_rescue_url('off')) . '">خاموش کردن حالت نجات</a>'
            . ' <a class="button button-small" href="' . esc_url(function_exists('apex_omega_diag_url') ? apex_omega_diag_url() : '#') . '">گزارش تشخیص</a>'
            . '</p></div>';
    }, 0);
    return;
}


/**
 * 2.3.2 — «یک قدم جلوتر از مرگ».
 *
 * لاگ ۲.۳.۱ نشان داد محافظ ما درست کار کرد (`limit=512MB`، «create_tables deferred»)
 * ولی سایت باز هم در `class-wpdb.php:1277` مرد: کوئری ۱۳۴، یک تخصیص ۲۲۴MB.
 * آخرین کوئری‌ها ووکامرس/جت‌پک بودند و صفحه هم `plugins.php` (صفحهٔ خود وردپرس) —
 * یعنی مرگ قبل از آن‌که کد ما بتواند کاری بکند رخ می‌دهد، چون مصرف از قبل بالاست.
 * تنها جای «جلوتر» که در اختیار ماست، همین خط اول افزونه است: قبل از هر بار
 * سنگینی، سقف حافظه را همان‌جا بالا ببر. هیچ کلاس/دیتابیسی لازم نیست.
 */
if (!function_exists('apex_omega_diag_key')) {
    /**
     * 2.3.4 — کلید تشخیصِ قابل‌خواندن (یک منبع حقیقت برای نوتیس، دکمه و خود صفحهٔ تشخیص).
     * چرا: SECURE_AUTH_KEY در wp-config تصادفی است و کاراکترهایی مثل «+ , ~ $ %» دارد؛
     * اگر در URL گذاشته شود خراب می‌شود. این کلید فقط حرف و رقم است.
     */
    function apex_omega_diag_key(): string {
        $k = (string) get_option('apex_omega_diag_key', '');
        if ($k === '' || !preg_match('/^[A-Za-z0-9]{16,64}$/', $k)) {
            $seed = (defined('AUTH_SALT') ? (string) AUTH_SALT : 'apex')
                . (function_exists('home_url') ? home_url('/') : '')
                . (function_exists('wp_generate_password') ? wp_generate_password(32, false) : uniqid('', true));
            $k = substr(preg_replace('/[^A-Za-z0-9]/', '', hash('sha256', $seed)), 0, 24);
            update_option('apex_omega_diag_key', $k, false);
        }
        return $k;
    }
}

if (!function_exists('apex_omega_diag_url')) {
    function apex_omega_diag_url(): string {
        return (function_exists('home_url') ? home_url('/') : '/') . '?apex_diag=' . rawurlencode(apex_omega_diag_key());
    }
}

if (!function_exists('apex_omega_early_memory_headroom')) {
    function apex_omega_early_memory_headroom(): void {
        $raw = trim((string) @ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') return;                 // از قبل نامحدود
        $bytes = (float) $raw;
        switch (strtolower(substr($raw, -1))) {
            case 'g': $bytes *= 1073741824; break;
            case 'm': $bytes *= 1048576; break;
            case 'k': $bytes *= 1024; break;
        }
        $target = 1024 * 1048576;                                  // ۱ گیگابایت
        // اگر از قبل ۱GB یا بیشتر است، دست نزن
        if ($bytes >= $target) return;
        // 2.3.3: شرط «نزدیک لبه» حذف شد.
        // در ۲.۳.۲ نوشته بودم «اگر سقف بیش از ۲.۵× مصرف فعلی است، دست نزن» — یعنی
        // دقیقاً برعکس چیزی که لازم بود: روی هاست با سقف ۵۱۲M و مصرف ۲۰MB در ابتدای
        // ریکوئست، شرط برقرار می‌شد و بالا بردن حافظه انجام نمی‌شد. برای همین
        // لاگ ۲.۳.۲ هنوز limit=512MB نشان داد. حالا همیشه (تا سقف ۱ گیگ) بالا می‌بریم.
        // 2.3.3: چند نام/واحد را امتحان کن. بعضی هاست‌ها «1024M» را قبول نمی‌کنند
        // ولی «1G» را قبول می‌کنند (یا برعکس). نتیجهٔ نهایی مهم است، نه نام رشته.
        foreach (['1024M', '1G', '768M', '640M'] as $try) {
            @ini_set('memory_limit', $try);
            $probe = (string) @ini_get('memory_limit');
            if ($probe !== $raw) break;
        }
        $ret = true;
        $now = (string) @ini_get('memory_limit');
        // 2.3.2: نتیجه را ثبت کن — اگر میزبان اجازهٔ بالا بردن نداد، همین را باید
        // در صفحهٔ تشخیص/لاگ ببینیم، نه اینکه فکر کنیم «بالا رفت».
        $GLOBALS['apex_mem_raise'] = ['from' => $raw, 'to' => $now, 'ok' => ($now !== $raw), 'ret' => $ret];
        // 2.3.3: قبلاً این خط به یک فلگ وابسته بود که هیچ‌جا ست نمی‌شد، پس هیچ‌وقت
        // در boot.log نوشته نمی‌شد. حالا فقط به وجود تابع وابسته است.
        $GLOBALS['apex_mem_raise_line'] = 'memory: early raise ' . $raw . ' -> ' . $now . (($now !== $raw) ? '' : ' (host refused)');
    }
}
apex_omega_early_memory_headroom();

if (!function_exists('apex_omega_diag_report')) {
    /**
     * 2.3.4 — «گزارش تشخیص»، یک نسخه برای همه.
     *
     * تا 2.3.3 دو نسخهٔ موازی وجود داشت (کلید SECURE و کلید افزونه) و هر تغییر
     * باید دو بار نوشته می‌شد؛ نتیجه‌اش دو باگ بود (یکی TypeError می‌داد، یکی
     * با `{` ناقص Parse Error). حالا فقط همین تابع گزارش می‌سازد.
     *
     * هر بخش داخل try/catch است: یک کوئری سنگین روی هاست تنگ نباید کل گزارش
     * را با خودش ببرد — کاربر باید حداقل «حافظه و ساعت اجرا» را ببیند.
     */
    function apex_omega_diag_report(): string {
        $L = [];
        $L[] = 'APEX Ω diagnostics — ' . gmdate('Y-m-d H:i:s') . ' UTC';
        $L[] = 'PHP ' . PHP_VERSION . ' | memory_limit=' . ini_get('memory_limit')
            . ' | used=' . round(memory_get_usage(true) / 1048576) . 'MB'
            . ' | peak=' . round(memory_get_peak_usage(true) / 1048576) . 'MB';
        $L[] = 'plugin version: ' . (defined('APEX_OMEGA_VERSION') ? APEX_OMEGA_VERSION : '(file did not reach the constant)');
        $L[] = 'ABSPATH=' . (defined('ABSPATH') ? ABSPATH : '?');

        // ۱) بالا بردن حافظه — در 2.3.3 اینجا معلوم می‌شود واقعاً اعمال شد یا نه
        if (!empty($GLOBALS['apex_mem_raise'])) {
            $mr = $GLOBALS['apex_mem_raise'];
            $L[] = 'memory raise: ' . ($mr['from'] ?? '?') . ' -> ' . ($mr['to'] ?? '?')
                . (!empty($mr['ok']) ? ' (applied)' : ' (refused by host — needs php.ini / hPanel)');
        }
        $raw = trim((string) @ini_get('memory_limit'));
        if ($raw !== '' && $raw !== '-1' && (float) $raw < 1024) {
            $unit = strtolower(substr($raw, -1));
            $mb = (float) $raw * ($unit === 'g' ? 1024 : ($unit === 'k' ? 1 / 1024 : 1));
            if ($mb < 1024) {
                $L[] = 'note: memory_limit is ' . round($mb) . 'M. 1024M is recommended on this host.';
            }
        }

        // ۲) قفل‌ها: چرا «زمان‌بندی» یا «آمار» حرکت نمی‌کند
        $L[] = '';
        $L[] = '===== gates =====';
        $light = get_option('apex_omega_light_mode', null);
        $L[] = 'light mode: ' . ($light === null ? 'never set' : (empty($light) ? 'off' : 'ON'));
        $auto = get_option('apex_omega_light_auto_on', []);
        if (is_array($auto) && !empty($auto['at'])) {
            $L[] = 'light mode auto-on: ' . human_time_diff((int) $auto['at']) . ' ago — ' . substr((string) ($auto['why'] ?? ''), 0, 120);
        }
        $block = (int) get_option('apex_omega_heavy_block_until', 0);
        $L[] = 'heavy block: ' . ($block > time() ? 'LOCKED ' . (int) ceil(($block - time()) / 60) . ' more min' : 'open');
        $L[] = 'memory_tight(): ' . (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight() ? 'TRUE (heavy work skipped)' : 'false');
        $L[] = 'recent memory fatal (30 min): ' . (function_exists('apex_omega_recent_memory_fatal') && apex_omega_recent_memory_fatal() ? 'YES' : 'no');

        // ۳) زمان‌بندی
        $L[] = '';
        $L[] = '===== cron =====';
        $next = function_exists('wp_next_scheduled') ? wp_next_scheduled('apex_omega_tick') : 0;
        $L[] = 'apex_omega_tick: ' . ($next
            ? ($next > time() ? 'next in ' . human_time_diff(time(), (int) $next) : absint(time() - (int) $next) . 's OVERDUE')
            : 'NOT SCHEDULED');
        $L[] = 'last tick run: ' . ((int) get_option('apex_omega_last_cron_run', 0)
            ? human_time_diff((int) get_option('apex_omega_last_cron_run', 0)) . ' ago' : 'never');
        $L[] = 'DISABLE_WP_CRON: ' . (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'true (server cron needed)' : 'false');
        if (function_exists('wp_get_ready_cron_jobs')) {
            $ready = wp_get_ready_cron_jobs();
            $L[] = 'jobs ready to run now: ' . (is_array($ready) ? count($ready) : 0);
        }
        $act = get_option('apex_omega_activate_pending', []);
        $L[] = 'deferred activation: ' . (is_array($act) && !empty($act['steps'])
            ? implode(',', (array) $act['steps']) . ' (waiting ' . human_time_diff((int) ($act['at'] ?? time())) . ')'
            : 'none');

        // ۴) «چه چیزی ۲۲۴ مگابایت می‌خواهد؟»
        global $wpdb;
        $L[] = '';
        $L[] = '===== database / memory culprits =====';
        try {
            if (is_object($wpdb) && isset($wpdb->options)) {
                $tot = $wpdb->get_row("SELECT COUNT(*) AS n, SUM(LENGTH(option_value)) AS b FROM {$wpdb->options}", ARRAY_A);
                if ($tot) $L[] = 'wp_options: ' . (int) $tot['n'] . ' rows, ' . round(((int) $tot['b']) / 1048576, 1) . 'MB total';
                $al = $wpdb->get_row("SELECT COUNT(*) AS n, SUM(LENGTH(option_value)) AS b FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto')", ARRAY_A);
                if ($al) $L[] = 'autoloaded: ' . (int) $al['n'] . ' rows, ' . round(((int) $al['b']) / 1048576, 1) . 'MB  <-- loaded on EVERY request';
                $big = $wpdb->get_results("SELECT option_name, LENGTH(option_value) AS b, autoload FROM {$wpdb->options} WHERE LENGTH(option_value) > 1048576 ORDER BY b DESC LIMIT 12", ARRAY_A);
                if ($big) {
                    $L[] = 'options bigger than 1MB:';
                    foreach ($big as $r) $L[] = '  ' . round(((int) $r['b']) / 1048576, 1) . 'MB  autoload=' . $r['autoload'] . '  ' . $r['option_name'];
                }
                $tables = $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A);
                if ($tables) {
                    usort($tables, function ($a, $b) { return (int) ($b['Data_length'] ?? 0) <=> (int) ($a['Data_length'] ?? 0); });
                    $L[] = 'tables (top 10 by size):';
                    foreach (array_slice($tables, 0, 10) as $t) {
                        $L[] = '  ' . round(((int) ($t['Data_length'] ?? 0)) / 1048576, 1) . 'MB  ' . ($t['Name'] ?? '?') . '  rows~' . ($t['Rows'] ?? '?');
                    }
                }
                $jq = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}jetpack_sync_queue'");
                $L[] = 'jetpack_sync_queue: ' . ($jq
                    ? 'EXISTS (' . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}jetpack_sync_queue") . ' rows)'
                    : 'none');
            } else {
                $L[] = '(no $wpdb — this is not a full WordPress request)';
            }
        } catch (\Throwable $e) {
            $L[] = 'db section failed: ' . $e->getMessage();
        }

        // ۵) دنبالهٔ لاگ‌ها (آخر ۸ کیلوبایت هرکدام)
        $dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : __DIR__;
        foreach (['apex-omega-boot.log', 'apex-omega-crash.log', 'apex-omega-error.log', 'debug.log'] as $f) {
            $L[] = '';
            $L[] = '===== ' . $f . ' =====';
            $path = rtrim($dir, '/\\') . '/' . $f;
            if (!is_readable($path)) { $L[] = '(not found)'; continue; }
            $size = (int) @filesize($path);
            $L[] = '(size ' . $size . ' bytes — last 8KB)';
            $fh = @fopen($path, 'rb');
            if (!$fh) { $L[] = '(cannot open)'; continue; }
            if ($size > 8192) @fseek($fh, $size - 8192);
            $L[] = trim((string) @stream_get_contents($fh));
            @fclose($fh);
        }

        return implode("\n", $L) . "\n";
    }
}

if (!empty($_GET['apex_diag'])) {
    $__k = (string) $_GET['apex_diag'];
    $__expect = defined('SECURE_AUTH_KEY') ? (string) SECURE_AUTH_KEY : '';
    $__alt = (string) get_option('apex_omega_diag_key', '');
    // 2.3.4: اگر مرورگر «+» را فاصله کرد، شکل اصلی را هم امتحان کن
    $__try = ($__k !== '' && strpos($__k, ' ') !== false) ? str_replace(' ', '+', $__k) : $__k;
    $__ok = ($__expect !== '' && $__k !== '' && hash_equals($__expect, $__k))
        || ($__expect !== '' && $__try !== '' && hash_equals($__expect, $__try))
        || ($__alt !== '' && $__k !== '' && hash_equals($__alt, $__k));

    if (!headers_sent()) header('Content-Type: text/plain; charset=utf-8');
    if (!$__ok) {
        // «wrong key» نباید بن‌بست باشد: کلید درست را همان‌جا نشان بده.
        echo 'APEX Ω diagnostics: wrong key.' . "\n";
        echo 'expected key fingerprint: ' . ($__expect !== '' ? substr(hash('sha256', $__expect), 0, 12) : '(SECURE_AUTH_KEY not defined!)') . "\n";
        echo 'your key fingerprint: ' . ($__k !== '' ? substr(hash('sha256', $__k), 0, 12) : '(empty)') . "\n";
        if ($__alt !== '') {
            echo "\n" . 'site key — این را در آدرس بگذار:' . "\n";
            echo '  ' . (function_exists('apex_omega_diag_url') ? apex_omega_diag_url() : '/?apex_diag=' . rawurlencode($__alt)) . "\n";
            echo '  emergency off: /wp-admin/?apex_panic=1&apex_panic_key=' . $__alt . "\n";
        }
        echo "\n" . 'SECURE_AUTH_KEY (wp-config.php) also works.' . "\n";
        exit;
    }
    echo apex_omega_diag_report();
    exit;
}

/**
 * 2.3.5 — اکشن‌های «پیدا کردن مقصر» از داخل خود آدرس (بدون wp-admin).
 *
 * چرا: در لاگ واقعی، صفحهٔ پیشخوان قبل از رسیدن به افزونه می‌میرد
 * (`class-wpdb.php:1277`، تخصیص ۴۴۸MB). پس هر ابزاری که از طریق منوی
 * پیشخوان باز شود، همان‌جا می‌میرد. این اکشن‌ها از `?apex_action=...`
 * کار می‌کنند و هیچ کلاسی از افزونه لود نمی‌کنند.
 *
 *   ?apex_action=rows&table=wp_options&orderby=LENGTH(option_value)&limit=15&key=...
 *   ?apex_action=pick&drop=151580,151581&key=...
 *
 * کلید همان کلید تشخیص است.
 */
if (!empty($_GET['apex_action'])) {
    $__ak = (string) ($_GET['key'] ?? $_GET['apex_key'] ?? '');
    $__alt = (string) get_option('apex_omega_diag_key', '');
    $__sec = defined('SECURE_AUTH_KEY') ? (string) SECURE_AUTH_KEY : '';
    $__ok = ($__alt !== '' && $__ak !== '' && hash_equals($__alt, $__ak))
        || ($__sec !== '' && $__ak !== '' && hash_equals($__sec, $__ak));
    if (!headers_sent()) header('Content-Type: text/plain; charset=utf-8');
    if (!$__ok) {
        echo 'APEX Ω action: wrong key.' . "\n";
        echo 'site key: ' . ($__alt !== '' ? $__alt : '(open the plugin admin page once)') . "\n";
        exit;
    }

    global $wpdb;
    $__act = sanitize_key((string) $_GET['apex_action']);
    $__out = function (string $s): void { echo $s . "\n"; };

    if (!is_object($wpdb)) {
        $__out('no $wpdb — this is not a WordPress request');
        exit;
    }

    // ── ۱) بزرگ‌ترین ردیف‌های یک جدول ─────────────────────────────────────
    if ($__act === 'rows') {
        $__t = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($_GET['table'] ?? 'wp_options'));
        $__by = (string) ($_GET['orderby'] ?? '');
        // ستون مرتب‌سازی فقط از میان ستون‌های همین جدول پذیرفته می‌شود
        $__cols = $wpdb->get_results("SHOW COLUMNS FROM `$__t`", ARRAY_A);
        if (!$__cols) { $__out("table $__t not found"); exit; }
        $__names = array_map(function ($c) { return (string) $c['Field']; }, $__cols);
        $__id = in_array('option_id', $__names, true) ? 'option_id'
            : (in_array('ID', $__names, true) ? 'ID'
            : (in_array('meta_id', $__names, true) ? 'meta_id'
            : (in_array('term_id', $__names, true) ? 'term_id' : '')));
        $__lim = max(1, min(50, (int) ($_GET['limit'] ?? 15)));
        $__size = in_array('option_value', $__names, true) ? 'option_value'
            : (in_array('meta_value', $__names, true) ? 'meta_value'
            : (in_array('post_content', $__names, true) ? 'post_content'
            : (in_array('comment_content', $__names, true) ? 'comment_content' : '')));
        if ($__size === '') { $__out("table $__t has no text column I know"); exit; }
        $__name_col = in_array('option_name', $__names, true) ? 'option_name'
            : (in_array('meta_key', $__names, true) ? 'meta_key'
            : (in_array('post_title', $__names, true) ? 'post_title' : ''));
        $__sel = ($__id !== '' ? "`$__id` AS id, " : '')
            . ($__name_col !== '' ? "`$__name_col` AS name, " : '')
            . "LENGTH(`$__size`) AS bytes";
        $__rows = $wpdb->get_results(
            "SELECT $__sel FROM `$__t` ORDER BY bytes DESC LIMIT $__lim", ARRAY_A
        );
        $__out('table=' . $__t . ' | text column=' . $__size . ' | total rows=' . (int) $wpdb->get_var("SELECT COUNT(*) FROM `$__t`"));
        $__sum = $wpdb->get_row("SELECT SUM(LENGTH(`$__size`)) AS b, MAX(LENGTH(`$__size`)) AS mx FROM `$__t`", ARRAY_A);
        if ($__sum) $__out('sum=' . round(((int) $__sum['b']) / 1048576, 1) . 'MB  max row=' . round(((int) $__sum['mx']) / 1048576, 2) . 'MB');
        $__out('');
        $__out('  id' . "\t" . 'size' . "\t" . 'name');
        foreach ((array) $__rows as $__r) {
            $__out('  ' . ($__r['id'] ?? '?') . "\t" . round(((int) $__r['bytes']) / 1048576, 2) . 'MB' . "\t" . substr((string) ($__r['name'] ?? ''), 0, 80));
        }
        $__out('');
        $__out('tip: AI settings option bloated? use: ?apex_action=ai_reset&key=...');
        $__out('tip: after you find the rows, remove them with:');
        $__out('  ?apex_action=pick&drop=<id>,<id>&key=...');
        exit;
    }

    // ── ۲) پاک کردن ردیف‌های مشخص (backup در همان لحظه) ──────────────────
    if ($__act === 'pick') {
        $__t = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($_GET['table'] ?? 'wp_options'));
        $__ids = array_filter(array_map('absint', explode(',', (string) ($_GET['drop'] ?? ''))));
        if (!$__ids) { $__out('drop= is empty'); exit; }
        $__cols = $wpdb->get_results("SHOW COLUMNS FROM `$__t`", ARRAY_A);
        $__names = array_map(function ($c) { return (string) $c['Field']; }, (array) $__cols);
        $__id = in_array('option_id', $__names, true) ? 'option_id'
            : (in_array('meta_id', $__names, true) ? 'meta_id'
            : (in_array('ID', $__names, true) ? 'ID' : ''));
        if ($__id === '') { $__out("table $__t has no id column I can delete by"); exit; }
        $__in = implode(',', array_map('absint', $__ids));

        // نسخهٔ پشتیبان، قبل از هر تغییر
        $__dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : __DIR__;
        $__bak = rtrim($__dir, '/\\') . '/apex-omega-backup-' . gmdate('Ymd-His') . '.sql';
        $__saved = 0;
        // 2.3.5 — مهم: اینجا هرگز SELECT * نزن. ردیفی که می‌خواهیم پاک کنیم
        // ممکن است همان ۴۵۸ مگابایتی باشد؛ خواندنش دوباره سایت را می‌کشد.
        // فقط ردیف‌های کوچک (< 2MB) کامل پشتیبان می‌شوند و برای بزرگ‌ترها
        // فقط شناسه/نام/اندازه ثبت می‌شود (متن قابل بازگردانی نیست، ولی
        // حداقل می‌دانیم چه چیزی پاک شد).
        $__size_col = in_array('option_value', $__names, true) ? 'option_value'
            : (in_array('meta_value', $__names, true) ? 'meta_value' : '');
        $__name_col2 = in_array('option_name', $__names, true) ? 'option_name'
            : (in_array('meta_key', $__names, true) ? 'meta_key' : '');
        $__safe_where = $__in;
        if ($__size_col !== '') {
            $__small = $wpdb->get_col("SELECT `$__id` FROM `$__t` WHERE `$__id` IN ($__in) AND LENGTH(`$__size_col`) <= 2097152");
            $__safe_where = $__small ? implode(',', array_map('absint', (array) $__small)) : '';
        }
        if (is_writable(dirname($__bak))) {
            $__rows = $__safe_where !== ''
                ? $wpdb->get_results("SELECT * FROM `$__t` WHERE `$__id` IN ($__safe_where)", ARRAY_A)
                : [];
            $__fh = @fopen($__bak, 'wb');
            if ($__fh) {
                foreach ((array) $__rows as $__r) {
                    $__vals = [];
                    foreach ($__r as $__v) {
                        $__vals[] = $__v === null ? 'NULL' : "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string) $__v) . "'";
                    }
                    fwrite($__fh, "INSERT INTO `$__t` VALUES (" . implode(',', $__vals) . ");\n");
                    $__saved++;
                }
                if ($__size_col !== '' && $__safe_where !== $__in) {
                    $__huge = $wpdb->get_results("SELECT `$__id` AS id, " . ($__name_col2 !== '' ? "`$__name_col2` AS name, " : '')
                        . "LENGTH(`$__size_col`) AS bytes FROM `$__t` WHERE `$__id` IN ($__in) AND LENGTH(`$__size_col`) > 2097152", ARRAY_A);
                    foreach ((array) $__huge as $__h) {
                        fwrite($__fh, '-- NOT BACKED UP (too large to read safely): id=' . $__h['id']
                            . ' name=' . ($__h['name'] ?? '') . ' size=' . round(((int) $__h['bytes']) / 1048576, 1) . "MB\n");
                    }
                }
                fclose($__fh);
            }
        }
        $__out('backup: ' . ($__saved ? $__bak . ' (' . $__saved . ' rows)' : 'NOT written (wp-content not writable) — continuing anyway'));
        $__done = $wpdb->query("DELETE FROM `$__t` WHERE `$__id` IN ($__in)");
        $__out('deleted from ' . $__t . ': ' . (int) $__done . ' rows (ids ' . $__in . ')');
        if ($__t === $wpdb->options) {
            // پاک کردن کش گزینه‌ها تا همان لحظه اثر کند
            if (function_exists('wp_cache_flush')) wp_cache_flush();
        }
        $__out('done. next: ?apex_action=rows&table=' . $__t . '&key=...');
        exit;
    }

    // ── ۳) نجات AI: حذف آپشن متورم بدون خواندن مقدارش ────────────────────
    //
    // 2.3.6 — برای همان ردیف ۱۱۲ مگابایتی `apex_omega_ai_settings`.
    // این اکشن هرگز مقدار را SELECT نمی‌کند (فقط LENGTH)، پس حتی روی
    // ردیف ۱۱۲MB هم بدون مصرف حافظه اجرا می‌شود. کلید API از تنظیمات
    // سایت/ثابت خوانده نمی‌شود؛ کاربر باید بعداً کلید را دوباره وارد کند.
    if ($__act === 'ai_reset') {
        global $wpdb;
        $__name = 'apex_omega_ai_settings';
        $__b = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT LENGTH(option_value) FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $__name
        ));
        $__out('option=' . $__name . ' | size=' . round($__b / 1048576, 2) . 'MB');
        /**
         * 2.3.9 — باگ ترتیب: این‌جا `exit` می‌کردیم، پس وقتی آپشن از قبل پاک شده
         * بود، پاک‌سازی «پوشهٔ تکراری افزونه» هرگز اجرا نمی‌شد. کاربر دقیقاً
         * همین را دید: «nothing to do» و هیچ خبری از پوشهٔ `apex-omega-`.
         * حالا هیچ‌جا قبل از پایان کار exit نمی‌کنیم؛ هر دو کار گزارش می‌شوند.
         */
        if ($__b === 0) { $__out('option: already gone (nothing to delete)'); }
        if ($__b > 0) {
        // نسخهٔ پشتیبان فقط برای ردیف‌های کوچک؛ برای ردیف متورم، متادیتا
        $__dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : __DIR__;
        $__bak = rtrim($__dir, '/\\') . '/apex-omega-ai-settings-' . gmdate('Ymd-His') . '.bak';
        if ($__b <= 262144) {
            $__val = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $__name
            ));
            @file_put_contents($__bak, $__val);
            $__out('backup: ' . $__bak . ' (' . strlen($__val) . ' bytes)');
        } else {
            @file_put_contents($__bak, 'apex_omega_ai_settings was ' . $__b . ' bytes; not backed up (too large to read safely).\n');
            $__out('backup: metadata only (' . $__b . ' bytes too large to read) -> ' . $__bak);
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $__name));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", '_transient_timeout_apex_omega_ai_opt_oversize_logged'));
        if (function_exists('wp_cache_flush')) wp_cache_flush();
        $__out('deleted. AI key must be re-entered once in APEX Ω settings.');
        } // end if ($__b > 0)

        /**
         * 2.3.8 — پوشهٔ تکراری افزونه را هم پاک کن.
         *
         * شاهد واقعی: Fatal «Cannot redeclare class ApexOmega\Core\Database»
         * با پوشهٔ `apex-omega-` در کنار `apex-omega/`. آن پوشه همان کد را
         * دوباره تعریف می‌کند. اینجا فقط پوشه‌هایی پاک می‌شوند که:
         *   ۱) نامشان با `apex-omega-` شروع شود (نسخهٔ اصلی `apex-omega` است)،
         *   ۲) داخل پوشهٔ افزونه‌ها باشند،
         *   ۳) فایل `apex-omega.php` داشته باشند.
         * هیچ فایل دیگری لمس نمی‌شود.
         */
        $__found = false;
        if (defined('WP_PLUGIN_DIR') && function_exists('is_dir')) {
            $__base = rtrim((string) WP_PLUGIN_DIR, '/\\');
            foreach ((array) @scandir($__base) as $__d) {
                if ($__d === '.' || $__d === '..') continue;
                if (strpos($__d, 'apex-omega-') !== 0) continue;
                $__path = $__base . '/' . $__d;
                if (!@is_dir($__path) || !@is_file($__path . '/apex-omega.php')) continue;
                $__n = 0;
                $__it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($__path, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($__it as $__f) {
                    if ($__f->isDir()) { @rmdir($__f->getPathname()); }
                    else { if (@unlink($__f->getPathname())) $__n++; }
                }
                $__ok = @rmdir($__path);
                $__out('duplicate plugin dir ' . $__d . ': ' . ($__ok ? 'removed' : 'could not remove (permissions)') . ' (' . $__n . ' files deleted)');
                $__found = true;
            }
            if (empty($__found)) $__out('duplicate plugin dir: none found (only apex-omega/ is present)');
        } else {
            $__out('duplicate plugin dir: skipped (WP_PLUGIN_DIR not defined)');
        }
        // 2.3.9: اثبات فوری در همان پاسخ — بزرگ‌ترین آپشن‌ها بدون خواندن مقدارشان
        $__top = $wpdb->get_results(
            "SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} ORDER BY bytes DESC LIMIT 5",
            ARRAY_A
        );
        $__tot = (int) $wpdb->get_var("SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options}");
        $__out('');
        $__out('wp_options total: ' . round($__tot / 1048576, 1) . 'MB');
        foreach ((array) $__top as $__t) {
            $__out('  ' . round(((int) $__t['bytes']) / 1048576, 2) . 'MB  ' . $__t['option_name']);
        }
        $__out('then reload /wp-admin/ and check: ?apex_action=rows&table=wp_options&key=...');
        exit;
    }

    $__out('unknown action: ' . $__act);
    $__out('available: rows, pick, ai_reset');
    exit;
}


require_once APEX_OMEGA_DIR . 'includes/helpers.php';
/**
 * 2.2.40 — «حصار ایمنی» بارگذاری.
 * اگر یکی از فایل‌ها به‌دلیل آپلود ناقص/نسخهٔ PHP خراب باشد، وردپرس فقط
 * «خطای مهم» می‌دهد و کاربر هیچ توضیحی نمی‌بیند. حالا هر فایل جداگانه با
 * try/catch و پیام روشن در لاگ داخلی بارگذاری می‌شود و افزونه به‌جای مرگ،
 * با پیام «کدام فایل خراب است» بالا می‌آید.
 */
if (!function_exists('apex_omega_boot_log')) {
    /**
     * 2.2.40: «دفترچهٔ راه‌اندازی» — هر مرحله از لود افزونه در
     * wp-content/apex-omega-boot.log نوشته می‌شود. اگر افزونه وسط لود بمیرد،
     * آخرین خط می‌گوید دقیقاً کدام فایل/مرحله مقصر بوده.
     */
    function apex_omega_boot_log(string $line): void {
        static $n = 0;
        $n++;
        if ($n > 120) return; // سقف نوشتن در هر ریکوئست

        $dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : sys_get_temp_dir();
        $f = rtrim($dir, '/\\') . '/apex-omega-boot.log';

        /**
         * 2.3.7 — لاگ راه‌اندازی دیگر روی هر بازدید ادمین ۲۴ خط نمی‌نویسد.
         *
         * مشاهدهٔ واقعی: فایل به ۸۳KB رسیده بود و بلوک‌های یکسان پشت‌سرهم
         * تکرار می‌شدند (۲۰ خط «load …» + phase + کلاس‌های سنگین، برای هر
         * ریکوئست). روی سایتی که مدیرش زیاد کار می‌کند این I/O و دیسک بی‌دلیل
         * است. هدف این لاگ فقط یک چیز است: «اگر افزونه وسط لود مرد، کجا مرد؟»
         *
         * حالا:
         *   • خطوط مهم (خطا، فایل گم‌شده، INIT FAIL، حافظه، مهاجرت AI، DB) همیشه.
         *   • خطوط «load …» فقط وقتی حالت پرحرف روشن باشد:
         *       ?apex_bootlog=1        (یک ریکوئست)
         *       یا ثابت APEX_OMEGA_BOOT_VERBOSE در wp-config.php
         *   • در غیر این صورت فقط «یک» خط خلاصه در پایان لود.
         */
        $verbose = !empty($GLOBALS['apex_boot_verbose']);
        if (!$verbose && strpos($line, 'load ') === 0) return;

        if (@is_file($f) && @filesize($f) > 131072) @unlink($f);
        @file_put_contents($f, sprintf("[%s] %s\n", gmdate('Y-m-d H:i:s'), $line), FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('apex_omega_class_file')) {
    /**
     * 2.3.5 — «بارگذاری تنبل» کلاس‌های سنگین.
     *
     * اندازه‌گیری واقعی (harness، PHP 8.2): همهٔ کلاس‌ها در هر ریکوئست
     * ۲٫۷ مگابایت حافظه می‌گیرند و ۳۰ فایل را کامپایل می‌کنند. پنج فایل
     * بیشترین سهم را دارند:
     *     class-artist.php   568KB     class-comment.php  523KB
     *     class-scheduler.php 275KB    class-ajax.php     247KB
     *     admin/class-bulk.php 173KB
     * هیچ‌کدام از این‌ها برای باز شدن plugins.php یا داشبورد لازم نیستند.
     * روی هاستی که با ۱۳۴MB وارد صفحه می‌شود، ۲٫۷MB حذف‌شده یعنی کار
     * سبک‌تر — و طبق قیمت واقعی همین سایت، هر مگابایت مهم است.
     */
    function apex_omega_class_file(string $class): string {
        $map = [
            'ApexOmega\\Core\\CommentGuardian' => 'includes/class-comment.php',
            'ApexOmega\\Core\\ArtistManager' => 'includes/class-artist.php',
            'ApexOmega\\Core\\Artist' => 'includes/class-artist.php',
            'ApexOmega\\Core\\Scheduler' => 'includes/class-scheduler.php',
            'ApexOmega\\Core\\Ajax' => 'includes/class-ajax.php',
            'ApexOmega\\Admin\\Bulk' => 'admin/class-bulk.php',
            'ApexOmega\\Core\\Rest' => 'includes/class-rest.php',
            'ApexOmega\\Core\\RestV2' => 'includes/class-rest-v2.php',
            'ApexOmega\\Core\\CLI' => 'includes/class-cli.php',
            'ApexOmega\\Core\\Simulator' => 'includes/class-simulator.php',
            'ApexOmega\\Core\\Exporter' => 'includes/class-export.php',
                ];
        return $map[$class] ?? '';
    }
}

if (!function_exists('apex_omega_load_class')) {
    /** اگر کلاس لازم شد، فایلش را همان لحظه بارگذاری کن (یک‌بار). */
    function apex_omega_load_class(string $class): bool {
        $class = ltrim($class, '\\');
        if (class_exists($class, false)) return true;
        $rel = apex_omega_class_file($class);
        if ($rel === '') return false;
        return apex_omega_require($rel);
    }
}

/**
 * 2.3.8 — 🔴 رگرسیون ۲.۳.۵: «کلاس پیدا نشد» در دکمهٔ خروجی CSV.
 *
 * در ۲.۳.۵ فایل‌های سنگین را تنبل کردم، ولی هیچ autoloader‌ای ثبت نکردم.
 * هر جا کد مستقیماً `\ApexOmega\Core\Exporter::…` را صدا می‌زد (مثلاً
 * `class-ajax.php:780`)، کلاس وجود نداشت و AJAX خطای
 * «Class "ApexOmega\Core\Exporter" not found» می‌داد. لاگ واقعی ۱۹:۱۶ همین بود.
 *
 * حالا تنبل‌بودن *امن* است: هر لحظه که PHP یک کلاس ApexOmega بخواهد و
 * تعریف نشده باشد، همین autoloader فایلش را (از همان نقشهٔ واحد) بارگذاری
 * می‌کند. یعنی اگر فردا جای دیگری هم فراموش کردیم، دیگر خطا نمی‌دهد.
 */
if (!function_exists('apex_omega_register_autoloader')) {
    function apex_omega_register_autoloader(): void {
        if (!empty($GLOBALS['apex_autoloader_registered'])) return;
        $GLOBALS['apex_autoloader_registered'] = true;
        spl_autoload_register(function ($class) {
            $class = ltrim((string) $class, '\\');
            if (strpos($class, 'ApexOmega\\') !== 0) return;
            if (!function_exists('apex_omega_class_file')) return;
            $rel = apex_omega_class_file($class);
            if ($rel === '') return;
            if (function_exists('apex_omega_require')) {
                apex_omega_require($rel);
            }
        });
    }
    apex_omega_register_autoloader();
}

if (!function_exists('apex_omega_require')) {
    /** بارگذاری امن یک فایل افزونه؛ خطا را لاگ می‌کند و هرگز صفحهٔ «خطای مهم» نمی‌دهد */
    function apex_omega_require(string $rel): bool {
        $path = APEX_OMEGA_DIR . $rel;
        if (!is_readable($path)) {
            $GLOBALS['apex_load_failures'][] = $rel . ' (missing)';
            apex_omega_boot_log('MISSING ' . $rel);
            if (class_exists('\ApexOmega\Core\Trace')) {
                \ApexOmega\Core\Trace::file_append_raw(sprintf("[%s] LOAD: missing file %s\n", gmdate('Y-m-d H:i:s'), $rel));
            }
            return false;
        }
        apex_omega_boot_log('load ' . $rel);
        try {
            require_once $path;
            return true;
        } catch (\Throwable $e) {
            $GLOBALS['apex_load_failures'][] = $rel . ' (' . $e->getMessage() . ')';
            apex_omega_boot_log('FAIL ' . $rel . ' :: ' . $e->getMessage());
            if (class_exists('\ApexOmega\Core\Trace')) {
                \ApexOmega\Core\Trace::file_append_raw(sprintf(
                    "[%s] LOAD FAIL: %s :: %s in %s:%d\n",
                    gmdate('Y-m-d H:i:s'), $rel, $e->getMessage(), basename($e->getFile()), $e->getLine()
                ));
            }
            return false;
        }
    }
}
// 2.3.2: حالا که دفترچهٔ راه‌اندازی تعریف شده، نتیجهٔ بالا بردن حافظه را ثبت کن
if (!empty($GLOBALS['apex_mem_raise_line']) && function_exists('apex_omega_boot_log')) {
    // 2.3.3: این خط باید در هر بارگذاری نوشته شود تا در boot.log ببینیم
    // بالا بردن حافظه واقعاً اعمال شد یا هاست رد کرد.
    apex_omega_boot_log((string) $GLOBALS['apex_mem_raise_line']);
}
apex_omega_require('includes/class-debug.php'); // 2.2.32 — ردگیر خطای مهم
// 2.2.34: لاگ داخلی در wp-content/apex-omega-error.log — بدون نیاز به debug.log هاست
if (class_exists('\\ApexOmega\\Core\\Trace') && method_exists('\\ApexOmega\\Core\\Trace', 'install_error_logger')) {
    \ApexOmega\Core\Trace::install_error_logger();
    // 2.2.35: ردیاب کوئری — برای فهمیدن «کدام کوئری ۲۲۴MB خواست»
    \ApexOmega\Core\Trace::install_query_trace();
}
/**
 * 2.3.5 — فهرست «همیشه لازم» کوچک شد.
 * فایل‌هایی که فقط در مسیرهای خاص لازم می‌شوند (scheduler، ajax، rest، cli،
 * artist، comment، simulator، export، bulk) با apex_omega_load_class() همان‌جا
 * بارگذاری می‌شوند؛ بقیه مثل قبل.
 */
/**
 * 2.3.7 — حالت پرحرفِ لاگ راه‌اندازی باید **قبل** از حلقهٔ لود معلوم باشد،
 * وگرنه خطوط «load …» هرگز نوشته نمی‌شوند.
 */
if (!empty($_GET['apex_bootlog']) || (defined('APEX_OMEGA_BOOT_VERBOSE') && APEX_OMEGA_BOOT_VERBOSE)) {
    $GLOBALS['apex_boot_verbose'] = true;
}
$GLOBALS['apex_boot_t0'] = $GLOBALS['apex_boot_t0'] ?? microtime(true);

foreach ([
    'includes/class-database.php', 'includes/class-validator.php', 'includes/class-adapter-kksr.php',
    'includes/class-adapter-views.php', 'includes/class-history.php',
    'includes/class-tier.php', 'includes/class-analytics.php',
    'includes/class-ai.php', 'includes/class-provider.php',
    'includes/class-evergreen.php', 'includes/class-autowatch.php',
    'includes/class-activator.php', 'includes/class-deactivator.php',
    'includes/class-queue-worker.php',
    'includes/class-apex-omega.php',
] as $__apex_rel) apex_omega_require($__apex_rel);
unset($__apex_rel);
apex_omega_boot_log(sprintf(
    'loaded in %dms | mem=%sMB | failures=%d',
    (int) round((microtime(true) - (float) ($GLOBALS['apex_boot_t0'] ?? microtime(true))) * 1000),
    round(memory_get_usage(true) / 1048576, 1),
    is_array($GLOBALS['apex_load_failures'] ?? null) ? count($GLOBALS['apex_load_failures']) : 0
));
if (defined('WP_CLI') && WP_CLI) {
    add_action('init', function(){ if (class_exists('\\ApexOmega\\Core\\CLI')) \ApexOmega\Core\CLI::register(); }, 20);
}
if (is_admin()) {
    apex_omega_require('admin/class-admin.php');
    apex_omega_require('admin/class-metabox.php');
    /**
     * 2.3.5 — admin/class-bulk.php (۱۷۳KB) فقط برای ستون‌های فهرست نوشته‌ها و
     * عملیات گروهی لازم است. قبلاً در هر صفحهٔ پیشخوان — از جمله plugins.php —
     * لود می‌شد. حالا فقط در همان دو صفحه.
     */
    $__apex_screen = isset($GLOBALS['pagenow']) ? (string) $GLOBALS['pagenow'] : '';
    if (in_array($__apex_screen, ['edit.php', 'post.php', 'post-new.php'], true)) {
        apex_omega_require('admin/class-bulk.php');
    }
    unset($__apex_screen);
}

apex_omega_require('public/class-public.php');

/**
 * 2.3.1 — پیام روشن برای دو حالتی که در لاگ واقعی سایت دیده شد:
 *  ۱) فعال‌سازی نصفه تمام شد (چون سایت همان لحظه با کمبود حافظه می‌مرد)
 *  ۲) سایت همین حالا سابقهٔ Fatal حافظه دارد
 * در هر دو حالت، به‌جای صفحهٔ مبهم و بی‌دلیل، یک نوتیس با «چه شد و چه کار کنم»
 * نشان داده می‌شود. هیچ کلاس سنگینی هم لود نمی‌کند.
 */
if (is_admin()) {
    add_action('admin_notices', function () {
        if (!function_exists('current_user_can') || !current_user_can('manage_options')) return;
        $act = get_option('apex_omega_activate_pending', []);
        if (is_array($act) && !empty($act['steps'])) {
            $map = ['db' => 'ساخت جداول', 'cron' => 'ثبت زمان‌بندی', 'settings' => 'تنظیمات پیش‌فرض', 'cap' => 'دسترسی مدیر'];
            $names = [];
            foreach ((array) $act['steps'] as $st) $names[] = $map[$st] ?? $st;
            echo '<div class="notice notice-warning"><p><strong>APEX Ω:</strong> '
                . esc_html('افزونه فعال شد، ولی این کارها به خاطر کمبود حافظهٔ همین لحظه به تعویق افتاد: ')
                . '<code>' . esc_html(implode('، ', $names)) . '</code> '
                . (in_array('db', (array) $act['steps'], true)
                    ? esc_html('— ساخت جداول تا آزاد شدن حداقل ۱۶۰ مگابایت حافظه صبر می‌کند (این هاست همین حالا با کمبود حافظه درگیر است). ')
                    : esc_html('— در پس‌زمینه (اولین ریکوئستی که حافظه آزاد شود) خودکار کامل می‌شود. '))
                . '<a class="button button-small" href="' . esc_url(admin_url('admin.php?page=apex-omega')) . '">بررسی وضعیت</a></p></div>';
        }
        $log = get_option('apex_omega_fatal_log', []);
        $last = is_array($log) && !empty($log['last_any']) ? $log['last_any'] : [];
        if (!empty($last['msg']) && stripos((string) $last['msg'], 'memory size') !== false) {
            $at = isset($last['at']) ? human_time_diff((int) $last['at']) . ' پیش' : '';
            echo '<div class="notice notice-error"><p><strong>APEX Ω:</strong> '
                . esc_html('آخرین خطای سایت «کمبود حافظه» بود (' . $at . ') در ')
                . '<code>' . esc_html((string) ($last['file'] ?? '')) . '</code>. '
                . esc_html('این خطا از فایل افزونه نیست؛ سقف حافظهٔ هاست (PHP memory_limit) پر شده است. ')
                . esc_html('تا وقتی این وضعیت هست، صفحه‌های سنگین افزونه به‌صورت محافظت‌شده و سبک باز می‌شوند. ')
                // 2.3.4: این دکمه قبلاً خودِ SECURE_AUTH_KEY را در URL می‌گذاشت؛ آن کلید
                // کاراکترهای خاص دارد و در آدرس خراب می‌شد (لینک کاربر «%y90XYuMdV(» را
                // می‌دید و «wrong key» می‌گرفت). حالا از کلید امنِ قابل‌خواندن استفاده می‌کند.
                . '<a class="button button-small" href="' . esc_url(apex_omega_diag_url()) . '">'
                . esc_html('گزارش عیب‌یابی') . '</a></p></div>';
        }
    }, 0);
}

/**
 * 2.2.40 — اگر فایلی بارگذاری نشد، به‌جای سکوت، در پیشخوان بگو کدام فایل.
 * (این حالت وقتی رخ می‌دهد که آپلود zip ناقص بوده یا نسخهٔ PHP ناسازگار است.)
 */
if (!empty($GLOBALS['apex_load_failures']) && is_array($GLOBALS['apex_load_failures'])) {
    add_action('admin_notices', function () {
        if (!function_exists('current_user_can') || !current_user_can('manage_options')) return;
        echo '<div class="notice notice-error"><p><strong>APEX Ω:</strong> '
            . esc_html('این فایل‌ها بارگذاری نشدند — افزونهٔ ناقص آپلود شده است: ')
            . '<code>' . esc_html(implode(', ', $GLOBALS['apex_load_failures'])) . '</code> '
            . esc_html('(دوباره همین zip را از Releases نصب کن.)') . '</p></div>';
    });
}



/**
 * 2.3.4 — «زمان‌بندی عقب‌افتاده» را در admin_init ترمیم کن، نه در init.
 *
 * چرا: روی این سایت، مسیر init به‌خاطر memory_tight زودتر return می‌کرد و
 * گام «ثبت زمان‌بندی» برای همیشه «به تعویق افتاد» می‌ماند؛ حتی دکمهٔ
 * «ترمیم و اجرای فوری» هم چون در HEAVY_ACTIONS بود با 429 رد می‌شد.
 * admin_init همیشه اجرا می‌شود (هر بازدید پیشخوان) و این کار ارزان است:
 * فقط یک wp_next_scheduled + در صورت نیاز wp_schedule_event.
 */
add_action('admin_init', function () {
    if (!function_exists('wp_next_scheduled')) return;
    if ((int) get_transient('apex_omega_cron_repair_lock')) return;
    set_transient('apex_omega_cron_repair_lock', 1, 300);
    if (!wp_next_scheduled('apex_omega_tick') && class_exists('\\ApexOmega\\Core\\Scheduler')) {
        try {
            \ApexOmega\Core\Scheduler::ensure_cron();
            if (function_exists('apex_omega_boot_log')) {
                apex_omega_boot_log('cron: repaired from admin_init -> ' . (wp_next_scheduled('apex_omega_tick') ? 'scheduled' : 'still missing'));
            }
        } catch (\Throwable $e) {}
    }
    // 2.3.4: بعد از ترمیم، گام‌های سبکی را که واقعاً انجام شدند از لیست «به تعویق
    // افتاد» بردار — وگرنه نوتیس تا ابد می‌ماند حتی وقتی کار انجام شده است.
    // (روی این هاست گام‌های settings/cap هم هرگز نمی‌رسیدند، چون پرچم قبلی به
    // خاطر memory_tight رد می‌شد.)
    $__act = get_option('apex_omega_activate_pending', []);
    if (is_array($__act) && !empty($__act['steps'])) {
        $__left = (array) $__act['steps'];
        // گام کرون: اگر همین حالا زمان‌بندی شده، دیگر «عقب‌افتاده» نیست.
        if (in_array('cron', $__left, true) && function_exists('wp_next_scheduled') && wp_next_scheduled('apex_omega_tick')) {
            $__left = array_values(array_diff($__left, ['cron']));
        }
        if (in_array('settings', $__left, true)) {
            try {
                if (!get_option('apex_omega_settings') && class_exists('\\ApexOmega\\Core\\Database')) {
                    add_option('apex_omega_settings', ['db_version' => \ApexOmega\Core\Database::VERSION]);
                }
                if (get_option('apex_omega_settings')) $__left = array_values(array_diff($__left, ['settings']));
            } catch (\Throwable $e) {}
        }
        if (in_array('cap', $__left, true)) {
            try {
                $__r = get_role('administrator');
                if ($__r && !$__r->has_cap('apex_manage_statistics')) $__r->add_cap('apex_manage_statistics');
                $__left = array_values(array_diff($__left, ['cap']));
            } catch (\Throwable $e) {}
        }
        if (count($__left) !== count((array) $__act['steps'])) {
            if ($__left) update_option('apex_omega_activate_pending', ['steps' => $__left, 'at' => (int) ($__act['at'] ?? time())], false);
            else delete_option('apex_omega_activate_pending');
        }
    }
}, 4);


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
    apex_omega_boot_log('phase=plugins_loaded start');
    load_plugin_textdomain('apex-omega', false, dirname(APEX_OMEGA_BASENAME) . '/languages');
    try {
        apex_omega()->init();
    } catch (\Throwable $e) {
        // 2.2.40: هر خطای کشندهٔ راه‌اندازی فقط لاگ می‌شود، نه صفحهٔ «خطای مهم»
        apex_omega_boot_log('INIT FAIL :: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        if (function_exists('apex_omega_crash_append')) {
            apex_omega_crash_append('INIT FAIL: ' . $e->getMessage(), $e->getFile(), (int) $e->getLine());
        }
    }
    // 1.9.4: مهاجرت DB خودکار بدون نیاز به reactivate (jobs + is_complete)
    add_action('init', function() {
        // 2.3.1: فقط وقتی جا داریم. روی هاست کم‌حافظه، ساختن ۷ جدول در init می‌تواند
        // همان «خطای مهم» را در هر صفحه بسازد؛ apex_omega_memory_tight خودش
        // «سابقهٔ Fatal در ۳۰ دقیقه» و «مصرف بالای ۶۵٪» را می‌بیند.
        if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) return;
        // 2.3.1: فقط یک‌بار در هر ۵ دقیقه چک کن، نه در هر ریکوئست (get_option ارزان است
        // ولی این تابع روی سایت شلوغ هزاران بار در روز صدا زده می‌شد).
        if ((int) get_transient('apex_omega_db_check_lock')) return;
        set_transient('apex_omega_db_check_lock', 1, 300);
        $dbv = get_option('apex_omega_db_version', '0');
        $pending = (int) get_option('apex_omega_db_pending', 0);
        if (version_compare($dbv, \ApexOmega\Core\Database::VERSION, '<') || $pending) {
            \ApexOmega\Core\Database::create_tables();
            if ($pending) delete_option('apex_omega_db_pending');
        }
        // 2.3.1: کارهای عقب‌افتادهٔ فعال‌سازی (کرون/تنظیمات) را همین‌جا تکمیل کن.
        $act = get_option('apex_omega_activate_pending', []);
        if (is_array($act) && !empty($act['steps'])) {
            $left = (array) $act['steps'];
            if (in_array('cron', $left, true)) {
                try {
                    if (class_exists('\\ApexOmega\\Core\\Scheduler')) \ApexOmega\Core\Scheduler::ensure_cron();
                    if (wp_next_scheduled('apex_omega_tick')) $left = array_values(array_diff($left, ['cron']));
                } catch (\Throwable $e) {}
            }
            if (in_array('settings', $left, true)) {
                try {
                    if (!get_option('apex_omega_settings')) add_option('apex_omega_settings', ['db_version' => \ApexOmega\Core\Database::VERSION]);
                    $left = array_values(array_diff($left, ['settings']));
                } catch (\Throwable $e) {}
            }
            if (in_array('cap', $left, true)) {
                try {
                    $r = get_role('administrator');
                    if ($r && !$r->has_cap('apex_manage_statistics')) $r->add_cap('apex_manage_statistics');
                    $left = array_values(array_diff($left, ['cap']));
                } catch (\Throwable $e) {}
            }
            if (in_array('db', $left, true)) {
                try { \ApexOmega\Core\Database::create_tables(); $left = array_values(array_diff($left, ['db'])); } catch (\Throwable $e) {}
            }
            if ($left) { update_option('apex_omega_activate_pending', ['steps' => $left, 'at' => time()], false); }
            else { delete_option('apex_omega_activate_pending'); apex_omega_boot_log('activate: deferred steps completed'); }
        }
    }, 15);
    // مهاجرت آدرس AI: api.gapgpt.app از دسترس خارج شد → api.gapgpt.ir (کلید و مدل دست‌نخورده)
    // 2.3.1: این تابع در هر ریکوئست اجرا می‌شد؛ اگر کلاس ناقص لود شده بود، همان‌جا
    // یک Fatal دیگر بود. حالا با محافظ.
    try {
        if (class_exists('\\ApexOmega\\Core\\AI_Helper') && method_exists('\\ApexOmega\\Core\\AI_Helper', 'migrate_endpoint')) {
            \ApexOmega\Core\AI_Helper::migrate_endpoint();
        }
    } catch (\Throwable $e) {
        apex_omega_boot_log('AI migrate FAIL :: ' . $e->getMessage());
    }
    // 2.3.1: اگر فعال‌سازی قبلی به خاطر کمبود حافظه نصفه ماند (settings/کرون/جدول)،
    // همین‌جا در «اولین ریکوئست سبک» کاملش کن. بدون این، افزونه فعال ولی ناقص می‌ماند.

    add_action('init', function () {
        $act = get_option('apex_omega_activate_pending', []);
        if (!is_array($act) || empty($act['steps'])) return;
        $left = (array) $act['steps'];
        // 2.3.4: قبلاً اینجا «اگر حافظه تنگ است، هیچ‌کدام از کارهای عقب‌افتاده را
        // انجام نده» بود — ولی روی این هاست memory_tight همیشه true است
        // (چون سابقهٔ Fatal حافظه در ۳۰ دقیقه وجود دارد). نتیجه: زمان‌بندی
        // برای همیشه «به تعویق افتاد» و هیچ‌وقت ثبت نمی‌شد.
        // حالا: کارهای سبک (کرون/تنظیمات/دسترسی) همیشه انجام می‌شوند و فقط
        // ساخت جداول (سنگین) منتظر جا می‌ماند.
        $__tight = function_exists('apex_omega_memory_tight') && apex_omega_memory_tight();
        // 2.3.1: قبل از تلاش، جا را بسنج. اگر برای dbDelta جا نیست، همین حالا
        // تلاش نکن (همان خطای مهمی است که می‌خواهیم حذف شود) — در ریکوئست بعدی
        // که حافظه آزاد شد انجام می‌شود. کرون و تنظیمات سبک‌اند و همیشه انجام می‌شوند.
        $can_db = true;
        if (in_array('db', $left, true)) {
            if ($__tight) {
                $can_db = false;   // حالت تنگ: ساخت جدول را عقب بینداز
            } elseif (class_exists('\\ApexOmega\\Core\\Trace')) {
                $free = \ApexOmega\Core\Trace::memory_headroom_mb(512);
                $can_db = ($free < 0) || ($free >= 160); // dbDelta هفت جدول = حداقل ~۱۶۰MB جا
            }
        }
        if (in_array('db', $left, true) && !$can_db) {
            apex_omega_boot_log('activate: db still waiting for headroom');
        }
        if (in_array('db', $left, true) && $can_db && class_exists('\\ApexOmega\\Core\\Database')) {
            try { \ApexOmega\Core\Database::create_tables(); $left = array_values(array_diff($left, ['db'])); } catch (\Throwable $e) {}
        }
        if (in_array('cron', $left, true) && class_exists('\\ApexOmega\\Core\\Scheduler')) {
            // 2.3.4: فقط وقتی «انجام شد» علامت بزن که واقعاً زمان‌بندی شده باشد.
            // قبلاً اگر ensure_cron بی‌صدا شکست می‌خورد، گام از لیست حذف می‌شد
            // و دیگر هیچ‌وقت دوباره تلاش نمی‌شد.
            try {
                \ApexOmega\Core\Scheduler::ensure_cron();
                if (wp_next_scheduled('apex_omega_tick')) $left = array_values(array_diff($left, ['cron']));
            } catch (\Throwable $e) {}
        }
        if (in_array('settings', $left, true)) {
            if (!get_option('apex_omega_settings')) add_option('apex_omega_settings', ['db_version' => \ApexOmega\Core\Database::VERSION]);
            $left = array_values(array_diff($left, ['settings']));
        }
        if (in_array('cap', $left, true)) {
            $r = get_role('administrator');
            if ($r && !$r->has_cap('apex_manage_statistics')) $r->add_cap('apex_manage_statistics');
            $left = array_values(array_diff($left, ['cap']));
        }
        if ($left) update_option('apex_omega_activate_pending', ['steps' => $left, 'at' => time()], false);
        else { delete_option('apex_omega_activate_pending'); apex_omega_boot_log('activate: deferred steps completed'); }
    }, 12);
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
