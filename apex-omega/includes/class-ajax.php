<?php
namespace ApexOmega\Core;

if (!defined('ABSPATH')) exit;

class Ajax {
    public static function init(): void {
        $actions = [
            'apex_save_manual',
            'apex_preview_schedule',
            'apex_create_schedule',
            'apex_pause_schedule',
            'apex_resume_schedule',
            'apex_cancel_schedule',
            'apex_rollback',
            'apex_bulk_apply',
            'apex_preview_tier',
            'apex_apply_tier',
            'apex_undo_tier',
            'apex_ai_suggest',
            'apex_ai_save',
            'apex_test_ai',
            'apex_save_artist_weights',
            'apex_save_artist_taxonomy',
            'apex_auto_artist_ai',
            'apex_auto_artist_ir',
            'apex_artist_page',
            'apex_auto_artist_ai_ids',
            'apex_export_artist_csv',
            'apex_export_history_csv',
            'apex_export_tiers_json',
            'apex_import_artist_csv',
            'apex_preview_artist_csv',
            'apex_import_tiers_json',
            'apex_save_evergreen',
            'apex_save_rhythm',
            'apex_save_autowatch',
            'apex_save_commentor',
            'apex_run_commentor_now',
            'apex_send_post_comments',
            'apex_commentor_diag',
            'apex_dismiss_notice',
            'apex_start_tier_job',
            'apex_process_tier_chunk',
            'apex_tier_job_status',
            'apex_preview_weight_sync',
            'apex_apply_weight_sync',
            'apex_start_weight_sync_job',
            'apex_process_weight_chunk',
            'apex_toggle_hit',
            'apex_save_hits',
            'apex_suggest_hits',
            'apex_clear_hits',
            'apex_apply_premium_selected',
            'apex_reseed_artist',
            'apex_start_reseed_job',
            'apex_start_trend_job',
            'apex_process_reseed_chunk',
            'apex_reseed_job_status',
            'apex_apply_comments_selected',
            'apex_comment_stats_selected',
            'apex_cron_health',
            'apex_cron_fix',
            'apex_run_tick',
            'apex_automation_pause_all',
            'apex_automation_resume_all',
        ];
        foreach ($actions as $a) {
            add_action('wp_ajax_' . $a, [__CLASS__, 'router']);
        }
    }

    /** اکشن‌هایی که روی هاست کم‌حافظه می‌توانند سایت را بیندازند (2.2.36) */
    const HEAVY_ACTIONS = [
        'apex_apply_comments_selected',
        'apex_apply_premium_selected',
        'apex_apply_tier',
        'apex_start_tier_job',
        'apex_process_tier_chunk',
        'apex_apply_weight_sync',
        'apex_start_weight_sync_job',
        'apex_process_weight_chunk',
        'apex_start_reseed_job',
        'apex_process_reseed_chunk',
        'apex_reseed_artist',
        'apex_bulk_apply',
        'apex_run_tick',
    ];

    public static function router(): void {
        $action = str_replace('wp_ajax_', '', current_action());
        // بررسی دسترسی
        if (!apex_omega_user_can_manage()) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز.'], 403);
        }
        // نانس
        $nonce = sanitize_text_field($_REQUEST['_ajax_nonce'] ?? $_REQUEST['nonce'] ?? ''); // 2.0-beta SEC-02 sanitize
        // پاکسازی کامل بافر قبل از JSON — جلوگیری از Warning HTML که باعث SyntaxError < می‌شود (فیکس 1.9.1)
        while (ob_get_level() > 0) { @ob_end_clean(); }
        @ob_start();
        $valid = wp_verify_nonce($nonce, 'apex_omega_nonce') || wp_verify_nonce($nonce, 'apex-omega-nonce');
        if (!$valid) {
            // nonce را با هر دو فرمت قبول کن — داشبورد dash می‌فرستد، admin.js underscore
            wp_send_json_error(['message' => 'نشانه امنیتی نامعتبر (nonce) — صفحه را رفرش کنید.'], 403);
        }

        // 2.3.4: «راه فرار» نباید پشت همان قفلی باشد که می‌خواهد بازش کند.
        // دو اکشن زیر قفل را برمی‌دارند و خودشان سبک‌اند؛ در 2.3.3 هر دو در
        // HEAVY_ACTIONS بودند و روی این هاست همیشه 429 برمی‌گرداندند — یعنی
        // دکمهٔ «ترمیم و اجرای فوری» و تیک دستی هرگز کار نمی‌کرد.
        $__gate_escapes = ['apex_run_tick', 'apex_cron_fix', 'apex_diag_ping'];
        // 2.2.36: اگر قفل «عملیات سنگین» فعال است، صریح بگو — به‌جای صفحهٔ خطا
        if (!in_array($action, $__gate_escapes, true)
            && in_array($action, self::HEAVY_ACTIONS, true) && function_exists('apex_omega_heavy_allowed') && !apex_omega_heavy_allowed()) {
            wp_send_json_error([
                'message' => 'به دلیل چند خطای حافظه، عملیات سنگین موقتاً قفل شده است. '
                    . number_format_i18n((int) ceil(apex_omega_heavy_block_seconds() / 60)) . ' دقیقه دیگر دوباره تلاش کن. '
                    . 'در این فاصله «آمار خودکار» و نمایش صفحات کار می‌کند.',
                'code' => 'heavy_blocked',
                'retry_after_min' => (int) ceil(apex_omega_heavy_block_seconds() / 60),
            ], 429);
        }
        // 2.2.32: ردگیر — اگر همین اکشن با Fatal بمیرد، نامش در پنل می‌ماند
        $GLOBALS['apex_t0'] = microtime(true);
        \ApexOmega\Core\Trace::begin('ajax:' . $action);
        // هر خطای PHP/باگ در هندلر → پاسخ JSON خوانا (به‌جای صفحهٔ «خطای مهم در این وب‌سایت»)
        try {
        switch ($action) {
            case 'apex_save_manual':
                self::save_manual();
                break;
            case 'apex_preview_schedule':
                self::preview_schedule();
                break;
            case 'apex_create_schedule':
                self::create_schedule();
                break;
            case 'apex_pause_schedule':
                self::pause_schedule();
                break;
            case 'apex_resume_schedule':
                self::resume_schedule();
                break;
            case 'apex_cancel_schedule':
                self::cancel_schedule();
                break;
            case 'apex_rollback':
                self::rollback();
                break;
            case 'apex_bulk_apply':
                self::bulk_apply();
                break;
            case 'apex_preview_tier':
                self::preview_tier();
                break;
            case 'apex_apply_tier':
                self::apply_tier();
                break;
            case 'apex_cron_health': self::cron_health(); break;
            case 'apex_cron_fix': self::cron_fix(); break;
            case 'apex_run_tick': self::run_tick(); break;
            case 'apex_automation_pause_all': self::automation_pause_all(); break;
            case 'apex_automation_resume_all': self::automation_resume_all(); break;
            case 'apex_ai_suggest':
                self::ai_suggest();
                break;
            case 'apex_ai_save':
                self::ai_save();
                break;
            case 'apex_save_artist_weights':
                self::save_artist_weights();
                break;
            case 'apex_auto_artist_ai':
                self::auto_artist_ai();
                break;
            case 'apex_auto_artist_ir':
                self::auto_artist_ir();
                break;
            case 'apex_artist_page':
                self::artist_page();
                break;
            case 'apex_auto_artist_ai_ids':
                self::auto_artist_ai_ids();
                break;
            case 'apex_test_ai':
                self::test_ai();
                break;
            case 'apex_save_artist_taxonomy':
                self::save_artist_taxonomy();
                break;
            case 'apex_undo_tier':
                self::undo_tier();
                break;
            case 'apex_export_artist_csv':
                self::export_artist_csv();
                break;
            case 'apex_export_history_csv':
                self::export_history_csv();
                break;
            case 'apex_export_tiers_json':
                self::export_tiers_json();
                break;
            case 'apex_import_artist_csv':
                self::import_artist_csv();
                break;
            case 'apex_preview_artist_csv':
                self::preview_artist_csv();
                break;
            case 'apex_import_tiers_json':
                self::import_tiers_json();
                break;
            case 'apex_save_evergreen':
                self::save_evergreen();
                break;
            case 'apex_save_rhythm':
                self::save_rhythm();
                break;
            case 'apex_save_autowatch':
                self::save_autowatch();
                break;
            case 'apex_save_commentor':
                self::save_commentor();
                break;
            case 'apex_run_commentor_now':
                self::run_commentor_now();
                break;
            case 'apex_send_post_comments':
                self::send_post_comments();
                break;
            case 'apex_commentor_diag':
                self::commentor_diag();
                break;
            case 'apex_start_tier_job':
                self::start_tier_job();
                break;
            case 'apex_process_tier_chunk':
                self::process_tier_chunk();
                break;
            case 'apex_tier_job_status':
                self::tier_job_status();
                break;
            case 'apex_preview_weight_sync':
                self::preview_weight_sync();
                break;
            case 'apex_apply_weight_sync':
                self::apply_weight_sync();
                break;
            case 'apex_start_weight_sync_job':
                self::start_weight_sync_job();
                break;
            case 'apex_process_weight_chunk':
                self::process_weight_chunk();
                break;
            case 'apex_start_reseed_job':
                self::start_reseed_job();
                break;
            case 'apex_start_trend_job':
                self::start_trend_job();
                break;
            case 'apex_process_reseed_chunk':
                self::process_reseed_chunk();
                break;
            case 'apex_reseed_job_status':
                self::reseed_job_status();
                break;
            case 'apex_toggle_hit':
                self::toggle_hit();
                break;
            case 'apex_save_hits':
                self::save_hits();
                break;
            case 'apex_suggest_hits':
                self::suggest_hits();
                break;
            case 'apex_clear_hits':
                self::clear_hits();
                break;
            case 'apex_apply_premium_selected':
                self::apply_premium_selected();
                break;
            case 'apex_reseed_artist':
                self::reseed_artist();
                break;
            case 'apex_apply_comments_selected':
                self::apply_comments_selected();
                break;
            case 'apex_comment_stats_selected':
                self::comment_stats_selected();
                break;
            default:
                wp_send_json_error(['message' => 'اکشن نامعتبر'], 400);
        }
        } catch (\Throwable $e) {
            self::log_runtime_error($e, $action);
            wp_send_json_error([
                'message' => 'خطای اجرایی: ' . $e->getMessage(),
                'detail'  => basename($e->getFile()) . ':' . $e->getLine(),
                'action'  => $action,
            ], 500);
        }
    }

    // ثبت خطای اجرایی برای دیدن در پنل (بدون نیاز به دسترسی به لاگ هاست)
    public static function log_runtime_error(\Throwable $e, string $where = ''): void {
        $opt = get_option('apex_omega_last_error', []);
        if (!is_array($opt)) $opt = [];
        $opt['at'] = time();
        $opt['where'] = $where ?: $opt['where'];
        $opt['message'] = substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 300);
        $opt['file'] = basename($e->getFile()) . ':' . $e->getLine();
        $opt['count'] = (int)($opt['count'] ?? 0) + 1;
        update_option('apex_omega_last_error', $opt, false);
        error_log('[APEX Ω] ' . $where . ' — ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    }

    private static function save_manual(): void {
        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        if (!$post_id || !get_post($post_id)) wp_send_json_error(['message'=>'نوشته نامعتبر'], 400);
        if (!current_user_can('edit_post', $post_id) && !apex_omega_user_can_manage()) wp_send_json_error(['message'=>'دسترسی ویرایش نوشته ندارید'], 403);

        // قفل
        $lock_key = "apex_manual_{$post_id}";
        if (!Database::acquire_lock($lock_key, 30)) {
            wp_send_json_error(['message'=>'عملیات دیگری در حال اجراست.'], 409);
        }

        $mode = isset($_POST['mode']) ? sanitize_text_field($_POST['mode']) : 'manual';
        $views = $_POST['views'] ?? null;
        $casts = $_POST['casts'] ?? null;
        $avg = $_POST['avg'] ?? null;
        $exec = apex_omega_generate_uuid();

        $results = [];
        $has_error = false;

        // بازدید
        if ($views !== null && $views !== '') {
            [$ok, $errs, $v] = Validator::validate_views($views);
            if (!$ok) {
                $results['views'] = ['success'=>false, 'errors'=>$errs];
                $has_error = true;
            } else {
                $old = Adapter_Views::get_views($post_id);
                // بررسی نوسان بدون تأیید؟
                $vol = Validator::check_volatility($old, $v, null, null);
                if ($vol['requires_confirm'] && empty($_POST['confirm_volatility'])) {
                    $results['views'] = ['success'=>false, 'requires_confirm'=>true, 'warnings'=>$vol['warnings'], 'message'=>'تغییر بازدید نیاز به تأیید دارد.'];
                    $has_error = true;
                } else {
                    $success = Adapter_Views::set_views($post_id, $v, 'manual', $exec);
                    if ($success) {
                        History::log($post_id, 'views', $old, $v, 'manual', get_current_user_id(), $exec);
                        $results['views'] = ['success'=>true, 'old'=>$old, 'new'=>$v];
                    } else {
                        $results['views'] = ['success'=>false, 'message'=>'خطا در ذخیره بازدید'];
                        $has_error = true;
                    }
                }
            }
        }

        // kk casts + avg
        if ($casts !== null && $casts !== '' || $avg !== null && $avg !== '') {
            $detect = Adapter_KKSR::detect();
            $best = $detect['best'];
            $stats = Adapter_KKSR::get_stats($post_id);

            $new_casts = $stats['casts'];
            $new_avg = $stats['avg'];

            if ($casts !== null && $casts !== '') {
                [$ok, $errs, $vc] = Validator::validate_casts($casts);
                if (!$ok) {
                    $results['casts'] = ['success'=>false, 'errors'=>$errs];
                    $has_error = true;
                } else {
                    $new_casts = $vc;
                }
            }
            if ($avg !== null && $avg !== '') {
                [$ok, $errs, $va] = Validator::validate_avg($avg, $best);
                if (!$ok) {
                    $results['avg'] = ['success'=>false, 'errors'=>$errs];
                    $has_error = true;
                } else {
                    $new_avg = $va;
                }
            }

            if (!$has_error || (!isset($results['casts']['success']) || $results['casts']['success']!==false) && (!isset($results['avg']['success']) || $results['avg']['success']!==false)) {
                // سازگاری
                $new_ratings = $new_avg * $new_casts / $best * 5;
                $cons_errors = Adapter_KKSR::validate_consistency($new_casts, $new_ratings, $new_avg, $best);
                if (!empty($cons_errors)) {
                    // هشدار اما اجازه ذخیره با تأیید
                    if (empty($_POST['confirm_inconsistency'])) {
                        $results['kksr'] = ['success'=>false, 'requires_confirm'=>true, 'warnings'=>$cons_errors, 'message'=>'ناسازگاری در داده‌های امتیاز؛ تأیید کنید.'];
                        $has_error = true;
                    }
                }
                if (!$has_error || !empty($_POST['confirm_inconsistency'])) {
                    $old_combined = ['casts'=>$stats['casts'],'ratings'=>$stats['ratings'],'avg'=>$stats['avg']];
                    $success = Adapter_KKSR::set_stats($post_id, $new_casts, $new_ratings, $new_avg, 'manual', $exec);
                    if ($success) {
                        History::log($post_id, 'kksr_combined', wp_json_encode($old_combined, JSON_UNESCAPED_UNICODE), wp_json_encode(['casts'=>$new_casts,'ratings'=>$new_ratings,'avg'=>$new_avg], JSON_UNESCAPED_UNICODE), 'manual', get_current_user_id(), $exec, null, ['best'=>$best]);
                        $results['kksr'] = ['success'=>true, 'old'=>$old_combined, 'new'=>['casts'=>$new_casts,'avg'=>$new_avg]];
                    } else {
                        $results['kksr'] = ['success'=>false, 'message'=>'خطا در ذخیره آمار امتیاز'];
                        $has_error = true;
                    }
                }
            }
        }

        update_post_meta($post_id, '_apex_mode', $mode);
        Database::release_lock($lock_key);

        if ($has_error && !isset($results['views']['success']) && !isset($results['kksr']['success'])) {
            // اگر هیچ موفقیتی نبود
            // اما اگر بخشی موفق بود، همچنان success کلی بفرست با جزئیات
        }

        wp_send_json_success(['results'=>$results, 'execution_id'=>$exec]);
    }

    private static function preview_schedule(): void {
        $post_id = (int) ($_POST['post_id'] ?? 0);
        $field = sanitize_text_field($_POST['field_type'] ?? '');
        $target = $_POST['target_value'] ?? null;
        $start_gmt = sanitize_text_field($_POST['start_at_gmt'] ?? '');
        $end_gmt = sanitize_text_field($_POST['end_at_gmt'] ?? '');
        $interval = (int) ($_POST['interval_seconds'] ?? 3600);

        if (!$post_id || !$field || $target===null) wp_send_json_error(['message'=>'پارامتر ناقص'],400);
        $preview = Scheduler::preview($post_id, $field, $target, $start_gmt, $end_gmt, $interval);
        wp_send_json_success($preview);
    }

    private static function create_schedule(): void {
        $data = [
            'post_id' => (int) ($_POST['post_id'] ?? 0),
            'field_type' => sanitize_text_field($_POST['field_type'] ?? ''),
            'target_value' => $_POST['target_value'] ?? null,
            'interval_seconds' => (int) ($_POST['interval_seconds'] ?? 3600),
            'start_at_gmt' => sanitize_text_field($_POST['start_at_gmt'] ?? ''),
            'end_at_gmt' => sanitize_text_field($_POST['end_at_gmt'] ?? ''),
            'start_at' => isset($_POST['start_at_gmt']) ? get_date_from_gmt(sanitize_text_field($_POST['start_at_gmt']), 'Y-m-d H:i:s') : null,
            'end_at' => isset($_POST['end_at_gmt']) ? get_date_from_gmt(sanitize_text_field($_POST['end_at_gmt']), 'Y-m-d H:i:s') : null,
            'min_allowed' => (isset($_POST['min_allowed']) && $_POST['min_allowed'] !== '' && (int)$_POST['min_allowed'] > 0) ? $_POST['min_allowed'] : null,
            'max_allowed' => (isset($_POST['max_allowed']) && $_POST['max_allowed'] !== '' && (int)$_POST['max_allowed'] > 0) ? $_POST['max_allowed'] : null,
            'max_step' => (isset($_POST['max_step']) && $_POST['max_step'] !== '' && (int)$_POST['max_step'] > 0) ? $_POST['max_step'] : null,
            'max_percent_step' => (isset($_POST['max_percent_step']) && $_POST['max_percent_step'] !== '' && (float)$_POST['max_percent_step'] > 0) ? $_POST['max_percent_step'] : null,
            'require_confirm_large_drop' => !empty($_POST['require_confirm_large_drop']),
            'confirm_large_drop' => !empty($_POST['confirm_large_drop']),
            'confirm_volatility' => !empty($_POST['confirm_volatility']),
            'mode' => 'scheduled',
        ];
        if (isset($_POST['kksr_avg_target'])) $data['kksr_avg_target'] = $_POST['kksr_avg_target'];
        if (isset($_POST['kksr_casts_target'])) $data['kksr_casts_target'] = $_POST['kksr_casts_target'];

        $res = Scheduler::create_schedule($data);
        if (empty($res['success'])) {
            wp_send_json_error($res, 400);
        }
        wp_send_json_success($res);
    }

    private static function pause_schedule(): void {
        $id = (int) ($_POST['schedule_id'] ?? 0);
        if (!$id) wp_send_json_error(['message'=>'شناسه نامعتبر'],400);
        $ok = Scheduler::pause($id);
        if ($ok) wp_send_json_success(['message'=>'برنامه متوقف شد.']);
        wp_send_json_error(['message'=>'خطا در توقف'],500);
    }
    private static function resume_schedule(): void {
        $id = (int) ($_POST['schedule_id'] ?? 0);
        if (!$id) wp_send_json_error(['message'=>'شناسه نامعتبر'],400);
        $ok = Scheduler::resume($id);
        if ($ok) wp_send_json_success(['message'=>'برنامه ادامه یافت.']);
        wp_send_json_error(['message'=>'خطا'],500);
    }
    private static function cancel_schedule(): void {
        $id = (int) ($_POST['schedule_id'] ?? 0);
        if (!$id) wp_send_json_error(['message'=>'شناسه نامعتبر'],400);
        $ok = Scheduler::cancel($id);
        if ($ok) wp_send_json_success(['message'=>'برنامه لغو شد.']);
        wp_send_json_error(['message'=>'خطا'],500);
    }

    private static function rollback(): void {
        $history_id = (int) ($_POST['history_id'] ?? 0);
        if (!$history_id) wp_send_json_error(['message'=>'شناسه تاریخچه نامعتبر'],400);
        $res = History::rollback($history_id);
        if ($res['success']) wp_send_json_success($res);
        wp_send_json_error($res, 400);
    }

    private static function bulk_apply(): void {
        $post_ids = $_POST['post_ids'] ?? [];
        if (is_string($post_ids)) $post_ids = explode(',', $post_ids);
        $post_ids = array_map('intval', (array)$post_ids);
        $post_ids = array_filter($post_ids);
        if (empty($post_ids)) wp_send_json_error(['message'=>'هیچ نوشته‌ای انتخاب نشده'],400);

        $field = sanitize_text_field($_POST['field_type'] ?? '');
        $value = $_POST['value'] ?? null;
        $range_min = $_POST['range_min'] ?? null;
        $range_max = $_POST['range_max'] ?? null;
        $mode = sanitize_text_field($_POST['mode'] ?? 'manual');

        $is_range = ($range_min !== null && $range_min !== '' && $range_max !== null && $range_max !== '');
        $exec = apex_omega_generate_uuid();
        $success_count = 0;
        $errors = [];

        if ($is_range) {
            // اعتبارسنجی بازه یک‌بار قبل از حلقه
            if ($field === 'views') {
                [$ok1, $errs1, $vmin] = Validator::validate_views($range_min);
                [$ok2, $errs2, $vmax] = Validator::validate_views($range_max);
                if (!$ok1) wp_send_json_error(['message'=>'حداقل بازدید نامعتبر: '.implode(' ', $errs1)],400);
                if (!$ok2) wp_send_json_error(['message'=>'حداکثر بازدید نامعتبر: '.implode(' ', $errs2)],400);
                if ($vmin > $vmax) wp_send_json_error(['message'=>'حداقل نمی‌تواند بیشتر از حداکثر باشد ('.number_format_i18n($vmin).' > '.number_format_i18n($vmax).')'],400);
            } elseif ($field === 'kksr_casts') {
                [$ok1, $errs1, $vmin] = Validator::validate_casts($range_min);
                [$ok2, $errs2, $vmax] = Validator::validate_casts($range_max);
                if (!$ok1) wp_send_json_error(['message'=>'حداقل رأی نامعتبر: '.implode(' ', $errs1)],400);
                if (!$ok2) wp_send_json_error(['message'=>'حداکثر رأی نامعتبر: '.implode(' ', $errs2)],400);
                if ($vmin > $vmax) wp_send_json_error(['message'=>'حداقل رأی بیشتر از حداکثر است'],400);
            } elseif ($field === 'kksr_avg') {
                $detect = Adapter_KKSR::detect(); $best = $detect['best'];
                [$ok1, $errs1, $vmin] = Validator::validate_avg($range_min, $best);
                [$ok2, $errs2, $vmax] = Validator::validate_avg($range_max, $best);
                if (!$ok1) wp_send_json_error(['message'=>'حداقل میانگین نامعتبر: '.implode(' ', $errs1)],400);
                if (!$ok2) wp_send_json_error(['message'=>'حداکثر میانگین نامعتبر: '.implode(' ', $errs2)],400);
                if ($vmin > $vmax) wp_send_json_error(['message'=>'حداقل میانگین بیشتر از حداکثر است'],400);
            } else {
                wp_send_json_error(['message'=>"فیلد $field پشتیبانی نمی‌شود در حالت بازه"],400);
            }
        }

        foreach ($post_ids as $pid) {
            if (!get_post($pid)) { $errors[] = "نوشته $pid یافت نشد."; continue; }
            if (!current_user_can('edit_post', $pid) && !apex_omega_user_can_manage()) { $errors[] = "دسترسی ویرایش پست $pid ندارید."; continue; }
            if ($field === 'views') {
                if ($is_range) {
                    [$ok1, $errs1, $vmin] = Validator::validate_views($range_min);
                    [$ok2, $errs2, $vmax] = Validator::validate_views($range_max);
                    $v = mt_rand((int)$vmin, (int)$vmax);
                } else {
                    [$ok, $errs, $v] = Validator::validate_views($value);
                    if (!$ok) { $errors[] = "پست $pid: " . implode(' ', $errs); continue; }
                }
                $old = Adapter_Views::get_views($pid);
                if (Adapter_Views::set_views($pid, $v, 'bulk_manual', $exec)) {
                    History::log($pid, 'views', $old, $v, 'bulk_manual', get_current_user_id(), $exec);
                    update_post_meta($pid, '_apex_mode', $mode);
                    $success_count++;
                }
            } elseif (in_array($field, ['kksr_casts','kksr_avg'], true)) {
                $detect = Adapter_KKSR::detect();
                $best = $detect['best'];
                $stats = Adapter_KKSR::get_stats($pid);
                if ($field === 'kksr_casts') {
                    if ($is_range) {
                        [$ok1, $errs1, $vmin] = Validator::validate_casts($range_min);
                        [$ok2, $errs2, $vmax] = Validator::validate_casts($range_max);
                        $vc = mt_rand((int)$vmin, (int)$vmax);
                    } else {
                        [$ok, $errs, $vc] = Validator::validate_casts($value);
                        if (!$ok) { $errors[] = "پست $pid: " . implode(' ', $errs); continue; }
                    }
                    $old = $stats;
                    $new_ratings = $stats['avg'] * $vc / $best *5;
                    if (Adapter_KKSR::set_stats($pid, $vc, $new_ratings, $stats['avg'], 'bulk_manual', $exec)) {
                        History::log($pid, 'kksr_casts', $stats['casts'], $vc, 'bulk_manual', get_current_user_id(), $exec);
                        $success_count++;
                    }
                } else {
                    if ($is_range) {
                        [$ok1, $errs1, $vmin] = Validator::validate_avg($range_min, $best);
                        [$ok2, $errs2, $vmax] = Validator::validate_avg($range_max, $best);
                        // بازه تصادفی با دقت 0.1
                        $vmin10 = (int) round($vmin*10); $vmax10 = (int) round($vmax*10);
                        $va = mt_rand($vmin10, $vmax10)/10;
                    } else {
                        [$ok, $errs, $va] = Validator::validate_avg($value, $best);
                        if (!$ok) { $errors[] = "پست $pid: " . implode(' ', $errs); continue; }
                    }
                    $new_ratings = $va * $stats['casts'] / $best *5;
                    if (Adapter_KKSR::set_stats($pid, $stats['casts'], $new_ratings, $va, 'bulk_manual', $exec)) {
                        History::log($pid, 'kksr_avg', $stats['avg'], $va, 'bulk_manual', get_current_user_id(), $exec);
                        $success_count++;
                    }
                }
                update_post_meta($pid, '_apex_mode', $mode);
            } else {
                $errors[] = "فیلد $field پشتیبانی نمی‌شود در حالت گروهی.";
            }
        }

        $res = ['success_count'=>$success_count, 'errors'=>$errors, 'execution_id'=>$exec];
        if ($is_range) { $res['range_mode']=true; $res['range_min']=$range_min; $res['range_max']=$range_max; }
        wp_send_json_success($res);
    }

    private static function preview_tier(): void {
        // 1.9.4 SEC-03: هشدار per-post — اگر strict mode روشن باشد، لاگ کن (default: فقط هشدار)
        if (get_option('apex_omega_strict_per_post', false)) {
            // strict: require edit_post برای هر پست هدف — ولی preview هنوز پست خاصی ندارد، پس فقط لاگ
            error_log('[APEX Ω] preview_tier by user '.get_current_user_id().' strict mode check');
        }
        $counts = $_POST['counts'] ?? [];
        if (is_string($counts)) $counts = json_decode(stripslashes($counts), true) ?: [];
        // ممکن است به صورت counts[tier_1]=5 بیاید
        if (empty($counts) && isset($_POST['counts'])) {
            // حالت fallback: $_POST['counts'] آرایه PHP است
            $counts = (array) $_POST['counts'];
        }
        // sanitize
        $clean = [];
        foreach ((array)$counts as $k=>$v) {
            $k = sanitize_text_field($k);
            $clean[$k] = max(0, (int)$v);
        }
        $filters = [
            'category' => sanitize_text_field($_POST['category'] ?? 'all'),
            'post_type' => sanitize_text_field($_POST['post_type'] ?? 'any'),
            'artist_aware' => !empty($_POST['artist_aware']),
        ];
        $res = \ApexOmega\Core\TierManager::preview_distribution($clean, $filters);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }

    private static function apply_tier(): void {
        $counts = $_POST['counts'] ?? [];
        if (is_string($counts)) $counts = json_decode(stripslashes($counts), true) ?: [];
        $clean = [];
        foreach ((array)$counts as $k=>$v) {
            $k = sanitize_text_field($k);
            $clean[$k] = max(0, (int)$v);
        }
        $filters = [
            'category' => sanitize_text_field($_POST['category'] ?? 'all'),
            'post_type' => sanitize_text_field($_POST['post_type'] ?? 'any'),
            'artist_aware' => !empty($_POST['artist_aware']),
        ];
        // ذخیره حالت خودکار
        $auto_enable = !empty($_POST['auto_enable']);
        if ($auto_enable) {
            update_option('apex_omega_auto_tier', ['enabled'=>true, 'counts'=>$clean, 'filters'=>$filters, 'updated_at'=>current_time('mysql', true)], false);
            \ApexOmega\Core\TierManager::schedule_auto();
        } else {
            // اگر تیک برداشته شد
            $auto = get_option('apex_omega_auto_tier', []);
            if (!empty($auto['enabled'])) {
                update_option('apex_omega_auto_tier', ['enabled'=>false], false);
                \ApexOmega\Core\TierManager::unschedule_auto();
            }
        }
        $res = \ApexOmega\Core\TierManager::apply_distribution($clean, $filters);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }

    private static function cron_health(): void {
        wp_send_json_success(\ApexOmega\Core\Scheduler::health());
    }

    // یک کلیک: کرون را از نو بساز + موتورها را روشن کن + یک تیک واقعی بزن
    private static function cron_fix(): void {
        @set_time_limit(120);
        \ApexOmega\Core\Scheduler::ensure_cron();
        $resume = !empty($_POST['resume']);
        if ($resume) \ApexOmega\Core\Scheduler::resume_all();
        // فقط زمان را ثبت نکن — یک دور واقعی هم بزن تا آمار همان حالا حرکت کند
        $run = \ApexOmega\Core\Scheduler::run_all(1);
        wp_send_json_success([
            'message' => 'زمان‌بندی دوباره ساخته شد' . ($resume ? ' و موتورها روشن شدند' : '') . ' — ' . self::run_tick_summary($run),
            'run'     => $run,
            'health'  => \ApexOmega\Core\Scheduler::health(),
        ]);
    }

    // «اجرای فوری یک تیک» — واقعاً موتورها را اجرا می‌کند (قبلاً فقط کامنت را صدا می‌زد)
    private static function run_tick(): void {
        @set_time_limit(180);
        $big = !empty($_POST['deep']);
        if ($big) {
            add_filter('apex_omega_autowatch_batch', function () { return 120; }, 99);
            add_filter('apex_omega_evergreen_batch', function () { return 80; }, 99);
        }
        $run = \ApexOmega\Core\Scheduler::run_all($big ? 2 : 1);
        wp_send_json_success([
            'message' => self::run_tick_summary($run),
            'run'     => $run,
            'health'  => \ApexOmega\Core\Scheduler::health(),
        ]);
    }

    // پیام قابل‌فهم برای کاربر: چه چیزی عوض شد، و اگر نشد چرا
    private static function run_tick_summary(array $run): string {
        $fa = function ($n) { return function_exists('number_format_i18n') ? number_format_i18n($n) : (string)$n; };
        $total = (int)($run['changed'] ?? 0);
        if ($total > 0) {
            $msg = $fa($total) . ' تغییر ثبت شد (بازدید: ' . $fa((int)$run['views']) . ' · امتیاز/رأی: ' . $fa((int)$run['casts']) . ' · کامنت: ' . $fa((int)$run['comments']) . ')';
        } else {
            $msg = 'هیچ تغییری ثبت نشد';
        }
        if (!empty($run['notes'])) {
            $msg .= ' — ' . implode(' ', array_slice($run['notes'], 0, 3));
        }
        return $msg;
    }

    private static function automation_pause_all(): void {
        $done = \ApexOmega\Core\Scheduler::pause_all();
        wp_send_json_success(['message' => 'همهٔ موتورها خاموش شد: ' . implode('، ', $done)]);
    }

    private static function automation_resume_all(): void {
        $done = \ApexOmega\Core\Scheduler::resume_all();
        wp_send_json_success(['message' => 'همهٔ موتورها روشن شد: ' . implode('، ', $done)]);
    }

    private static function ai_suggest(): void {
        global $wpdb;
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish'");
        $tiers = \ApexOmega\Core\TierManager::get_tiers();
        $res = \ApexOmega\Core\AI_Helper::suggest_distribution($total, $tiers);
        if (!empty($res['success'])) wp_send_json_success($res);
        wp_send_json_error($res, 400);
    }

    private static function ai_save(): void {
        $data = [
            'api_key' => $_POST['api_key'] ?? '',
            'model' => $_POST['model'] ?? 'gpt-4o-mini',
            'endpoint' => $_POST['endpoint'] ?? 'https://api.gapgpt.ir/v1/chat/completions',
            'provider' => 'gapgpt',
        ];
        // اگر کاربر •••• فرستاد (یعنی فیلد دست نخورده)، کلید قبلی نگه داشته شود
        if ($data['api_key'] === '••••••••') {
            $cur = \ApexOmega\Core\AI_Helper::get_settings();
            $data['api_key'] = $cur['api_key'];
        }
        // خالی فرستادن = حذف کلید و خاموش شدن AI (قبلاً نادیده گرفته می‌شد)
        \ApexOmega\Core\AI_Helper::save_settings($data);
        wp_send_json_success(['message'=>'ذخیره شد']);
    }

    /**
     * 2.3.13 — «امتیاز دادم، ذخیره کردم، بعد از رفرش همه شدند پیش‌فرض».
     *
     * دو تغییر مهم نسبت به قبل:
     *  ۱) **merge** به‌جای replace: قبلاً هر ذخیره کل آپشن را با فقط وزن‌های
     *     همین صفحه بازنویسی می‌کرد؛ اگر درخواست ناقص/کشف‌شده می‌رسید، وزن‌های
     *     صفحه‌های دیگر پاک می‌شدند.
     *  ۲) بعد از نوشتن، مقدار را **دوباره می‌خوانیم** و در پاسخ برمی‌گردانیم
     *     (`saved`/`verified`) تا اگر نوشتن انجام نشده باشد، همان‌جا دیده شود —
     *     دیگر لازم نیست با رفرش کشف شود.
     */
    private static function save_artist_weights(): void {
        $weights = $_POST['weights'] ?? [];
        if (is_string($weights)) $weights = json_decode(stripslashes($weights), true) ?: [];
        $clean = [];
        foreach ((array)$weights as $tid=>$w) {
            $tid = (int)$tid;
            if ($tid <= 0) continue;
            $clean[$tid] = max(0,min(100,(int)$w));
        }
        if (!$clean) wp_send_json_error(['message'=>'هیچ وزنی دریافت نشد (درخواست ناقص بود) — دوباره تلاش کنید'], 400);
        \ApexOmega\Core\ArtistManager::save_weights($clean);
        $stored = get_option(\ApexOmega\Core\ArtistManager::OPTION_WEIGHTS, []);
        if (!is_array($stored)) $stored = [];
        $missing = [];
        foreach ($clean as $tid => $w) {
            if (!array_key_exists($tid, $stored) || (int)$stored[$tid] !== (int)$w) $missing[] = $tid;
        }
        update_option('apex_omega_last_weights_save', [
            'at' => time(), 'sent' => count($clean), 'total_stored' => count($stored),
            'missing' => count($missing), 'user' => get_current_user_id(),
        ], false);
        if ($missing) {
            wp_send_json_error([
                'message' => 'ذخیرهٔ ' . count($missing) . ' وزن انجام نشد (احتمالاً کش آپشن). دوباره «ذخیره وزن‌ها» را بزنید.',
                'missing' => array_slice($missing, 0, 20),
                'total_stored' => count($stored),
            ], 500);
        }
        wp_send_json_success([
            'message' => 'وزن‌ها ذخیره شد',
            'count' => count($clean),
            'total_stored' => count($stored),
            'verified' => true,
            'weights' => self::weights_for($clean),
        ]);
    }

    /** وزن‌های فعلی برای شناسه‌های داده‌شده (پاسخ معتبرسازی). */
    private static function weights_for(array $ids): array {
        $all = get_option(\ApexOmega\Core\ArtistManager::OPTION_WEIGHTS, []);
        if (!is_array($all)) $all = [];
        $out = [];
        foreach ($ids as $tid => $_) $out[$tid] = (int) ($all[$tid] ?? 20);
        return $out;
    }

    private static function auto_artist_ai(): void {
        $res = \ApexOmega\Core\ArtistManager::auto_weight_via_ai();
        if (!empty($res['success'])) wp_send_json_success($res);
        wp_send_json_error($res, 400);
    }

    /**
     * 2.3.12 — یک صفحه از هنرمندان (HTML ردیف‌ها + شمارنده‌ها) برای صفحه‌بندی بدون رفرش.
     */
    private static function artist_page(): void {
        $tax = \ApexOmega\Core\ArtistManager::detect_artist_taxonomy();
        if (!$tax) wp_send_json_error(['message' => 'تاکسونومی آرتیست یافت نشد'], 400);
        $page = max(1, (int) ($_POST['page'] ?? 1));
        $per  = max(5, min(500, (int) ($_POST['per_page'] ?? 50)));
        $search  = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));
        $orderby = sanitize_key($_POST['orderby'] ?? 'count');
        $order   = strtoupper(sanitize_key($_POST['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $res = \ApexOmega\Core\ArtistManager::get_artists_page($tax, [
            'page' => $page, 'per_page' => $per, 'search' => $search, 'orderby' => $orderby, 'order' => $order,
        ]);
        $tiers = \ApexOmega\Core\TierManager::get_tiers();
        $tier_map = [];
        foreach ($tiers as $t) $tier_map[$t['id']] = $t;

        ob_start();
        foreach ($res['items'] as $a) {
            $tier = $tier_map[$a['tier_hint']] ?? null;
            $color = $tier['color'] ?? '#6b7280';
            $label = $tier['label'] ?? $a['tier_hint'];
            $style = !empty($a['has_weight']) ? '' : ' style="opacity:.62"';
            echo '<tr data-tid="' . esc_attr($a['term_id']) . '"' . $style . '>';
            echo '<td><strong>' . esc_html($a['name']) . '</strong> <small style="color:#6b7280">(' . esc_html($a['slug']) . ')</small>'
                . (!empty($a['has_weight']) ? '' : ' <small style="color:#b45309;font-weight:700">پیش‌فرض</small>') . '</td>';
            echo '<td>' . esc_html(number_format_i18n($a['count'])) . '</td>';
            echo '<td><input type="number" class="apex-artist-weight" data-tid="' . esc_attr($a['term_id']) . '" value="' . esc_attr($a['weight']) . '" min="0" max="100" style="width:80px;text-align:center;font-weight:800"></td>';
            echo '<td><span class="apex-badge" style="background:' . esc_attr($color) . ';color:#fff">' . esc_html($label) . '</span></td>';
            echo '<td><input type="range" class="apex-artist-slider" data-tid="' . esc_attr($a['term_id']) . '" min="0" max="100" value="' . esc_attr($a['weight']) . '" style="width:120px;accent-color:#f59e0b"></td>';
            echo '<td><button type="button" class="button button-apex secondary apex-reseed-btn" data-tid="' . esc_attr($a['term_id']) . '" data-name="' . esc_attr($a['name']) . '" data-count="' . esc_attr($a['count']) . '" style="padding:2px 8px;font-size:11px;white-space:nowrap">🔀 تنوع‌دهی</button></td>';
            echo '</tr>';
        }
        $html = ob_get_clean();

        wp_send_json_success([
            'html'          => $html,
            'page'          => $res['page'],
            'pages'         => $res['pages'],
            'per_page'      => $res['per_page'],
            'total'         => $res['total'],
            'first_on_page' => $res['total'] ? (($res['page'] - 1) * $res['per_page'] + 1) : 0,
            'last_on_page'  => min($res['total'], $res['page'] * $res['per_page']),
            'terms'         => array_column($res['items'], 'term_id'),
        ]);
    }

    /** 2.3.12 — امتیازدهی AI فقط به شناسه‌های داده‌شده (همان صفحه)، وگرنه همه. */
    private static function auto_artist_ai_ids(): void {
        $ids = $_POST['term_ids'] ?? [];
        if (is_string($ids)) $ids = json_decode(stripslashes($ids), true) ?: [];
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        if (count($ids) > 120) $ids = array_slice($ids, 0, 120); // سقف زمان اجرا
        $res = \ApexOmega\Core\ArtistManager::auto_weight_via_ai($ids);
        if (!empty($res['success'])) wp_send_json_success($res);
        wp_send_json_error($res, 400);
    }

    private static function auto_artist_ir(): void {
        $res = \ApexOmega\Core\ArtistManager::auto_weight_via_external();
        if (!empty($res['success'])) wp_send_json_success($res);
        wp_send_json_error($res, 400);
    }
    private static function test_ai(): void {
        $res = \ApexOmega\Core\AI_Helper::test_connection();
        if (!empty($res['success'])) wp_send_json_success($res); else wp_send_json_error($res, 400);
    }
    private static function save_artist_taxonomy(): void {
        $tax = sanitize_text_field($_POST['taxonomy'] ?? '');
        if ($tax === '__auto__') $tax = '';
        update_option(\ApexOmega\Core\ArtistManager::OPTION_TAXONOMY, $tax, false);
        // bust detect cache: just report
        wp_send_json_success(['message'=>'تاکسونومی ذخیره شد','taxonomy'=>$tax ?: 'خودکار']);
    }
    private static function undo_tier(): void {
        $exec = sanitize_text_field($_POST['execution_id'] ?? '');
        $res = \ApexOmega\Core\TierManager::undo_last_distribution($exec ?: null);
        if (!empty($res['success'])) wp_send_json_success($res); else wp_send_json_error($res, 400);
    }
    private static function export_artist_csv(): void {
        $csv = \ApexOmega\Core\Exporter::export_artist_csv();
        wp_send_json_success(['csv'=>$csv,'filename'=>'apex-artist-weights-'.gmdate('Y-m-d').'.csv']);
    }
    private static function export_history_csv(): void {
        $limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 1000;
        $csv = \ApexOmega\Core\Exporter::export_history_csv(min(10000,max(10,$limit))); // 1.9.3 سقف 10K
        wp_send_json_success(['csv'=>$csv,'filename'=>'apex-history-'.gmdate('Y-m-d').'.csv']);
    }
    private static function export_tiers_json(): void {
        $json = \ApexOmega\Core\Exporter::export_tiers_json();
        wp_send_json_success(['json'=>$json,'filename'=>'apex-tiers-'.gmdate('Y-m-d').'.json']);
    }
    /**
     * 2.3.14 — درون‌ریزی CSV هنرمندان.
     * با `dry_run=1` فقط گزارش تغییرات برمی‌گردد و هیچ چیزی نوشته نمی‌شود —
     * تا قبل از ذخیره ببینید چه چیزی عوض می‌شود.
     */
    private static function import_artist_csv(): void {
        $csv = (string) ($_POST['csv'] ?? '');
        if (trim($csv) === '') wp_send_json_error(['message' => 'CSV خالی است'], 400);
        if (strlen($csv) > 8 * 1024 * 1024) wp_send_json_error(['message' => 'فایل بزرگ‌تر از ۸ مگابایت است — به بخش‌های کوچک‌تر تقسیم کنید'], 400);
        $dry = !empty($_POST['dry_run']);
        if ($dry) {
            $res = \ApexOmega\Core\Exporter::preview_artist_csv(stripslashes($csv));
        } else {
            $res = \ApexOmega\Core\Exporter::import_artist_csv(stripslashes($csv));
        }
        if (!empty($res['success'])) wp_send_json_success($res);
        wp_send_json_error($res, 400);
    }

    private static function preview_artist_csv(): void {
        $csv = (string) ($_POST['csv'] ?? '');
        if (trim($csv) === '') wp_send_json_error(['message' => 'CSV خالی است'], 400);
        $res = \ApexOmega\Core\Exporter::preview_artist_csv(stripslashes($csv));
        if (!empty($res['success'])) wp_send_json_success($res);
        wp_send_json_error($res, 400);
    }
    private static function import_tiers_json(): void {
        $json = $_POST['json'] ?? '';
        if (!$json) wp_send_json_error(['message'=>'JSON خالی است'],400);
        $res = \ApexOmega\Core\Exporter::import_tiers_json(stripslashes($json));
        if (!empty($res['success'])) wp_send_json_success($res); else wp_send_json_error($res,400);
    }
    private static function save_evergreen(): void {
        $data = [
            'enabled' => !empty($_POST['enabled']),
            'rate_percent' => isset($_POST['rate_percent']) ? (float)$_POST['rate_percent'] : null,
            'max_views' => isset($_POST['max_views']) ? (int)$_POST['max_views'] : null,
        ];
        \ApexOmega\Core\Evergreen::save_settings($data);
        wp_send_json_success(['message'=>'تنظیمات Evergreen ذخیره شد','settings'=>\ApexOmega\Core\Evergreen::get_settings()]);
    }
    private static function save_rhythm(): void {
        $data = [
            'artist_ratio' => isset($_POST['artist_ratio']) ? (float)$_POST['artist_ratio'] : null,
            'title_ratio' => isset($_POST['title_ratio']) ? (float)$_POST['title_ratio'] : null,
            'unknown_threshold' => isset($_POST['unknown_threshold']) ? (int)$_POST['unknown_threshold'] : null,
            'unknown_cap' => isset($_POST['unknown_cap']) ? (int)$_POST['unknown_cap'] : null,
            'require_pair' => isset($_POST['require_pair']) ? !empty($_POST['require_pair']) : null,
        ];
        // filter nulls
        $data = array_filter($data, function($v){ return $v !== null; });
        \ApexOmega\Core\ArtistManager::save_rhythm_settings($data);
        wp_send_json_success(['message'=>'الگوی ریتم ذخیره شد','settings'=>\ApexOmega\Core\ArtistManager::get_rhythm_settings()]);
    }
    private static function save_autowatch(): void {
        $data = [
            'enabled' => isset($_POST['enabled']) ? !empty($_POST['enabled']) : null,
            'threshold' => isset($_POST['threshold']) ? (int)$_POST['threshold'] : null,
            'min_views' => isset($_POST['min_views']) ? (int)$_POST['min_views'] : null,
            'max_views' => isset($_POST['max_views']) ? (int)$_POST['max_views'] : null,
            'batch' => isset($_POST['batch']) ? (int)$_POST['batch'] : null,
            'only_recent_days' => isset($_POST['only_recent_days']) ? (int)$_POST['only_recent_days'] : null,
        ];
        $data = array_filter($data, function($v){ return $v !== null; });
        \ApexOmega\Core\AutoWatch::save_settings($data);
        wp_send_json_success(['message'=>'نگهبان ذخیره شد','settings'=>\ApexOmega\Core\AutoWatch::get_settings()]);
    }
    private static function save_commentor(): void {
        $data = [
            'enabled' => isset($_POST['enabled']) ? !empty($_POST['enabled']) : null,
            'threshold' => isset($_POST['threshold']) ? (int)$_POST['threshold'] : null,
            'min_comments' => isset($_POST['min_comments']) ? (int)$_POST['min_comments'] : null,
            'max_comments' => isset($_POST['max_comments']) ? (int)$_POST['max_comments'] : null,
            'daily_growth' => isset($_POST['daily_growth']) ? (int)$_POST['daily_growth'] : null,
            'max_per_post' => isset($_POST['max_per_post']) ? (int)$_POST['max_per_post'] : null,
            'close_after_batch' => isset($_POST['close_after_batch']) ? (int)$_POST['close_after_batch'] : null,
            'mention_title' => isset($_POST['mention_title']) ? (int)$_POST['mention_title'] : null,
            'batch' => isset($_POST['batch']) ? (int)$_POST['batch'] : null,
            'only_recent_days' => isset($_POST['only_recent_days']) ? (int)$_POST['only_recent_days'] : null,
        ];
        $data = array_filter($data, function($v){ return $v !== null; });
        \ApexOmega\Core\CommentGuardian::save_settings($data);
        wp_send_json_success(['message'=>'نگهبان کامنت ذخیره شد','settings'=>\ApexOmega\Core\CommentGuardian::get_settings()]);
    }
    private static function run_commentor_now(): void {
        $res = \ApexOmega\Core\CommentGuardian::run_manual();
        $last = get_option('apex_omega_commentor_last_run', []);
        wp_send_json_success(['message'=>'اجرای نگهبان کامنت انجام شد','last'=>$last,'debug'=>$res]);
    }
    private static function commentor_diag(): void {
        $diag = \ApexOmega\Core\CommentGuardian::diag();
        wp_send_json_success($diag);
    }
    private static function start_tier_job(): void {
        $counts = $_POST['counts'] ?? [];
        if (is_string($counts)) $counts = json_decode(stripslashes($counts), true) ?: [];
        $clean=[]; foreach ((array)$counts as $k=>$v){ $k=sanitize_text_field($k); $clean[$k]=max(0,(int)$v); }
        $filters = ['category'=>sanitize_text_field($_POST['category']??'all'),'post_type'=>sanitize_text_field($_POST['post_type']??'any'),'artist_aware'=>!empty($_POST['artist_aware'])];
        $chunk_size = isset($_POST['chunk_size']) ? max(10,min(200,(int)$_POST['chunk_size'])) : 100;
        // ذخیره auto_tier مثل apply_tier
        $auto_enable=!empty($_POST['auto_enable']);
        if($auto_enable){ update_option('apex_omega_auto_tier',['enabled'=>true,'counts'=>$clean,'filters'=>$filters,'updated_at'=>current_time('mysql',true)],false); \ApexOmega\Core\TierManager::schedule_auto(); }
        else { $auto=get_option('apex_omega_auto_tier',[]); if(!empty($auto['enabled'])){ update_option('apex_omega_auto_tier',['enabled'=>false],false); \ApexOmega\Core\TierManager::unschedule_auto(); } }
        $res=\ApexOmega\Core\TierManager::start_distribution_job($clean,$filters,$chunk_size);
        if(empty($res['success'])) wp_send_json_error($res,400);
        wp_send_json_success($res);
    }
    private static function process_tier_chunk(): void {
        $exec=sanitize_text_field($_POST['execution_id']??'');
        if(!$exec) wp_send_json_error(['message'=>'execution_id الزامی است'],400);
        $chunk_size=isset($_POST['chunk_size'])? (int)$_POST['chunk_size']:0;
        $res=\ApexOmega\Core\TierManager::process_job_chunk($exec,$chunk_size);
        if(empty($res['success'])) wp_send_json_error($res,400);
        wp_send_json_success($res);
    }
    private static function tier_job_status(): void {
        $exec=sanitize_text_field($_POST['execution_id']??'');
        if(!$exec) wp_send_json_error(['message'=>'execution_id الزامی است'],400);
        $res=\ApexOmega\Core\TierManager::get_job_status($exec);
        if(empty($res['success'])) wp_send_json_error($res,400);
        wp_send_json_success($res);
    }
    private static function send_post_comments(): void {
        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        $count = isset($_POST['count']) ? (int) $_POST['count'] : 3;
        if (!$post_id || !get_post($post_id)) wp_send_json_error(['message'=>'نوشته نامعتبر'], 400);
        if (!current_user_can('edit_post', $post_id) && !apex_omega_user_can_manage()) wp_send_json_error(['message'=>'دسترسی ندارید'], 403);
        $res = \ApexOmega\Core\CommentGuardian::send_for_post($post_id, $count);
        if (!empty($res['success'])) wp_send_json_success($res);
        wp_send_json_error($res, 400);
    }

    private static function preview_weight_sync(): void {
        $filters = [
            'category' => sanitize_text_field($_POST['category'] ?? 'all'),
            'post_type' => sanitize_text_field($_POST['post_type'] ?? 'any'),
            'limit' => isset($_POST['limit']) ? (int)$_POST['limit'] : 10000,
        ];
        $res = \ApexOmega\Core\ArtistManager::preview_weight_sync($filters);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }
    private static function apply_weight_sync(): void {
        $filters = [
            'category' => sanitize_text_field($_POST['category'] ?? 'all'),
            'post_type' => sanitize_text_field($_POST['post_type'] ?? 'any'),
            'limit' => isset($_POST['limit']) ? (int)$_POST['limit'] : 10000,
        ];
        $res = \ApexOmega\Core\ArtistManager::apply_weight_sync($filters);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }
    private static function start_weight_sync_job(): void {
        $filters = ['category'=>sanitize_text_field($_POST['category']??'all'),'post_type'=>sanitize_text_field($_POST['post_type']??'any'),'limit'=>isset($_POST['limit'])?(int)$_POST['limit']:5000];
        $chunk_size = isset($_POST['chunk_size']) ? max(10,min(200,(int)$_POST['chunk_size'])) : 100;
        $res = \ApexOmega\Core\ArtistManager::start_weight_sync_job($filters, $chunk_size);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }
    private static function process_weight_chunk(): void {
        $exec = sanitize_text_field($_POST['execution_id'] ?? '');
        if (!$exec) wp_send_json_error(['message'=>'execution_id الزامی است'],400);
        $chunk_size = isset($_POST['chunk_size']) ? (int)$_POST['chunk_size'] : 0;
        $res = \ApexOmega\Core\ArtistManager::process_weight_chunk($exec, $chunk_size);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }
    private static function toggle_hit(): void {
        $pid = (int)($_POST['post_id'] ?? 0);
        if (!$pid) wp_send_json_error(['message'=>'post_id لازم است'],400);
        $res = \ApexOmega\Core\ArtistManager::toggle_hit($pid);
        wp_send_json_success($res);
    }
    private static function save_hits(): void {
        $ids = $_POST['post_ids'] ?? [];
        if (is_string($ids)) $ids = json_decode(stripslashes($ids), true) ?: explode(',', $ids);
        $ids = array_map('intval', (array)$ids);
        $clear = !empty($_POST['clear_first']);
        \ApexOmega\Core\Trace::log('save_hits', ['n' => count($ids), 'clear' => $clear ? 1 : 0]);
        $res = \ApexOmega\Core\ArtistManager::save_hits($ids, $clear);
        \ApexOmega\Core\Trace::log('save_hits:done', ['saved' => (int)($res['saved'] ?? 0)]);
        wp_send_json_success($res);
    }
    private static function suggest_hits(): void {
        $term_id = isset($_POST['term_id']) ? (int)$_POST['term_id'] : null;
        $limit = isset($_POST['limit']) ? max(5,min(50,(int)$_POST['limit'])) : 20;
        $res = \ApexOmega\Core\ArtistManager::suggest_hits_via_ai($term_id, $limit);
        if (empty($res['success'])) wp_send_json_error($res,400);
        wp_send_json_success($res);
    }
    private static function clear_hits(): void {
        \ApexOmega\Core\ArtistManager::clear_hits();
        wp_send_json_success(['message'=>'تمام هیت‌ها پاک شد']);
    }
    private static function reseed_artist(): void {
        $term_id = (int)($_POST['term_id'] ?? 0);
        $tax = sanitize_text_field($_POST['taxonomy'] ?? '');
        if ($tax === '__auto__') $tax = '';
        $rmin = isset($_POST['range_min']) && $_POST['range_min'] !== '' ? (int)$_POST['range_min'] : null;
        $rmax = isset($_POST['range_max']) && $_POST['range_max'] !== '' ? (int)$_POST['range_max'] : null;
        if ($rmin !== null) { $rmin = max(1000, min(12000000, $rmin)); }
        if ($rmax !== null) { $rmax = max(1000, min(12000000, $rmax)); }
        $res = \ApexOmega\Core\ArtistManager::reseed_artist_variance($term_id, $tax, $rmin, $rmax);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }
    private static function start_reseed_job(): void {
        $term_id = (int)($_POST['term_id'] ?? 0);
        $tax = sanitize_text_field($_POST['taxonomy'] ?? '');
        if ($tax === '__auto__') $tax = '';
        $rmin = isset($_POST['range_min']) && $_POST['range_min'] !== '' ? (int)$_POST['range_min'] : null;
        $rmax = isset($_POST['range_max']) && $_POST['range_max'] !== '' ? (int)$_POST['range_max'] : null;
        $chunk = isset($_POST['chunk_size']) ? max(5,min(50,(int)$_POST['chunk_size'])) : 15;
        if ($rmin !== null) { $rmin = max(1000, min(12000000, $rmin)); }
        if ($rmax !== null) { $rmax = max(1000, min(12000000, $rmax)); }
        $res = \ApexOmega\Core\ArtistManager::start_reseed_job($term_id, $tax, $rmin, $rmax, $chunk);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }
    private static function start_trend_job(): void {
        $chunk = isset($_POST['chunk_size']) ? max(5, min(50, (int)$_POST['chunk_size'])) : 10;
        $res = \ApexOmega\Core\ArtistManager::start_reseed_job(0, '', null, null, $chunk, true);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }
    private static function process_reseed_chunk(): void {
        $exec = sanitize_text_field($_POST['execution_id'] ?? $_POST['exec'] ?? '');
        $chunk = isset($_POST['chunk_size']) ? max(5,min(50,(int)$_POST['chunk_size'])) : 0;
        $res = \ApexOmega\Core\ArtistManager::process_reseed_chunk($exec, $chunk);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }
    private static function reseed_job_status(): void {
        $exec = sanitize_text_field($_POST['execution_id'] ?? '');
        $job = \ApexOmega\Core\Database::get_job($exec);
        if (!$job) wp_send_json_error(['message'=>'کار یافت نشد'],404);
        wp_send_json_success(['job'=>$job,'percent'=> $job['total']? round((int)$job['processed']/(int)$job['total']*100,1):0 ]);
    }
    private static function apply_premium_selected(): void {
        $with_comments = !empty($_POST['with_comments']);
        $res = \ApexOmega\Core\ArtistManager::apply_premium_to_selected_works(0, $with_comments);
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }

    private static function apply_comments_selected(): void {
        // پارامترها: count_min, count_max (بازه مثل بازدید), mode=add|set, only_zero, is_premium
        $min = isset($_POST['count_min']) ? max(1, (int)$_POST['count_min']) : 5;
        $max = isset($_POST['count_max']) && $_POST['count_max'] !== '' ? max($min, (int)$_POST['count_max']) : $min;
        // اگر کاربر یک عدد واحد فرستاده (count) — fallback
        if (isset($_POST['count']) && $_POST['count'] !== '' && empty($_POST['count_min'])) {
            $min = max(1, (int)$_POST['count']);
            $max = $min;
        }
        $mode = isset($_POST['mode']) ? sanitize_text_field($_POST['mode']) : 'add'; // add = افزودن N جدید، set = رساندن به N
        if (!in_array($mode, ['add','set'], true)) $mode = 'add';
        $only_zero = !empty($_POST['only_zero']);
        $is_premium = isset($_POST['is_premium']) ? (!empty($_POST['is_premium']) ? true : false) : null;
        // 2.2.32: AI در افزودن گروهی پیش‌فرض خاموش است (تند و بدون ریسک Timeout)
        $use_ai = !empty($_POST['use_ai']);
        // فیلتر منبع: selected-works (پیش‌فرض) یا همه فیلتر فعلی؟
        $source = isset($_POST['source_ids']) ? sanitize_text_field($_POST['source_ids']) : 'selected';
        $ids = [];
        if ($source === 'filtered' && !empty($_POST['filtered_ids'])) {
            $raw = $_POST['filtered_ids'];
            if (is_string($raw)) $raw = json_decode(stripslashes($raw), true) ?: explode(',', $raw);
            $ids = array_map('intval', (array)$raw);
            $ids = array_filter($ids);
        } else {
            $ids = \ApexOmega\Core\ArtistManager::get_selected_works_ids(5000);
        }
        if (empty($ids)) wp_send_json_error(['message'=>'هیچ پستی در دسته selected-works یافت نشد.'], 400);
        @set_time_limit(300);
        // 2.2.32: ردگیر — اگر ریکوئست بمیرد، آخرین مرحله در پنل می‌ماند
        $GLOBALS['apex_t0'] = microtime(true);
        \ApexOmega\Core\Trace::begin('ajax:apply_comments_selected posts=' . count($ids));
        // پست‌های نیمه‌کارهٔ اجرای قبلی اول صف را می‌گیرند (هیچ پیشرفتی دور ریخته نمی‌شود)
        $prev_pending = get_option('apex_omega_comments_pending_ids', []);
        if (is_array($prev_pending) && $prev_pending) {
            $prev_pending = array_values(array_filter(array_map('intval', $prev_pending)));
            $ids = array_values(array_unique(array_merge($prev_pending, $ids)));
        }
        // بودجهٔ زمانی نرم: اگر تعداد پست‌ها زیاد است، هر بار فقط بخشی پردازش شود
        // تا ریکوئست با ۵۰۴/Timeout نکشد (که صفحهٔ «خطای مهم» می‌دهد).
        $t0 = microtime(true);
        $per_post = max(1, $max);
        $budget = (float) apply_filters('apex_omega_comment_ajax_seconds', 18.0); // ثانیه — محافظه‌کارانه برای هاست‌های اشتراکی
        $cap_by_budget = (int) max(3, floor($budget / (0.35 + 0.06 * $per_post)));
        $batch_ids = $ids;
        $remaining = [];
        if (count($ids) > $cap_by_budget) {
            $batch_ids = array_slice($ids, 0, $cap_by_budget);
            $remaining = array_slice($ids, $cap_by_budget);
            update_option('apex_omega_comments_pending_ids', $remaining, false);
        } else {
            delete_option('apex_omega_comments_pending_ids');
        }
        update_option('apex_omega_comments_pending_opts', [
            'min' => $min, 'max' => $max, 'mode' => $mode,
            'only_zero' => $only_zero, 'is_premium' => $is_premium, 'use_ai' => $use_ai,
        ], false);
        \ApexOmega\Core\Trace::log('ajax:batch', ['n' => count($batch_ids), 'cap' => $cap_by_budget, 'min' => $min, 'max' => $max]);
        $res = \ApexOmega\Core\CommentGuardian::bulk_apply_to_ids($batch_ids, $min, $max, [
            'mode' => $mode,
            'only_zero' => $only_zero,
            'is_premium' => $is_premium,
            'use_ai' => $use_ai,
        ]);
        \ApexOmega\Core\Trace::log('ajax:batch-returned', ['comments' => (int)($res['applied_comments'] ?? 0)]);
        if (is_array($res)) {
            if (!empty($res['timed_out'])) {
                // نیمه‌کاره ماند → باقی را برای تیک بعدی نگه دار
                $done_ids = array_map(function ($d) { return (int)($d['post_id'] ?? 0); }, (array)($res['details'] ?? []));
                $left = array_values(array_diff($batch_ids, $done_ids));
                $remaining = array_merge($left, $remaining);
                if ($remaining) update_option('apex_omega_comments_pending_ids', $remaining, false);
            }
            $res['processed_posts'] = count($batch_ids);
            $res['remaining_posts'] = count($remaining);
            $res['total_posts'] = count($ids);
            $res['elapsed'] = round(microtime(true) - $t0, 1);
            if ($remaining && empty($res['timed_out'])) {
                $res['message'] = ($res['message'] ?? '') . ' — ' . number_format_i18n(count($batch_ids))
                    . ' آهنگ در این اجرا پردازش شد؛ ' . number_format_i18n(count($remaining))
                    . ' آهنگ باقی مانده، دوباره دکمه را بزن (یا چند دقیقه صبر کن تا تیک خودکار ادامه دهد).';
            } elseif ($remaining && !empty($res['timed_out'])) {
                $res['message'] = ($res['message'] ?? '') . ' — زمان اجرا پر شد؛ ' . number_format_i18n(count($remaining))
                    . ' آهنگ در صف ماند و در تیک بعدی (۵ دقیقه) خودکار ادامه می‌یابد.';
            }
        }
        if (empty($res['success'])) wp_send_json_error($res, 400);
        wp_send_json_success($res);
    }

    private static function comment_stats_selected(): void {
        global $wpdb;
        $ids = \ApexOmega\Core\ArtistManager::get_selected_works_ids(5000);
        $total_site = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish'");
        $auto_count = count($ids);
        $total_comments_site = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved='1'");
        $comments_selected = 0;
        $zero = 0;
        $buckets = ['0'=>0,'1-5'=>0,'6-15'=>0,'16-30'=>0,'30+'=>0];
        $with_comments = 0;
        if (!empty($ids)) {
            /**
             * 2.3.5 — دسته‌بندی IN().
             * قبلاً با ۵۰۰۰ شناسه یک کوئری غول‌آسا زده می‌شد. در MySQL این هم
             * رشتهٔ SQL بزرگی می‌سازد و هم نتیجهٔ GROUP BY را یک‌جا برمی‌گرداند.
             * حالا ۵۰۰تایی دسته می‌شود (حداکثر ۱۰ کوئری کوچک) و هر دسته آزاد.
             */
            $map = [];
            foreach (array_chunk($ids, 500) as $__chunk) {
                $in = implode(',', array_map('intval', $__chunk));
                if ($in === '') continue;
                $rows = $wpdb->get_results("SELECT comment_post_ID, COUNT(*) as c FROM {$wpdb->comments} WHERE comment_approved='1' AND comment_post_ID IN ($in) GROUP BY comment_post_ID", ARRAY_A);
                foreach ((array) $rows as $r) $map[(int) $r['comment_post_ID']] = (int) $r['c'];
                unset($rows, $in, $__chunk);
            }
            foreach ($ids as $pid) {
                $c = $map[$pid] ?? 0;
                $comments_selected += $c;
                if ($c === 0) { $buckets['0']++; $zero++; }
                elseif ($c <= 5) $buckets['1-5']++;
                elseif ($c <= 15) $buckets['6-15']++;
                elseif ($c <= 30) $buckets['16-30']++;
                else $buckets['30+']++;
                if ($c > 0) $with_comments++;
            }
        }
        $avg = $auto_count ? round($comments_selected / $auto_count, 1) : 0;
        $pct_with = $auto_count ? round($with_comments / $auto_count * 100, 1) : 0;
        $pct_selected_of_site = $total_site ? round($auto_count / $total_site * 100, 1) : 0;
        wp_send_json_success([
            'total_site'=>$total_site,
            'auto_count'=>$auto_count,
            'pct_selected'=>$pct_selected_of_site,
            'total_comments_site'=>$total_comments_site,
            'comments_selected'=>$comments_selected,
            'avg'=>$avg,
            'with_comments'=>$with_comments,
            'zero'=>$zero,
            'pct_with'=>$pct_with,
            'pct_zero'=> $auto_count ? round($zero/$auto_count*100,1) : 0,
            'buckets'=>$buckets,
        ]);
    }

}
