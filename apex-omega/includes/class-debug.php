<?php
namespace ApexOmega\Core;

if (!defined('ABSPATH')) exit;

/**
 * ── ردگیر سبک (APEX Ω 2.2.32) ────────────────────────────────────────────────
 * روی سایت‌هایی که «یک خطای مهم در این وب‌سایت وجود دارد» می‌دهند و نمی‌توانیم
 * خط لاگ هاست را ببینیم، این کلاس آخرین مراحل اجرا را در یک option ذخیره می‌کند.
 * اگر PHP وسط کار بمیرد (Fatal/Timeout/OOM)، آخرین مرحلهٔ ثبت‌شده در پنل
 * نمایش داده می‌شود و دقیقاً می‌گوید کدام پست/تابع باعث مرگ شده است.
 *
 * هزینه: چند update_option با autoload=no در هر ریکوئست. با فیلتر
 * `apex_omega_debug_trace` می‌شود خاموشش کرد.
 */
class Trace {
    const OPTION = 'apex_omega_trace';
    const MAXLEN = 1600;

    public static function on(): bool {
        return (bool) apply_filters('apex_omega_debug_trace', true);
    }

    /**
     * ثبت یک مرحله. $ctx هر چیزی که کمک کند (شناسه پست، تعداد، نام موتور).
     */
    public static function log(string $step, $ctx = null): void {
        if (!self::on()) return;
        // 2.3.1: لاگ ردپا دیگر برای هر خط دو UPDATE روی wp_options نمی‌زند.
        // روی این سایت هر تیک ۱۶ خط می‌نوشت (۳۲ کوئری اضافه در هر ریکوئست، آن هم
        // وقتی سایت خودش از کمبود حافظه می‌مرد). حالا فقط در حافظه جمع می‌شود و
        // یک‌بار در پایان ریکوئست نوشته می‌شود؛ اگر همان لحظه Fatal شد، shutdown
        // هندلر Trace این بافر را هم می‌نویسد (برای همین مقصدِ «آخرین وضعیت» حفظ شد).
        self::log_buffered($step, $ctx);
    }

    /** 2.3.1: خط ردپا را در بافر نگه دار (بدون کوئری). */
    private static function log_buffered(string $step, $ctx = null): void {
        $line = gmdate('H:i:s') . ' ' . $step;
        if ($ctx !== null) {
            if (is_array($ctx) || is_object($ctx)) {
                $flat = [];
                foreach ((array) $ctx as $k => $v) {
                    $flat[] = $k . '=' . (is_scalar($v) || $v === null ? (string) $v : gettype($v));
                }
                $line .= ' {' . implode(' ', array_slice($flat, 0, 8)) . '}';
            } else {
                $line .= ' ' . (string) $ctx;
            }
        }
        if (!isset($GLOBALS['apex_trace_buf']) || !is_array($GLOBALS['apex_trace_buf'])) {
            $GLOBALS['apex_trace_buf'] = [];
            // این ریکوئست هنوز چیزی از دیتابیس نخوانده — فقط اگر قبلاً بافری هست.
            register_shutdown_function([__CLASS__, 'flush_log']);
        }
        $GLOBALS['apex_trace_buf'][] = $line;
        if (count($GLOBALS['apex_trace_buf']) > 60) $GLOBALS['apex_trace_buf'] = array_slice($GLOBALS['apex_trace_buf'], -60);
    }

    /** 2.3.1: نوشتن بافر ردپا — یک‌بار در پایان ریکوئست، نه صد بار. */
    public static function flush_log(): void {
        $pending = $GLOBALS['apex_trace_buf'] ?? [];
        if (!is_array($pending) || !$pending) return;
        $GLOBALS['apex_trace_buf'] = [];
        try {
            $buf = (string) get_option(self::OPTION, '');
            $buf .= ($buf !== '' ? "\n" : '') . implode("\n", $pending);
            if (strlen($buf) > self::MAXLEN) $buf = substr($buf, -self::MAXLEN);
            update_option(self::OPTION, $buf, false);
            $last = end($pending);
            update_option(self::OPTION . '_last', ['at' => time(), 'line' => (string) $last, 'tail' => substr($buf, -600)], false);
        } catch (\Throwable $e) {
            // لاگ کردن نباید هرگز خودش خطا بدهد
        }
    }

    /** شروع یک اجرا: بافر را خالی کن و هدر بگذار. */
    public static function begin(string $scope): void {
        if (!self::on()) return;
        self::flush_log();
        update_option(self::OPTION, gmdate('H:i:s') . ' ▶ ' . $scope . ' | php ' . PHP_VERSION . ' mem ' . size_format(memory_get_usage(true)) . ' lim ' . ini_get('memory_limit'), false);
    }

    public static function tail(): string { return (string) get_option(self::OPTION, ''); }
    public static function last(): array { $x = get_option(self::OPTION . '_last', []); return is_array($x) ? $x : []; }
    public static function clear(): void { delete_option(self::OPTION); delete_option(self::OPTION . '_last'); }

    /**
     * 2.2.33: نگهبان حافظه.
     * روی این سایت یک Fatal با «Allowed memory size … exhausted» در class-wpdb.php
     * ثبت شده است؛ یعنی یک کوئری/حلقه آن‌قدر حافظه خورده که PHP کشته شده و
     * وردپرس صفحهٔ «خطای مهم» را نشان داده. این تابع:
     *   ۱) سقف حافظه را تا ۵۱۲MB بالا می‌برد (اگر میزبان اجازه دهد)،
     *   ۲) آستانهٔ بحرانی را برمی‌گرداند تا حلقه‌ها قبل از مرگ توقف کنند.
     */
    public static function raise_memory(int $target_mb = 512): int {
        // 2.2.37: تلاش چندمرحله‌ای — بعضی هاست‌ها فقط تا یک سقف اجازه می‌دهند
        $cur = self::memory_limit_bytes();
        $target = $target_mb * 1048576;
        if ($cur > 0 && $cur < $target) {
            foreach ([$target_mb, 512, 384, 256] as $try) {
                if ($try * 1048576 <= self::memory_limit_bytes()) continue;
                @ini_set('memory_limit', $try . 'M');
                if (self::memory_limit_bytes() > $cur) break;
            }
        }
        return self::hot_threshold();
    }

    /**
     * 2.2.37: آستانهٔ «حافظه داغ» = ۷۵٪ سقف واقعی، با حداقل ۳۲MB فاصله تا سقف.
     * قبلاً این عدد ثابت 256MB بود؛ روی هاست 512M هیچ‌وقت گرم نمی‌شد و
     * حلقه‌ها تا لحظهٔ Fatal ادامه می‌دادند.
     */
    public static function hot_threshold(): int {
        $limit = self::memory_limit_bytes();
        if ($limit <= 0) return 384 * 1048576;
        $auto = (int) ($limit * 0.75);
        $auto = min($auto, $limit - (32 * 1048576));
        if ($auto < 16 * 1048576) $auto = (int) ($limit * 0.6);
        return max(8 * 1048576, $auto);
    }

    /** 2.2.37: فاصله تا سقف حافظه (بایت) — ‎-1 یعنی نامحدود */
    public static function memory_left(): int {
        $limit = self::memory_limit_bytes();
        if ($limit <= 0) return -1;
        return max(0, $limit - memory_get_usage(true));
    }

    /**
     * 2.3.1: «چقدر می‌شود سقف را بالا برد؟» — بدون صدا زدن ini_set.
     * اگر میزبان اجازه دهد، raise_memory بعداً اعمال می‌کند؛ ولی برای تصمیم‌گیری
     * («این صفحهٔ سنگین را اصلاً باز کنم یا نه؟») همین محاسبه کافی است.
     */
    public static function memory_ceiling_bytes(int $target_mb = 512): int {
        $cur = self::memory_limit_bytes();
        $target = $target_mb * 1048576;
        if ($cur <= 0) return 0;            // نامحدود
        return max($cur, $target);
    }

    /** 2.3.1: آیا «حافظهٔ در دسترس» (با احتساب سقف قابل‌بالا بردن) برای این کار کافی است؟ */
    public static function memory_headroom_mb(int $target_mb = 512): float {
        $ceiling = self::memory_ceiling_bytes($target_mb);
        if ($ceiling <= 0) return -1;       // نامحدود
        return max(0, ($ceiling - memory_get_usage(true)) / 1048576);
    }

    public static function memory_limit_bytes(): int {
        $v = trim((string) ini_get('memory_limit'));
        if ($v === '' || $v === '-1') return -1;
        $unit = strtolower(substr($v, -1));
        $num = (float) $v;
        switch ($unit) {
            case 'g': $num *= 1024; // no break
            case 'm': $num *= 1024; // no break
            case 'k': $num *= 1024;
        }
        return (int) $num;
    }

    /** آیا به آستانهٔ خطر حافظه رسیده‌ایم؟ (برای توقف امن حلقه‌ها) */
    public static function memory_hot(int $threshold = 0): bool {
        if ($threshold <= 0) $threshold = (int) apply_filters('apex_omega_memory_hot_bytes', self::hot_threshold());
        return memory_get_usage(true) >= $threshold;
    }

    public static function memory_used_mb(): float {
        return round(memory_get_usage(true) / 1048576, 1);
    }

    /* ─────────────────────────────────────────────────────────────────────────
     * 2.2.34 — لاگ فایل داخلی (بدون نیاز به دسترسی به debug.log هاست)
     * ───────────────────────────────────────────────────────────────────────── */
    const LOG_FILE = 'apex-omega-error.log';
    const LOG_MAX_BYTES = 262144; // 256KB

    public static function log_file(): string {
        $dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : sys_get_temp_dir();
        return rtrim($dir, '/\\') . '/' . self::LOG_FILE;
    }

    public static function log_read(int $max_bytes = 60000): string {
        $f = self::log_file();
        if (!is_readable($f)) return '';
        $size = (int) @filesize($f);
        $fh = @fopen($f, 'rb');
        if (!$fh) return '';
        if ($size > $max_bytes) @fseek($fh, $size - $max_bytes);
        $out = (string) @stream_get_contents($fh);
        @fclose($fh);
        return $out;
    }

    public static function log_clear(): void {
        $f = self::log_file();
        if (is_file($f)) @unlink($f);
        self::clear();
    }

    /** آیا می‌توان در wp-content نوشت؟ (برای نمایش وضعیت در پنل) */
    public static function log_writable(): bool {
        $f = self::log_file();
        if (is_file($f)) return is_writable($f);
        $dir = dirname($f);
        return is_dir($dir) && is_writable($dir);
    }

    /**
     * ثبت خطای PHP در فایل داخلی + option. فقط خطاهای مهم (Warning/Error)،
     * نه Notice — تا فایل پر نشود.
     */
    public static function install_error_logger(): void {
        // نکته (2.2.34): از static استفاده نمی‌کنیم — اگر وضعیت بین ریکوئست‌ها
        // بازنشانی شود، هندلر باید دوباره نصب شود. با فلگ سراسری تضمین می‌شود.
        if (empty($GLOBALS['apex_logger_installed'])) {
            $GLOBALS['apex_logger_installed'] = true;
            /**
             * 2.2.40: فقط هشدارهای مربوط به خود افزونه ثبت می‌شوند.
             * قبلاً هر Warning سراسری (سایر افزونه‌ها، ووکامرس، جت‌پک…) با file_put_contents
             * در لاگ نوشته می‌شد — روی سایت پرافزونه این کار هم کندی و هم ریسک حافظه
             * اضافه می‌کرد. حالا فیلتر مسیر داریم و خطاهای بیگانه فقط به وردپرس می‌رسند.
             */
            set_error_handler(function ($errno, $errstr, $errfile = '', $errline = 0) {
                if (!(error_reporting() & $errno)) return false; // با @ خاموش شده
                if (!in_array($errno, [E_WARNING, E_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR, E_CORE_WARNING, E_COMPILE_WARNING], true)) {
                    return false;
                }
                $f = str_replace('\\', '/', (string) $errfile);
                if (stripos($f, '/apex-omega/') === false && stripos($f, 'apex_omega') === false) {
                    return false; // خطای افزونه‌های دیگر — به ما ربطی ندارد
                }
                self::file_append($errno, $errstr, $errfile, $errline);
                return false; // بگذار هندلرهای بعدی/وردپرس هم اجرا شوند
            }, 0);
        }
        // خطاهای Fatal/Parse به error handler نمی‌رسند → از shutdown خوانده می‌شوند
        if (empty($GLOBALS['apex_logger_shutdown'])) {
            $GLOBALS['apex_logger_shutdown'] = true;
            register_shutdown_function(function () {
                $e = error_get_last();
                if (!$e) return;
                if (!in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) return;
                self::file_append($e['type'], '[FATAL] ' . (string)($e['message'] ?? ''), (string)($e['file'] ?? ''), (int)($e['line'] ?? 0));
                // 2.2.35: آخرین کوئری‌ها را هم بنویس — تنها راه فهمیدن مقصر بعد از مرگ
                self::dump_recent_queries('fatal');
                $log = get_option('apex_omega_fatal_log', []);
                if (!is_array($log)) $log = [];
                $log['last_any'] = [
                    'at' => time(),
                    'msg' => substr((string)($e['message'] ?? ''), 0, 240),
                    'file' => basename((string)($e['file'] ?? '')) . ':' . (int)($e['line'] ?? 0),
                ];
                update_option('apex_omega_fatal_log', $log, false);
            });
        }
    }

    public static function file_append_raw(string $text): void {
        $f = self::log_file();
        if (is_file($f) && (int) @filesize($f) > self::LOG_MAX_BYTES) @unlink($f);
        @file_put_contents($f, $text, FILE_APPEND | LOCK_EX);
    }

    private static function file_append(int $type, string $msg, string $file, int $line): void {
        $f = self::log_file();
        if (is_file($f) && (int) @filesize($f) > self::LOG_MAX_BYTES) @unlink($f);
        $name = 'E' . $type;
        $line_str = sprintf(
            "[%s] %s: %s in %s:%d | page=%s | user=%d | mem=%sMB\n",
            gmdate('Y-m-d H:i:s'),
            $name,
            preg_replace('/\s+/', ' ', $msg),
            $file,
            $line,
            // 2.3.2: در پیشخوان، صفحه‌هایی مثل plugins.php/?activate=true پارامتر page
            // ندارند و قبلاً «front» ثبت می‌شد — همین باعث سردرگمی در لاگ بود.
            isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page']))
                : ((defined('DOING_AJAX') && DOING_AJAX) ? 'ajax'
                : ((defined('DOING_CRON') && DOING_CRON) ? 'cron'
                : (isset($_SERVER['REQUEST_URI']) && strpos((string) $_SERVER['REQUEST_URI'], '/wp-admin/') !== false ? 'admin' : 'front'))),
            function_exists('get_current_user_id') ? (int) get_current_user_id() : 0,
            self::memory_used_mb()
        );
        @file_put_contents($f, $line_str, FILE_APPEND | LOCK_EX);
    }

    /* ─────────────────────────────────────────────────────────────────────────
     * 2.2.35 — ردیاب کوئری‌های سنگین
     * Fatal در class-wpdb.php رخ می‌دهد و بعد از مرگ، هیچ backtrace‌ای نیست.
     * پس آخرین کوئری‌ها را در حافظه نگه می‌داریم و «فقط وقتی Fatal شد» در لاگ
     * می‌نویسیم تا ببینیم چه کسی ۲۲۴ مگابایت حافظه خواسته است.
     * ───────────────────────────────────────────────────────────────────────── */
    const Q_KEEP = 12;

    public static function install_query_trace(): void {
        if (empty($GLOBALS['apex_q_trace_installed']) && function_exists('add_filter')) {
            $GLOBALS['apex_q_trace_installed'] = true;
            add_filter('query', function ($query) {
                if (!is_string($query) || $query === '') return $query;
                $q = preg_replace('/\s+/', ' ', $query);
                $len = strlen($q);
                if ($len > 400) $q = substr($q, 0, 400) . ' …(+' . ($len - 400) . 'B)';
                if (!isset($GLOBALS['apex_q_buf']) || !is_array($GLOBALS['apex_q_buf'])) $GLOBALS['apex_q_buf'] = [];
                $GLOBALS['apex_q_buf'][] = $q;
                if (count($GLOBALS['apex_q_buf']) > self::Q_KEEP) {
                    $GLOBALS['apex_q_buf'] = array_slice($GLOBALS['apex_q_buf'], -self::Q_KEEP);
                }
                $GLOBALS['apex_q_total'] = (int) ($GLOBALS['apex_q_total'] ?? 0) + 1;
                // 2.2.37: ردپای زنده از هر کوئری گران (SELECT بدون LIMIT روی جدول‌های بزرگ)
                // تا اگر همان لحظه Fatal شد، مقصر در لاگ باشد و نیاز به بازتولید نباشد.
                if (preg_match('/^\s*SELECT\b/i', $q) && !preg_match('/\bLIMIT\b/i', $q) && $len > 4000) {
                    // 2.2.38: فقط کوئری‌های واقعاً بزرگ (نه هر SELECT وردپرسی) و حداکثر
                    // یکی در هر ۱۰ ثانیه؛ قبلاً همین خط لاگ را از ۶KB به ۱۳۶KB رساند.
                    $now = time();
                    if ($now - (int) ($GLOBALS['apex_q_log_at'] ?? 0) >= 10) {
                        $GLOBALS['apex_q_log_at'] = $now;
                        $fp = self::log_file();
                        if (is_file($fp) && (int) @filesize($fp) > self::LOG_MAX_BYTES) @unlink($fp);
                        @file_put_contents($fp, sprintf(
                            "[%s] BIG-QUERY (%dB) mem=%sMB :: %s\n",
                            gmdate('Y-m-d H:i:s'), $len, self::memory_used_mb(), substr($q, 0, 500)
                        ), FILE_APPEND | LOCK_EX);
                    }
                }
                // بزرگ‌ترین کوئری این ریکوئست را هم نگه دار
                if (!isset($GLOBALS['apex_q_max_len']) || $len > (int) $GLOBALS['apex_q_max_len']) {
                    $GLOBALS['apex_q_max_len'] = $len;
                    $GLOBALS['apex_q_max'] = substr($q, 0, 600);
                }
                return $query;
            }, 1);
        }
    }

    /** نوشتن آخرین کوئری‌ها در لاگ — فقط در لحظهٔ Fatal یا وقتی حافظه داغ است. */
    public static function dump_recent_queries(string $reason = 'fatal'): void {
        $buf = $GLOBALS['apex_q_buf'] ?? [];
        if (!is_array($buf) || !$buf) return;
        $head = sprintf(
            '--- %s: request=%s | queries=%d | max_len=%dB | mem=%sMB | peak=%sMB ---',
            $reason,
            isset($_SERVER['REQUEST_URI']) ? substr((string) $_SERVER['REQUEST_URI'], 0, 160) : '-',
            (int) ($GLOBALS['apex_q_total'] ?? 0),
            (int) ($GLOBALS['apex_q_max_len'] ?? 0),
            self::memory_used_mb(),
            round(memory_get_peak_usage(true) / 1048576, 1)
        );
        $lines = [$head];
        if (!empty($GLOBALS['apex_q_max'])) $lines[] = 'BIGGEST: ' . $GLOBALS['apex_q_max'];
        foreach (array_slice($buf, -6) as $i => $q) $lines[] = 'Q' . ($i + 1) . ': ' . $q;
        self::file_append_raw(implode("\n", $lines) . "\n");
        $GLOBALS['apex_q_buf'] = [];
    }

    /**
     * مارک «این پست شروع شد / تمام شد» — اگر فقط «شروع شد» بماند، همان پست مقصر است.
     */
    public static function post(int $post_id, string $phase): void {
        self::log($phase, ['post' => $post_id, 'mem' => size_format(memory_get_usage(true)), 't' => round(microtime(true) - ($GLOBALS['apex_t0'] ?? microtime(true)), 2)]);
    }
}
