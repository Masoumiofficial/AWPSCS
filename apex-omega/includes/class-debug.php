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
        $buf = (string) get_option(self::OPTION, '');
        $buf .= ($buf !== '' ? "\n" : '') . $line;
        if (strlen($buf) > self::MAXLEN) $buf = substr($buf, -self::MAXLEN);
        update_option(self::OPTION, $buf, false);
        // یک نسخهٔ پایدار که با «شروع تازه» پاک نمی‌شود (آخرین وضعیت قبل از مرگ)
        update_option(self::OPTION . '_last', ['at' => time(), 'line' => $line, 'tail' => substr($buf, -600)], false);
    }

    /** شروع یک اجرا: بافر را خالی کن و هدر بگذار. */
    public static function begin(string $scope): void {
        if (!self::on()) return;
        update_option(self::OPTION, gmdate('H:i:s') . ' ▶ ' . $scope . ' | php ' . PHP_VERSION . ' mem ' . size_format(memory_get_usage(true)) . ' lim ' . ini_get('memory_limit'), false);
    }

    public static function tail(): string { return (string) get_option(self::OPTION, ''); }
    public static function last(): array { $x = get_option(self::OPTION . '_last', []); return is_array($x) ? $x : []; }
    public static function clear(): void { delete_option(self::OPTION); delete_option(self::OPTION . '_last'); }

    /**
     * مارک «این پست شروع شد / تمام شد» — اگر فقط «شروع شد» بماند، همان پست مقصر است.
     */
    public static function post(int $post_id, string $phase): void {
        self::log($phase, ['post' => $post_id, 'mem' => size_format(memory_get_usage(true)), 't' => round(microtime(true) - ($GLOBALS['apex_t0'] ?? microtime(true)), 2)]);
    }
}
