<?php
namespace ApexOmega\Core;

if (!defined('ABSPATH')) exit;

class Plugin {

    /** @var bool جلوگیری از init دوباره اگر دو نسخهٔ افزونه هم‌زمان فعال باشند */
    private static $booted = false;

    public function init(): void {
        /**
         * 2.3.8 — «Cannot redeclare class ApexOmega\Core\Database».
         *
         * شاهد واقعی (debug.log، ۱۹:۰۸): یک پوشهٔ دوم با نام `apex-omega-`
         * در کنار پوشهٔ اصلی وجود داشت و هر دو فعال بودند؛ پس هر کلاس دو بار
         * تعریف می‌شد و وردپرس با Fatal می‌افتاد. آن پوشه باید حذف شود
         * (از «افزونه‌ها» نسخهٔ تکراری را پاک کنید) — ولی افزونه هم باید
         * محافظت کند: اگر init دوباره صدا زده شد، بی‌صدا برگرد.
         */
        if (self::$booted) return;
        self::$booted = true;
        // 2.3.5: کلاس‌های سنگین فقط همین‌جا (plugins_loaded، یک‌بار) بارگذاری
        // می‌شوند — نه در init یا admin_init. سگمنت‌های admin/class-bulk و
        // comment/artist هم فقط در مسیر خودشان لود می‌شوند.
        foreach ([
            'ApexOmega\\Core\\Scheduler' => 'includes/class-scheduler.php',
            'ApexOmega\\Core\\Ajax'      => 'includes/class-ajax.php',
            'ApexOmega\\Core\\Rest'      => 'includes/class-rest.php',
        ] as $__c => $__f) {
            if (!class_exists($__c, false) && function_exists('apex_omega_require')) {
                apex_omega_require($__f);
            }
        }

        // مایگریشن بی‌دردسر برای 1.2.2: اگر جدول اسنپ‌شات نیست، بساز (بدون نیاز به غیرفعال/فعال)
        /**
         * 2.3.5 — «هر بار ورود به پیشخوان، هشت جدول نساز».
         *
         * کد قبلی: در هر بازدید پیشخوان یک SHOW TABLES می‌زد و اگر جدول snapshots
         * نبود create_tables() را صدا می‌زد — بدون هیچ سقفی. یعنی روی سایت
         * نیمه‌فعال، هر صفحهٔ wp-admin (حتی plugins.php) می‌توانست dbDelta هشت
         * جدول را اجرا کند. این دقیقاً همان صفحه‌ای است که در لاگ واقعی مرده بود.
         *
         * سه محافظ اضافه شد:
         *  ۱) فقط با مجوز مدیریت و فقط هر ۵ دقیقه (transient)
         *  ۲) اگر حافظه تنگ است یا سابقهٔ Fatal هست، ساخته نمی‌شود (به تعویق می‌افتد)
         *  ۳) اگر نسخهٔ دیتابیس از قبل ثبت شده، این جا اصلاً کاری نمی‌کند
         */
        add_action('admin_init', function(){
            if (function_exists('apex_omega_user_can_manage') && !apex_omega_user_can_manage()) return;
            if ((int) get_transient('apex_omega_schema_check_lock')) return;
            set_transient('apex_omega_schema_check_lock', 1, 300);

            /**
             * 2.3.6 — 🔴 ریشهٔ واقعی Fatal «۴۴۸ مگابایت» همین‌جا بود.
             *
             * سه باگ روی هم:
             *  ۱) نگهبان فقط `enc1:` و `b64:` را می‌شناخت، نه `enc2:` که فرمت
             *     جاری است → مقدار سالم «رمزنشده» دیده می‌شد.
             *  ۲) `apex_omega_encrypt` خروجی را `bin2hex` می‌کند → هر پاس دو برابر.
             *  ۳) تابع بی‌قید روی هر بازدید ادمین اجرا می‌شد → رشد نمایی:
             *     1MB → 1.9 → 3.8 → 7.6 → … → 112MB (که در گزارش دیدید).
             *
             * اصلاح: پیشوند با یک تابع مشترک بررسی می‌شود (نه لیست دستی)، هرگز
             * مقدار بزرگ رمز نمی‌شود، و اگر اندازهٔ آپشن از سقف رد شود فقط
             * *گزارش* می‌شود — نه رمزگذاری مجدد.
             */
            $__ai_key = (string) \ApexOmega\Core\AI_Helper::OPTION_KEY;
            $__ai_bytes = function_exists('apex_omega_option_bytes') ? apex_omega_option_bytes($__ai_key) : 0;
            $__ai_cap = 262144; // 256KB: یک کلید API هرگز این‌قدر نیست
            if ($__ai_bytes > $__ai_cap) {
                // مقدار خراب/متورم — دست نزن، فقط یک‌بار در لاگ بنویس تا دوباره
                // خوانده و دوباره‌سازی نشود.
                if (!(int) get_transient('apex_omega_ai_opt_oversize_logged')) {
                    set_transient('apex_omega_ai_opt_oversize_logged', 1, 3600);
                    apex_omega_boot_log('AI settings option is ' . round($__ai_bytes / 1048576, 1) . 'MB — NOT re-encrypting (2.3.6 guard). Fix via ?apex_action=ai_reset');
                }
            } else {
                // مهاجرت کلید AI فقط اگر واقعاً رمز نشده باشد
                $ai_opt = get_option(\ApexOmega\Core\AI_Helper::OPTION_KEY, []);
                if (is_array($ai_opt) && !empty($ai_opt['api_key'])
                    && function_exists('apex_omega_is_encrypted')
                    && !apex_omega_is_encrypted((string) $ai_opt['api_key'])) {
                    $ai_opt['api_key'] = apex_omega_encrypt($ai_opt['api_key']);
                    update_option(\ApexOmega\Core\AI_Helper::OPTION_KEY, $ai_opt, false);
                }
            }

            // اگر schema قبلاً ساخته و ثبت شده، هیچ کوئری‌ای لازم نیست
            $want = (string) Database::VERSION;
            if ((string) get_option('apex_omega_db_version', '') === $want) return;

            if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) {
                update_option('apex_omega_db_pending', time(), false);
                apex_omega_boot_log('DB: schema check deferred (memory tight) on ' . (isset($GLOBALS['pagenow']) ? $GLOBALS['pagenow'] : 'admin'));
                return;
            }
            global $wpdb;
            $t = Database::table_snapshots();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
                Database::create_tables();
            }
        }, 5);
        Scheduler::init();
        Adapter_KKSR::register_display_filters();

        // هوک رأی واقعی جدید -> اگر برنامه فعال است، آن را به حالت نیازمند بررسی ببر
        add_action('kksr_vote', [$this, 'on_kksr_vote'], 10, 2);
        add_action('apex_omega_kksr_updated', [$this, 'on_kksr_manage_update'], 10, 5);
        add_action('apex_omega_views_updated', [$this, 'on_views_manage_update'], 10, 5);

        // Ajax و REST
        if (class_exists('\ApexOmega\Core\Ajax')) {
            Ajax::init();
        }
        if (class_exists('\ApexOmega\Core\Rest')) {
            Rest::init();
        }

        // مدیریت کش: پس از تغییر آمار، کش پست را پاک کن
        add_action('apex_omega_kksr_updated', [$this, 'purge_cache'], 20, 5);
        add_action('apex_omega_views_updated', [$this, 'purge_cache_views'], 20, 5);

        // توزیع خودکار روزانه
        add_action('apex_omega_auto_tier_tick', [$this, 'run_auto_tier']);

        // REST v2 — 2.0-alpha
        // 2.3.5: REST v2 را فقط برای درخواست‌های REST بارگذاری کن (نه هر بازدید)
        $__is_rest = (defined('REST_REQUEST') && REST_REQUEST)
            || (isset($_SERVER['REQUEST_URI']) && strpos((string) $_SERVER['REQUEST_URI'], '/wp-json') !== false);
        if ($__is_rest) {
            if (!class_exists('\\ApexOmega\\Core\\RestV2', false) && function_exists('apex_omega_require')) {
                apex_omega_require('includes/class-rest-v2.php');
            }
            if (class_exists('\\ApexOmega\\Core\\RestV2')) {
                RestV2::init();
            }
        }

        // هشدار ادمین
        add_action('wp_ajax_apex_heal_cron', ['\\ApexOmega\\Core\\Scheduler', 'ajax_heal_cron']);
        add_action('admin_notices', [$this, 'admin_notices']);
    }

    public function run_auto_tier(): void {
        $auto = get_option('apex_omega_auto_tier', []);
        if (empty($auto['enabled']) || empty($auto['counts'])) return;
        $filters = $auto['filters'] ?? ['category'=>'all','post_type'=>'any'];
        $filters['exclude_recent_days'] = 7;
        \ApexOmega\Core\TierManager::apply_distribution($auto['counts'], $filters);
        error_log('[APEX Ω] auto tier distribution executed (7-day filter)');
    }

    public function on_kksr_vote($post_id, $rating): void {
        // این هوک توسط kk Star Ratings در نسخه‌های جدید فراخوانی می‌شود
        // بررسی کن آیا برنامه فعالی برای این پست وجود دارد
        $post_id = (int) $post_id;
        $schedules = Scheduler::get_schedules_for_post($post_id, 'active');
        if (empty($schedules)) return;

        foreach ($schedules as $sch) {
            if (in_array($sch['field_type'], ['kksr_casts','kksr_ratings','kksr_avg','kksr_combined'], true)) {
                global $wpdb;
                $table = Database::table_schedules();
                $now = current_time('mysql'); $now_gmt = current_time('mysql', true);
                $wpdb->update($table, [
                    'status' => 'needs_review',
                    'last_error' => sprintf('رأی واقعی جدید ثبت شد (امتیاز %s). برنامه برای جلوگیری از تداخل متوقف شد. لطفاً بررسی و در صورت نیاز ادامه دهید.', $rating),
                    'updated_at' => $now,
                    'updated_at_gmt' => $now_gmt,
                ], ['id' => $sch['id']]);

                // لاگ
                History::log($post_id, $sch['field_type'], $sch['last_value'] ?? '', $sch['target_value'], 'real_vote_interrupt', null, apex_omega_generate_uuid(), (int)$sch['id'], ['rating'=>$rating]);
            }
        }
    }

    public function on_kksr_manage_update(int $post_id, array $old, array $new, string $source, ?string $exec): void {
        if ($source === 'scheduled') return;
        // اگر مدیریت دستی انجام شد و برنامه فعال وجود دارد، آن را به needs_review ببر
        $schedules = Scheduler::get_schedules_for_post($post_id, 'active');
        if (empty($schedules)) return;
        // فقط اگر تغییر دستی بزرگ باشد
        foreach ($schedules as $sch) {
            if (in_array($sch['field_type'], ['kksr_casts','kksr_ratings','kksr_avg','kksr_combined'], true)) {
                global $wpdb;
                $table = Database::table_schedules();
                $now = current_time('mysql'); $now_gmt = current_time('mysql', true);
                $wpdb->update($table, [
                    'status' => 'needs_review',
                    'last_error' => 'تغییر دستی خارج از برنامه شناسایی شد. برای جلوگیری از تداخل، برنامه متوقف شد.',
                    'updated_at' => $now,
                    'updated_at_gmt' => $now_gmt,
                ], ['id' => $sch['id']]);
            }
        }
    }

    public function on_views_manage_update(int $post_id, int $old, int $new, string $source, ?string $exec): void {
        if ($source === 'scheduled') return;
        $schedules = Scheduler::get_schedules_for_post($post_id, 'active');
        if (empty($schedules)) return;
        foreach ($schedules as $sch) {
            if ($sch['field_type'] === 'views') {
                global $wpdb;
                $table = Database::table_schedules();
                $now = current_time('mysql'); $now_gmt = current_time('mysql', true);
                $wpdb->update($table, [
                    'status' => 'needs_review',
                    'last_error' => 'تغییر دستی بازدید خارج از برنامه شناسایی شد.',
                    'updated_at' => $now,
                    'updated_at_gmt' => $now_gmt,
                ], ['id' => $sch['id']]);
            }
        }
    }

    public function purge_cache(...$args): void {
        // سازگاری با افزونه‌های کش رایج
        if (function_exists('rocket_clean_post')) {
            $post_id = $args[0] ?? null;
            if ($post_id) rocket_clean_post($post_id);
        }
        if (function_exists('w3tc_flush_post')) {
            w3tc_flush_post($args[0] ?? 0);
        }
        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_post', $args[0] ?? 0);
        }
        // کش آبجکت
        if (function_exists('wp_cache_flush')) {
            // فقط متای پست را پاک کن، نه کل کش
            // wp_cache_flush سنگین است؛ از آن صرف‌نظر می‌کنیم
        }
    }
    public function purge_cache_views(...$args): void {
        $this->purge_cache(...$args);
    }

    /**
     * 2.2.41: «نوتیس هیچ‌وقت نباید پیشخوان را بشکند».
     * هر نوتیس جداگانه در try/catch اجرا می‌شود؛ اگر دادهٔ بد/کلاس ناموجود باعث خطا
     * شد، نوتیس رد می‌شود و بقیهٔ پیشخوان سالم می‌ماند.
     */
    public function admin_notices(): void {
        try {
            $this->render_admin_notices();
        } catch (\Throwable $e) {
            if (class_exists('\\ApexOmega\\Core\\Trace')) {
                \ApexOmega\Core\Trace::file_append_raw(sprintf(
                    "[%s] NOTICE FAIL: %s @ %s:%d\n",
                    gmdate('Y-m-d H:i:s'), $e->getMessage(), basename($e->getFile()), $e->getLine()
                ));
            }
        }
    }

    private function render_admin_notices(): void {
        if (get_transient('apex_omega_activated')) {
            delete_transient('apex_omega_activated');
            echo '<div class="notice notice-success is-dismissible"><p><strong>APEX Ω</strong> ' . esc_html__('با موفقیت فعال شد. به منوی «آمار پیشرفته» بروید.', 'apex-omega') . '</p></div>';
        }
        if (get_transient('apex_omega_deactivated')) {
            delete_transient('apex_omega_deactivated');
        }

        // هشدار WP-Cron
        $settings = get_option('apex_omega_settings', []);
        if (!empty($settings['enable_real_cron_hint']) && defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('هشدار APEX Ω: WP-Cron غیرفعال است (DISABLE_WP_CRON). زمان‌بندی دقیق نیاز به Cron واقعی سرور دارد. به مستندات مراجعه کنید.', 'apex-omega') . '</p></div>';
        }

        // ⏱ کرون مرده است؟ (این همان چیزی است که «چند روز هیچ تغییری نکرد» را توضیح می‌دهد)
        if (apex_omega_user_can_manage() && class_exists('\\ApexOmega\\Core\\Scheduler')) {
            try {
                $h = \ApexOmega\Core\Scheduler::health();
            } catch (\Throwable $e) {
                $h = [];
                if (class_exists('\\ApexOmega\\Core\\Trace')) {
                    \ApexOmega\Core\Trace::file_append_raw(sprintf("[%s] HEALTH FAIL: %s\n", gmdate('Y-m-d H:i:s'), $e->getMessage()));
                }
            }
            if (!is_array($h) || !isset($h['cron_disabled'])) {
                $h = [];
            }
            if ($h) {
            $rep = $h['report'] ?? [];
            $url = admin_url('admin.php?page=apex-omega-automation');
            $outdated = (bool) apply_filters('apex_omega_show_stale_notice', !empty($h['is_stalled']));
            if ($outdated) {
                $why = [];
                if ($h['cron_disabled']) $why[] = 'DISABLE_WP_CRON در wp-config روشن است';
                if ($h['minutes_since_last_run'] < 0) $why[] = 'هیچ اجرای ثبت‌شده‌ای وجود ندارد';
                elseif ($h['minutes_since_last_run'] > 45) $why[] = 'آخرین اجرا ' . number_format_i18n($h['minutes_since_last_run']) . ' دقیقه پیش';
                if ($h['overdue_main'] > 1800) $why[] = 'زمان اجرای بعدی ' . number_format_i18n((int)round($h['overdue_main'] / 60)) . ' دقیقه گذشته';
                echo '<div class="notice notice-error"><p><strong>APEX Ω:</strong> ' . esc_html__('تیک زمان‌بندی عقب افتاده — آمار تا اجرای بعدی عوض نمی‌شود.', 'apex-omega');
                if ($why) echo ' <small>(' . esc_html(implode(' · ', $why)) . ')</small>';
                echo ' <a class="button button-small" href="' . esc_url($url) . '#apex-cron-fix">' . esc_html__('ترمیم و اجرای فوری', 'apex-omega') . '</a></p></div>';
            }
            // 🔴 موتورها خاموش‌اند — کرون سالم هم فایده ندارد
            if (!empty($h['no_work'])) {
                echo '<div class="notice notice-error"><p><strong>APEX Ω:</strong> '
                    . esc_html__('هر سه موتور خودکار خاموش‌اند؛ تا روشن نشوند هیچ بازدید/امتیازی اضافه نمی‌شود.', 'apex-omega')
                    . ' <a class="button button-small" href="' . esc_url($url) . '">' . esc_html__('روشن کردن همه', 'apex-omega') . '</a></p></div>';
            }
            // 📊 آخرین تغییر واقعی + دلیل توقف
            if (!empty($h['is_dead']) || (!empty($rep['reasons']) && isset($rep['views']['days_ago']) && $rep['views']['days_ago'] >= 1)) {
                $last = 'نامشخص';
                if (!empty($rep['views']['last'])) {
                    $d = (int)$rep['views']['days_ago'];
                    $last = $d >= 2 ? number_format_i18n($d) . ' روز پیش' : number_format_i18n(max(1, (int)$rep['views']['hours_ago'])) . ' ساعت پیش';
                }
                echo '<div class="notice notice-warning"><p><strong>APEX Ω:</strong> ';
                echo esc_html__('آخرین تغییر ثبت‌شده در بازدید: ', 'apex-omega') . '<strong>' . esc_html($last) . '</strong>';
                if (!empty($rep['reasons'])) {
                    echo '<br><small>' . esc_html(implode(' ', array_map(function ($r) { return $r['text']; }, $rep['reasons']))) . '</small>';
                }
                echo ' <a href="' . esc_url($url) . '">' . esc_html__('جزئیات', 'apex-omega') . '</a></p></div>';
            }
            $ai = $h['ai'] ?? [];
            if (!empty($ai['down'])) {
                $url2 = admin_url('admin.php?page=apex-omega-settings');
                echo '<div class="notice notice-warning"><p><strong>APEX Ω:</strong> ' . esc_html__('سرویس هوش مصنوعی پاسخ نمی‌دهد — کامنت‌ها فعلاً بدون AI (از استخر محلی) ساخته می‌شوند.', 'apex-omega');
                if (!empty($ai['last_failure']['reason'])) echo ' <small>' . esc_html($ai['last_failure']['reason']) . '</small>';
                echo ' <a href="' . esc_url($url2) . '">' . esc_html__('تنظیمات AI', 'apex-omega') . '</a></p></div>';
            }
            } // end if ($h) — 2.2.41
        }

        // 🧯 2.2.37: پیشنهاد روشن کردن حالت سبک برای هاست‌های کم‌حافظه (512MB یا کمتر)
        if (apex_omega_user_can_manage() && !apex_omega_light_mode() && !get_option('apex_omega_light_suggest_off')) {
            $lim = class_exists('\\ApexOmega\\Core\\Trace') ? \ApexOmega\Core\Trace::memory_limit_bytes() : -1;
            if ($lim > 0 && $lim <= 536870912) {
                $last = get_option('apex_omega_fatal_log', []);
                $mem_fatals = 0;
                if (is_array($last) && !empty($last['events'])) {
                    foreach ($last['events'] as $ev) {
                        if (stripos((string)($ev['msg'] ?? ''), 'memory size') !== false) $mem_fatals++;
                    }
                }
                echo '<div class="notice notice-warning"><p><strong>APEX Ω:</strong> '
                    . esc_html(sprintf('سقف حافظهٔ این هاست %sMB است%s. با روشن کردن «حالت سبک» عملیات‌های سنگین سبک‌تر اجرا می‌شوند و خطای Allowed memory size دیگر پیش نمی‌آید.', round($lim / 1048576), $mem_fatals ? ' و ' . $mem_fatals . ' خطای حافظه در لاگ دارید' : ''))
                    . ' <a class="button button-primary" href="' . esc_url(wp_nonce_url(add_query_arg('apex_light', '1'), 'apex_light')) . '">'
                    . esc_html('روشن کردن حالت سبک') . '</a></p></div>';
            }
        }

        // 🍃 2.2.37: حالت سبک روشن است — یک‌بار توضیح بده چرا سایت «آرام» است
        if (apex_omega_user_can_manage() && function_exists('apex_omega_light_mode') && apex_omega_light_mode()
            && !get_option('apex_omega_light_notice_off')) {
            echo '<div class="notice notice-info is-dismissible"><p><strong>APEX Ω — حالت سبک:</strong> '
                . esc_html('عملیات گروهی سنگین، برنامه‌های زمان‌بندی و درخواست‌های AI موقتاً متوقف‌اند تا هاست خطای حافظه ندهد. آمار و نمایش سایت سالم است.')
                . ' <a href="' . esc_url(wp_nonce_url(add_query_arg('apex_light', '0'), 'apex_light')) . '">'
                . esc_html('خاموش کردن حالت سبک') . '</a>'
                . ' · <a href="' . esc_url(wp_nonce_url(add_query_arg('apex_light_notice_off', '1'), 'apex_light_notice_off')) . '">' . esc_html('بستن این پیام') . '</a></p></div>';
        }

        // 🛑 2.2.36: قفل عملیات سنگین به‌خاطر خطاهای حافظه
        if (apex_omega_user_can_manage() && function_exists('apex_omega_heavy_allowed') && !apex_omega_heavy_allowed()) {
            $mins = (int) ceil(apex_omega_heavy_block_seconds() / 60);
            echo '<div class="notice notice-error"><p><strong>APEX Ω:</strong> '
                . esc_html('به دلیل خطای کمبود حافظه، عملیات سنگین تا ' . number_format_i18n($mins) . ' دقیقهٔ دیگر قفل است — سایت سالم می‌ماند.')
                . ' <a class="button button-small" href="' . esc_url(wp_nonce_url(add_query_arg('apex_light', '1'), 'apex_light')) . '">'
                . esc_html__('روشن کردن حالت سبک و آزاد کردن قفل', 'apex-omega') . '</a></p></div>';
        }

        // 🐞 آخرین Fatal Error ثبت‌شده توسط محافظ (فایل مستقل از لود افزونه)
        if (apex_omega_user_can_manage() && empty($_GET['apex_err_dismiss'])) {
            $flog = get_option('apex_omega_fatal_log', []);
            $flast = is_array($flog) && !empty($flog['last']) ? $flog['last'] : [];
            if (!empty($flast['msg']) && (time() - (int)($flast['at'] ?? 0)) < 7 * DAY_IN_SECONDS) {
                echo '<div class="notice notice-error"><p><strong>APEX Ω — خطای مرگبار (Fatal):</strong> '
                    . '<code>' . esc_html($flast['msg']) . '</code>'
                    . ' <small>(' . esc_html($flast['file'] ?? '') . ' — ' . esc_html(human_time_diff((int)($flast['at'] ?? time()), time())) . ' پیش)</small>'
                    . ' <a class="button button-small" href="' . esc_url(admin_url('admin.php?page=apex-omega-automation')) . '">' . esc_html__('پاک‌سازی و بررسی', 'apex-omega') . '</a></p></div>';
            }
        }

        // 🐞 آخرین خطای اجرایی (برای وقتی صفحهٔ «خطای مهم» می‌آید و به لاگ هاست دسترسی نداری)
        if (apex_omega_user_can_manage()) {
            $err = get_option('apex_omega_last_error', []);
            if (is_array($err) && !empty($err['message']) && (time() - (int)($err['at'] ?? 0)) < 7 * DAY_IN_SECONDS && empty($_GET['apex_err_dismiss'])) {
                $when = !empty($err['at']) ? human_time_diff((int)$err['at'], time()) . ' پیش' : '';
                echo '<div class="notice notice-error"><p><strong>APEX Ω — خطای اجرایی:</strong> '
                    . esc_html($err['message'])
                    . ($when ? ' <small>(' . esc_html($when) . ' — ' . esc_html($err['where'] ?? '') . ')</small>' : '')
                    . ' <a href="' . esc_url(add_query_arg('apex_err_dismiss', '1')) . '">' . esc_html__('پاک کردن', 'apex-omega') . '</a></p></div>';
            }
            if (!empty($_GET['apex_err_dismiss'])) delete_option('apex_omega_last_error');
        }

        // بررسی برنامه‌های نیازمند بررسی
        if (apex_omega_user_can_manage()) {
            global $wpdb;
            $table = Database::table_schedules();
            // 2.2.41: اگر جدول ساخته نشده باشد، این کوئری خطای دیتابیس می‌دهد و
            // وردپرس صفحهٔ «خطای مهم» نشان می‌دهد. اول وجود جدول را چک کن.
            $has_table = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
            $needs = $has_table ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status = %s", 'needs_review')) : 0;
            if ($needs > 0) {
                $url = admin_url('admin.php?page=apex-omega');
                echo '<div class="notice notice-warning"><p>' . sprintf(esc_html__('%s برنامه نیازمند بررسی وجود دارد.', 'apex-omega'), $needs) . ' <a href="' . esc_url($url) . '">' . esc_html__('مشاهده', 'apex-omega') . '</a></p></div>';
            }
        }
    }
}
