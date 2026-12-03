<?php
/**
 * Plugin Name:       APEX Ω — Advanced WordPress Statistics Control System
 * Plugin URI:        https://etehadwp.com/plugins/apex-omega
 * Description:       مدیریت دقیق، امن و زمان‌بندی‌شده آمار بازدید، امتیاز ستاره‌ای و آراء آهنگ‌ها با سازگاری کامل با kk Star Ratings. کنترل نوسان، تاریخچه کامل و بازگردانی هوشمند.
 * Version:           2.3.3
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


define('APEX_OMEGA_VERSION', '2.3.3');define('APEX_OMEGA_FILE', __FILE__);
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
 * 2.3.2 — «یک قدم جلوتر از مرگ».
 *
 * لاگ ۲.۳.۱ نشان داد محافظ ما درست کار کرد (`limit=512MB`، «create_tables deferred»)
 * ولی سایت باز هم در `class-wpdb.php:1277` مرد: کوئری ۱۳۴، یک تخصیص ۲۲۴MB.
 * آخرین کوئری‌ها ووکامرس/جت‌پک بودند و صفحه هم `plugins.php` (صفحهٔ خود وردپرس) —
 * یعنی مرگ قبل از آن‌که کد ما بتواند کاری بکند رخ می‌دهد، چون مصرف از قبل بالاست.
 * تنها جای «جلوتر» که در اختیار ماست، همین خط اول افزونه است: قبل از هر بار
 * سنگینی، سقف حافظه را همان‌جا بالا ببر. هیچ کلاس/دیتابیسی لازم نیست.
 */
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

/**
 * 2.2.41 — «پنجرهٔ نجات»: خواندن لاگ‌ها بدون ورود به پیشخوان.
 * چون وقتی پیشخوان خطای مهم می‌دهد، هیچ دکمه‌ای در دسترس نیست.
 * آدرس (فقط برای کسی که کلید امنیتی سایت را دارد):
 *   https://example.com/?apex_diag=<SECURE_AUTH_KEY>
 * خروجی متنی: نسخه، PHP، حافظه، boot.log، crash.log، error.log، آخرین خطاها.
 */
if (!empty($_GET['apex_diag'])) {
    $__k = (string) $_GET['apex_diag'];
    $__expect = defined('SECURE_AUTH_KEY') ? (string) SECURE_AUTH_KEY : '';
    if ($__expect !== '' && hash_equals($__expect, $__k)) {
        if (!headers_sent()) header('Content-Type: text/plain; charset=utf-8');
        $__dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : __DIR__;
        $__out = [];
        $__out[] = 'APEX Ω diagnostics — ' . gmdate('Y-m-d H:i:s') . ' UTC';
        $__out[] = 'PHP ' . PHP_VERSION . ' | memory_limit=' . ini_get('memory_limit') . ' | used=' . round(memory_get_usage(true) / 1048576) . 'MB';
        // 2.3.2: دیاگ قبل از بالا بردن حافظه اجرا می‌شود؛ پس خودش هم سقف را می‌سنجد
        $__raw = trim((string) @ini_get('memory_limit'));
        if ($__raw !== '' && $__raw !== '-1') {
            $__b = (float) $__raw;
            if (strtolower(substr($__raw, -1)) === 'g') $__b *= 1073741824;
            elseif (strtolower(substr($__raw, -1)) === 'm') $__b *= 1048576;
            elseif (strtolower(substr($__raw, -1)) === 'k') $__b *= 1024;
            if ($__b < 1024 * 1048576) {
                $__out[] = 'memory note: memory_limit is below 1024M. The plugin raises it to 1G on every admin '
                    . 'request when the host allows it (see boot.log "memory: early raise"). If boot.log says '
                    . '"(host refused)", set memory_limit = 1024M in php.ini / hPanel — nothing inside WordPress can override that.';
            }
        }
        if (!empty($GLOBALS['apex_mem_raise'])) {
            $__mr = $GLOBALS['apex_mem_raise'];
            $__out[] = 'memory raise: ' . ($__mr['from'] ?? '?') . ' -> ' . ($__mr['to'] ?? '?') . (!empty($__mr['ok']) ? ' (applied)' : ' (refused by host)');
        }
        $__out[] = 'plugin version: ' . (defined('APEX_OMEGA_VERSION') ? APEX_OMEGA_VERSION : '(file did not reach the constant)');
        $__out[] = 'ABSPATH=' . ABSPATH;
        /**
         * 2.3.2: «چه چیزی ۲۲۴ مگابایت می‌خواهد؟» — بدون هیچ پلاگین دیگری.
         * گزارش لاگ نشان داد مرگ در کوئری ۱۳۴ و در فایل وردپرس رخ می‌دهد؛ پس
         * باید بدانیم کدام گزینهٔ autoload یا کدام جدول، آن حجم را اشغال کرده است.
         * این بخش فقط با کلید امنیتی در دسترس است و هیچ چیزی را تغییر نمی‌دهد.
         */
        global $wpdb;
        if (is_object($wpdb)) {
            $__out[] = '';
            $__out[] = '===== database / memory culprits =====';
            $__tot = $wpdb->get_row("SELECT COUNT(*) AS n, SUM(LENGTH(option_value)) AS b FROM {$wpdb->options}", ARRAY_A);
            if ($__tot) $__out[] = 'wp_options rows=' . (int) $__tot['n'] . ' total=' . round(((int) $__tot['b']) / 1048576, 1) . 'MB';
            $__auto = $wpdb->get_row("SELECT COUNT(*) AS n, SUM(LENGTH(option_value)) AS b FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto')", ARRAY_A);
            if ($__auto) $__out[] = 'autoloaded rows=' . (int) $__auto['n'] . ' total=' . round(((int) $__auto['b']) / 1048576, 1) . 'MB  <-- this is loaded on EVERY request';
            $__big = $wpdb->get_results("SELECT option_name, LENGTH(option_value) AS b, autoload FROM {$wpdb->options} WHERE LENGTH(option_value) > 1048576 ORDER BY b DESC LIMIT 12", ARRAY_A);
            if ($__big) {
                $__out[] = 'options bigger than 1MB:';
                foreach ($__big as $__r) $__out[] = '  ' . round(((int) $__r['b']) / 1048576, 1) . 'MB  autoload=' . $__r['autoload'] . '  ' . $__r['option_name'];
            }
            $__tables = $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A);
            if ($__tables) {
                $__out[] = 'tables (top 10 by data size):';
                usort($__tables, function ($a, $b) { return (int) ($b['Data_length'] ?? 0) <=> (int) ($a['Data_length'] ?? 0); });
                foreach (array_slice($__tables, 0, 10) as $__t) {
                    $__out[] = '  ' . round(((int) ($__t['Data_length'] ?? 0)) / 1048576, 1) . 'MB  ' . ($__t['Name'] ?? '?') . '  rows~' . ($__t['Rows'] ?? '?');
                }
            }
            $__jq = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}jetpack_sync_queue'");
            $__out[] = 'jetpack_sync_queue table: ' . ($__jq ? 'EXISTS (' . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}jetpack_sync_queue") . ' rows)' : 'none');
            $__out[] = 'PHP memory_limit now=' . ini_get('memory_limit') . ' | peak this request=' . round(memory_get_peak_usage(true) / 1048576) . 'MB';
        }
        foreach (['apex-omega-boot.log', 'apex-omega-crash.log', 'apex-omega-error.log', 'debug.log'] as $__f) {
            $__p = rtrim($__dir, '/\\') . '/' . $__f;
            $__out[] = '';
            $__out[] = '===== ' . $__f . ' =====';
            if (!is_readable($__p)) { $__out[] = '(not found at ' . $__p . ')'; continue; }
            $__sz = (int) @filesize($__p);
            $__out[] = '(size ' . $__sz . ' bytes, showing last 8KB)';
            $__fh = @fopen($__p, 'rb');
            if ($__fh) {
                if ($__sz > 8192) @fseek($__fh, $__sz - 8192);
                $__out[] = (string) @stream_get_contents($__fh);
                @fclose($__fh);
            }
        }
        echo implode("\n", $__out);
        exit;
    }
    // 2.3.3: «wrong key» تنها چیزی بود که این صفحه می‌گفت، ولی کاربر نمی‌داند
    // SECURE_AUTH_KEY سایتش چیست (در wp-config.php تصادفی است). حالا:
    //  - اثر انگشت (fingerprint) کلید مورد انتظار چاپ می‌شود تا با wp-config مقایسه شود،
    //  - یک کلید ثابت جایگزین هم پذیرفته می‌شود که از لاگ/نوتیس ساخته می‌شود.
    if (!headers_sent()) header('Content-Type: text/plain; charset=utf-8');
    $__alt = (string) get_option('apex_omega_diag_key', '');
    // 2.3.3: $__k در ابتدای همین بلوک ساخته شده؛ قبلاً اینجا اشتباهاً $k نوشته شده بود
    // که در این scope وجود ندارد و hash_equals با null یک TypeError می‌داد
    // (یعنی خود صفحهٔ تشخیص می‌مرد). با is_string هم محافظت شده است.
    if (is_string($__alt) && $__alt !== '' && is_string($__k) && $__k !== '' && hash_equals($__alt, $__k)) {
        echo 'APEX Ω diagnostics (alt key) — ' . gmdate('Y-m-d H:i:s') . ' UTC' . "\n";
        echo 'PHP ' . PHP_VERSION . ' | memory_limit=' . ini_get('memory_limit') . ' | used=' . round(memory_get_usage(true) / 1048576) . "MB\n";
        echo 'plugin version: ' . (defined('APEX_OMEGA_VERSION') ? APEX_OMEGA_VERSION : '(not reached)') . "\n\n";
        global $wpdb;
        echo "\n===== database / memory culprits =====\n";
        if (is_object($wpdb)) {
            $__tot = $wpdb->get_row("SELECT COUNT(*) AS n, SUM(LENGTH(option_value)) AS b FROM {$wpdb->options}", ARRAY_A);
            if ($__tot) echo 'wp_options rows=' . (int) $__tot['n'] . ' total=' . round(((int) $__tot['b']) / 1048576, 1) . "MB\n";
            $__auto = $wpdb->get_row("SELECT COUNT(*) AS n, SUM(LENGTH(option_value)) AS b FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto')", ARRAY_A);
            if ($__auto) echo 'autoloaded rows=' . (int) $__auto['n'] . ' total=' . round(((int) $__auto['b']) / 1048576, 1) . "MB  <-- loaded on EVERY request\n";
            $__big = $wpdb->get_results("SELECT option_name, LENGTH(option_value) AS b, autoload FROM {$wpdb->options} WHERE LENGTH(option_value) > 1048576 ORDER BY b DESC LIMIT 12", ARRAY_A);
            if ($__big) { echo "options bigger than 1MB:\n"; foreach ($__big as $__r) echo '  ' . round(((int) $__r['b']) / 1048576, 1) . 'MB  autoload=' . $__r['autoload'] . '  ' . $__r['option_name'] . "\n"; }
            $__tables = $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A);
            if ($__tables) {
                usort($__tables, function ($a, $b) { return (int) ($b['Data_length'] ?? 0) <=> (int) ($a['Data_length'] ?? 0); });
                echo "tables (top 10 by data size):\n";
                foreach (array_slice($__tables, 0, 10) as $__t) echo '  ' . round(((int) ($__t['Data_length'] ?? 0)) / 1048576, 1) . 'MB  ' . ($__t['Name'] ?? '?') . '  rows~' . ($__t['Rows'] ?? '?') . "\n";
            }
            $__jq = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}jetpack_sync_queue'");
            echo 'jetpack_sync_queue table: ' . ($__jq ? 'EXISTS (' . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}jetpack_sync_queue") . " rows)\n" : "none\n");
        }
        echo "\n";
        $__dir2 = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : __DIR__;
        foreach (['apex-omega-boot.log', 'apex-omega-crash.log', 'apex-omega-error.log', 'debug.log'] as $__f2) {
            $__p2 = rtrim($__dir2, '/\\') . '/' . $__f2;
            echo '===== ' . $__f2 . " =====\n";
            if (!is_readable($__p2)) { echo "(not found)\n\n"; continue; }
            $__sz2 = (int) @filesize($__p2);
            echo '(size ' . $__sz2 . " bytes, last 8KB)\n";
            $__fh2 = @fopen($__p2, 'rb');
            if ($__fh2) { if ($__sz2 > 8192) @fseek($__fh2, $__sz2 - 8192); echo (string) @stream_get_contents($__fh2); @fclose($__fh2); }
            echo "\n";
        }
        exit;
    }
    echo 'APEX Ω diagnostics: wrong key.' . "\n";
    echo 'expected key fingerprint: ' . ($__expect !== '' ? substr(hash('sha256', $__expect), 0, 12) : '(SECURE_AUTH_KEY not defined!)') . "\n";
    echo 'your key fingerprint: ' . ($__k !== '' ? substr(hash('sha256', $__k), 0, 12) : '(empty)') . "\n";
    echo 'SECURE_AUTH_KEY lives in wp-config.php; an alternative key can be generated from the plugin admin notice.' . "\n";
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
        if ($n > 120) return; // سقف نوشتن
        $dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : sys_get_temp_dir();
        $f = rtrim($dir, '/\\') . '/apex-omega-boot.log';
        if (@is_file($f) && @filesize($f) > 131072) @unlink($f);
        @file_put_contents($f, sprintf("[%s] %s\n", gmdate('Y-m-d H:i:s'), $line), FILE_APPEND | LOCK_EX);
    }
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
foreach ([
    'includes/class-database.php', 'includes/class-validator.php', 'includes/class-adapter-kksr.php',
    'includes/class-adapter-views.php', 'includes/class-history.php', 'includes/class-scheduler.php',
    'includes/class-tier.php', 'includes/class-analytics.php', 'includes/class-export.php',
    'includes/class-ai.php', 'includes/class-artist.php', 'includes/class-provider.php',
    'includes/class-evergreen.php', 'includes/class-autowatch.php', 'includes/class-comment.php',
    'includes/class-activator.php', 'includes/class-deactivator.php', 'includes/class-rest.php',
    'includes/class-rest-v2.php', 'includes/class-simulator.php', 'includes/class-queue-worker.php',
    'includes/class-cli.php', 'includes/class-ajax.php', 'includes/class-apex-omega.php',
] as $__apex_rel) apex_omega_require($__apex_rel);
unset($__apex_rel);
if (defined('WP_CLI') && WP_CLI) {
    add_action('init', function(){ if (class_exists('\\ApexOmega\\Core\\CLI')) \ApexOmega\Core\CLI::register(); }, 20);
}
if (is_admin()) {
    apex_omega_require('admin/class-admin.php');
    apex_omega_require('admin/class-metabox.php');
    apex_omega_require('admin/class-bulk.php');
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
                . '<a class="button button-small" href="' . esc_url(home_url('/?apex_diag=') . (defined('SECURE_AUTH_KEY') ? SECURE_AUTH_KEY : '')) . '">'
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
                try { class_exists('\\ApexOmega\\Core\\Scheduler') && \ApexOmega\Core\Scheduler::ensure_cron(); $left = array_values(array_diff($left, ['cron'])); } catch (\Throwable $e) {}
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
        if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) return;
        $left = (array) $act['steps'];
        // 2.3.1: قبل از تلاش، جا را بسنج. اگر برای dbDelta جا نیست، همین حالا
        // تلاش نکن (همان خطای مهمی است که می‌خواهیم حذف شود) — در ریکوئست بعدی
        // که حافظه آزاد شد انجام می‌شود. کرون و تنظیمات سبک‌اند و همیشه انجام می‌شوند.
        $can_db = true;
        if (in_array('db', $left, true) && class_exists('\\ApexOmega\\Core\\Trace')) {
            $free = \ApexOmega\Core\Trace::memory_headroom_mb(512);
            $can_db = ($free < 0) || ($free >= 160); // dbDelta هفت جدول = حداقل ~۱۶۰MB جا
        }
        if (in_array('db', $left, true) && !$can_db) {
            apex_omega_boot_log('activate: db still waiting for headroom');
        }
        if (in_array('db', $left, true) && $can_db && class_exists('\\ApexOmega\\Core\\Database')) {
            try { \ApexOmega\Core\Database::create_tables(); $left = array_values(array_diff($left, ['db'])); } catch (\Throwable $e) {}
        }
        if (in_array('cron', $left, true) && class_exists('\\ApexOmega\\Core\\Scheduler')) {
            try { \ApexOmega\Core\Scheduler::ensure_cron(); $left = array_values(array_diff($left, ['cron'])); } catch (\Throwable $e) {}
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
