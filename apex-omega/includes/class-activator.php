<?php
namespace ApexOmega\Core;

if (!defined('ABSPATH')) exit;

class Activator {
    public static function activate(): void {
        /**
         * 2.3.1 — فعال‌سازی «هیچ‌وقت نباید بمیرد».
         *
         * لاگ واقعی: هنگام زدن «فعال» در plugins.php، سایت با ۸۲MB مصرف و سابقهٔ
         * Fatal حافظه، همان‌جا با «یک خطای مهم در این وب‌سایت» می‌مرد؛ چون تمام
         * کارهای این تابع (ساختن ۷ جدول با dbDelta، ثبت کرون، گزینه‌ها) در یک
         * ریکوئست انجام می‌شد. حالا هر مرحله جدا و در try/catch است، و اگر
         * مراحلی انجام نشوند فقط «کارهای باقی‌مانده» ثبت می‌شوند تا در ریکوئست
         * بعدی (که همیشه سبک‌تر است) کامل شوند.
         */
        $pending = [];
        try {
            if (version_compare(PHP_VERSION, APEX_OMEGA_MIN_PHP, '<')) {
                wp_die(esc_html__('APEX Ω نیاز به PHP 7.4 یا بالاتر دارد.', 'apex-omega'));
            }
        } catch (\Throwable $e) {
            return;
        }

        try {
            Database::create_tables();
        } catch (\Throwable $e) {
            $pending[] = 'db';
            error_log('[APEX Ω] activate: tables deferred — ' . $e->getMessage());
        }

        // نقش و قابلیت
        try {
            $role = get_role('administrator');
            if ($role && !$role->has_cap('apex_manage_statistics')) {
                $role->add_cap('apex_manage_statistics');
            }
        } catch (\Throwable $e) {
            $pending[] = 'cap';
        }

        // تنظیمات پیش‌فرض
        $defaults = [
            'large_drop_threshold_percent' => 20,
            'max_default_step_views' => 500,
            'max_default_percent' => 15,
            'lock_ttl' => 120,
            'enable_real_cron_hint' => true,
            'db_version' => Database::VERSION,
        ];
        try {
            if (!get_option('apex_omega_settings')) {
                add_option('apex_omega_settings', $defaults);
            }
        } catch (\Throwable $e) {
            $pending[] = 'settings';
        }

        // 2.3.1: اگر سابقهٔ Fatal حافظه داریم، کرون را همین‌جا نساز؛ در init بعدی
        // maybe_heal_cron خودش می‌سازد (آن مسیر سبک و idempotent است).
        try {
            if (function_exists('apex_omega_memory_tight') && apex_omega_memory_tight()) {
                $pending[] = 'cron';
            } else {
                Scheduler::ensure_cron();
            }
        } catch (\Throwable $e) {
            $pending[] = 'cron';
        }

        // 2.3.1: اگر مرحله‌ای رد شد ولی همین الان جا داریم، همان‌جا یک‌بار دیگر
        // (بدون خطا) تلاش کن تا حالت عادی هیچ تغییری نکند.
        if ($pending && function_exists('apex_omega_memory_tight') && !apex_omega_memory_tight()) {
            if (in_array('db', $pending, true)) {
                try { Database::create_tables(); $pending = array_values(array_diff($pending, ['db'])); } catch (\Throwable $e) {}
            }
            if (in_array('cron', $pending, true)) {
                try { Scheduler::ensure_cron(); $pending = array_values(array_diff($pending, ['cron'])); } catch (\Throwable $e) {}
            }
            if (in_array('settings', $pending, true)) {
                try { if (!get_option('apex_omega_settings')) add_option('apex_omega_settings', $defaults); $pending = array_values(array_diff($pending, ['settings'])); } catch (\Throwable $e) {}
            }
            if (in_array('cap', $pending, true)) {
                try { $r = get_role('administrator'); if ($r && !$r->has_cap('apex_manage_statistics')) $r->add_cap('apex_manage_statistics'); $pending = array_values(array_diff($pending, ['cap'])); } catch (\Throwable $e) {}
            }
        }

        if ($pending) {
            update_option('apex_omega_activate_pending', ['steps' => $pending, 'at' => time()], false);
        } else {
            delete_option('apex_omega_activate_pending');
        }

        // فلش پیام نصب
        set_transient('apex_omega_activated', 1, 30);

        // لاگ نصب
        error_log('[APEX Ω] Activated version ' . APEX_OMEGA_VERSION);
    }

    public static function uninstall(): void {
        // فقط اگر کاربر صراحتاً گزینه حذف داده‌ها را فعال کرده باشد
        $settings = get_option('apex_omega_settings', []);
        $remove_data = $settings['remove_data_on_uninstall'] ?? false;

        // سیاست: به‌صورت پیش‌فرض آمار اصلی حذف نمی‌شود؛ فقط جداول APEX پاک می‌شود اگر تأیید شده باشد
        if ($remove_data) {
            Database::drop_tables(true);
            delete_option('apex_omega_settings');
            delete_option('apex_omega_ai_settings');
            delete_option('apex_omega_tiers');
            delete_option('apex_omega_last_distribution');
            delete_option('apex_omega_auto_tier');
            delete_option('apex_omega_rhythm');
            delete_option('apex_omega_evergreen');
            delete_option('apex_omega_autowatch');
            delete_option('apex_omega_autowatch_last_run');
            delete_option('apex_omega_commentor');
            delete_option('apex_omega_commentor_last_run');
            delete_option('apex_omega_artist_weights');
            delete_option('apex_omega_artist_taxonomy');
            delete_option('apex_omega_artist_external_cache');
            delete_option('apex_omega_provider_failures');
            delete_option('apex_omega_ui_mode');
            // متای پست‌های مرتبط
            global $wpdb;
            $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_apex_%'");
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_apex_%' OR option_name LIKE '_transient_timeout_apex_%'");
        } else {
            // حتی اگر حذف داده فعال نباشد، کرون را پاک کن اما جداول بماند برای بازگشت
            Scheduler::clear_cron();
        }

        // حذف قابلیت
        $role = get_role('administrator');
        if ($role && $role->has_cap('apex_manage_statistics')) {
            $role->remove_cap('apex_manage_statistics');
        }
    }
}
