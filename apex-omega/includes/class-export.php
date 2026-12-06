<?php
namespace ApexOmega\Core;

if (!defined('ABSPATH')) exit;

class Exporter {
    /** وزن مؤثر هنرمندی که هنوز وزن سفارشی ندارد (همان پیش‌فرض ArtistManager). */
    private static function default_weight(): int {
        return 20;
    }

    private static function escape_csv($v): string {
        $v = (string)$v;
        if (preg_match('/^[\=\+\-\@\|\%]/', $v)) $v = "'" . $v; // CSV injection guard — OWASP
        // double quote escaping
        if (strpos($v, '"') !== false || strpos($v, ',') !== false || strpos($v, "\n") !== false) $v = '"' . str_replace('"', '""', $v) . '"';
        return $v;
    }
    /**
     * 2.3.14 — برون‌بری همهٔ هنرمندان به CSV.
     *
     * ستون‌ها: term_id,slug,count,weight,tier_hint (به‌علاوه name برای خوانایی و
     * weight_source برای اینکه «پیش‌فرض» از «تنظیم‌شده» قابل تفکیک باشد).
     *
     * قبلاً سقف ۱۰۰۰ داشت و اگر سایت بیش از ۱۰۰۰ ترم داشت، بقیه در فایل نبودند
     * و در نتیجه «درون‌ریزی» آن‌ها را هم نمی‌دید.
     */
    public static function export_artist_csv(): string {
        $tax = ArtistManager::detect_artist_taxonomy();
        $rows = [];
        if ($tax) {
            $terms = get_terms(['taxonomy' => $tax, 'hide_empty' => false, 'number' => 0, 'orderby' => 'count', 'order' => 'DESC']);
            if (!is_wp_error($terms)) $rows = $terms;
        }
        $weights = get_option(ArtistManager::OPTION_WEIGHTS, []);
        if (!is_array($weights)) $weights = [];

        // BOM برای اکسل فارسی/عربی — بدون آن ستون‌های فارسی به‌هم می‌ریزند
        $out = "\xEF\xBB\xBF";
        $out .= "term_id,slug,count,weight,tier_hint,name,weight_source\n";
        foreach ($rows as $t) {
            $has  = array_key_exists($t->term_id, $weights);
            $w    = $has ? (int) $weights[$t->term_id] : self::default_weight();
            $out .= implode(",", [
                self::escape_csv($t->term_id),
                self::escape_csv($t->slug),
                self::escape_csv($t->count),
                self::escape_csv($w),
                self::escape_csv(ArtistManager::weight_to_tier_hint($w)),
                self::escape_csv($t->name),
                self::escape_csv($has ? 'custom' : 'default'),
            ]) . "\n";
        }
        return $out;
    }

    /**
     * 2.3.14 — درون‌ریزی CSV هنرمندان؛ فقط ردیف‌هایی که **واقعاً تغییر کرده‌اند**
     * نوشته می‌شوند و بقیه دست‌نخورده می‌مانند.
     *
     * رفتار:
     *  - کلید ردیف: `term_id` (یا `slug` اگر term_id خالی بود)
     *  - اگر `weight` ستون داشته باشد و مقدارش با مقدار فعلی فرق کند ⟶ همان نوشته می‌شود.
     *  - اگر `weight` خالی باشد ⟶ «بدون تغییر» (نه صفر، نه پیش‌فرض).
     *  - ستون‌های اضافی مثل `name`/`count`/`tier_hint` فقط برای اعتبارسنجی خوانده می‌شوند.
     *  - ردیف‌هایی که term_id/slug‌شان وجود ندارد گزارش می‌شوند و نادیده گرفته می‌شوند.
     *  - هیچ ردیفی از آپشن حذف نمی‌شود؛ merge است.
     *
     * @return array{success:bool,message:string,scanned:int,changed:int,unchanged:int,skipped:int,preview:array,bad_rows:array}
     */
    public static function import_artist_csv(string $csv): array {
        $plan = self::plan_artist_csv($csv);
        if (empty($plan['success'])) return $plan;
        if (empty($plan['changed_map'])) {
            unset($plan['changed_map']);
            $plan['message'] = 'هیچ تغییری پیدا نشد — همهٔ وزن‌ها مثل قبل ماندند (هیچ چیزی نوشته نشد).';
            $plan['changed'] = 0;
            return $plan;
        }
        $changed = $plan['changed_map'];
        $stored = ArtistManager::save_weights($changed);   // merge داخل خودش
        $verified = 0;
        foreach ($changed as $tid => $w) {
            if ((int) ($stored[$tid] ?? -1) === $w) $verified++;
        }
        update_option('apex_omega_last_artist_import', [
            'at' => time(), 'scanned' => $plan['scanned'], 'changed' => count($changed),
            'verified' => $verified, 'unchanged' => $plan['unchanged'], 'skipped' => $plan['skipped'],
            'user' => get_current_user_id(),
        ], false);
        $ok = ($verified === count($changed));
        return [
            'success'   => $ok,
            'message'   => $ok
                ? sprintf('انجام شد: %d وزن تغییر کرد و تأیید شد، %d ردیف بدون تغییر ماند.', $verified, $plan['unchanged'])
                : sprintf('نوشتن ناقص بود: %d از %d وزن تأیید شد — دوباره تلاش کنید.', $verified, count($changed)),
            'scanned' => $plan['scanned'], 'changed' => count($changed), 'verified' => $verified,
            'unchanged' => $plan['unchanged'], 'skipped' => $plan['skipped'],
            'preview' => $plan['preview'], 'bad_rows' => $plan['bad_rows'],
            'total_stored' => count((array) $stored),
        ];
    }

    /** 2.3.14 — فقط تحلیل: هیچ چیزی نوشته نمی‌شود. */
    public static function preview_artist_csv(string $csv): array {
        $plan = self::plan_artist_csv($csv);
        if (empty($plan['success'])) return $plan;
        return [
            'success'   => true,
            'dry_run'   => true,
            'message'   => $plan['changed'] > 0
                ? sprintf('پیش‌نمایش: %d وزن تغییر می‌کند، %d ردیف بدون تغییر است، %d ردیف نادیده گرفته می‌شود.', $plan['changed'], $plan['unchanged'], $plan['skipped'])
                : 'هیچ تغییری پیدا نشد — همهٔ وزن‌ها مثل قبل‌اند.',
            'scanned' => $plan['scanned'], 'changed' => $plan['changed'],
            'unchanged' => $plan['unchanged'], 'skipped' => $plan['skipped'],
            'preview' => $plan['preview'], 'bad_rows' => $plan['bad_rows'],
        ];
    }

    /** @internal تحلیل مشترک CSV ⟶ نقشهٔ تغییرات */
    private static function plan_artist_csv(string $csv): array {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);          // BOM
        $csv = str_replace(["\r\n", "\r"], "\n", $csv);
        $lines = array_values(array_filter(explode("\n", $csv), function ($l) {
            return trim($l) !== '';
        }));
        if (count($lines) < 2) return ['success' => false, 'message' => 'CSV خالی است یا فقط سرستون دارد'];

        $header = array_map(function ($h) {
            return strtolower(trim(str_replace('"', '', $h)));
        }, str_getcsv(array_shift($lines)));

        $col = function (string $name) use ($header): int {
            $i = array_search($name, $header, true);
            return $i === false ? -1 : $i;
        };
        $i_tid = $col('term_id');
        $i_slug = $col('slug');
        $i_weight = $col('weight');
        if ($i_tid === -1 && $i_slug === -1) {
            return ['success' => false, 'message' => 'ستون term_id یا slug لازم است (سرستون فعلی: ' . implode(', ', $header) . ')'];
        }
        if ($i_weight === -1) {
            return ['success' => false, 'message' => 'ستون weight لازم است'];
        }

        $tax = ArtistManager::detect_artist_taxonomy();
        if (!$tax) return ['success' => false, 'message' => 'تاکسونومی آرتیست یافت نشد'];

        $all_terms = get_terms(['taxonomy' => $tax, 'hide_empty' => false, 'number' => 0]);
        if (is_wp_error($all_terms)) $all_terms = [];
        $by_id = []; $by_slug = [];
        foreach ($all_terms as $t) {
            $by_id[(int) $t->term_id] = $t;
            $by_slug[$t->slug] = (int) $t->term_id;
        }

        $current = get_option(ArtistManager::OPTION_WEIGHTS, []);
        if (!is_array($current)) $current = [];

        $changed = []; $preview = []; $bad = [];
        $scanned = 0; $unchanged = 0; $skipped = 0;

        foreach ($lines as $n => $line) {
            $row = str_getcsv($line);
            if (!$row || (count($row) === 1 && trim((string) $row[0]) === '')) continue;
            $scanned++;
            $line_no = $n + 2;

            $raw_tid = $i_tid >= 0 ? trim((string) ($row[$i_tid] ?? '')) : '';
            $raw_slug = $i_slug >= 0 ? trim((string) ($row[$i_slug] ?? '')) : '';
            $raw_w = trim((string) ($row[$i_weight] ?? ''));

            $tid = 0;
            if ($raw_tid !== '' && ctype_digit($raw_tid) && isset($by_id[(int) $raw_tid])) {
                $tid = (int) $raw_tid;
            } elseif ($raw_slug !== '' && isset($by_slug[$raw_slug])) {
                $tid = (int) $by_slug[$raw_slug];
            }
            if (!$tid) {
                $skipped++;
                $bad[] = ['line' => $line_no, 'why' => 'هنرمند پیدا نشد', 'term_id' => $raw_tid, 'slug' => $raw_slug];
                continue;
            }
            if ($raw_w === '') { $unchanged++; continue; }        // خالی = دست نزن
            if (!is_numeric($raw_w)) {
                $skipped++;
                $bad[] = ['line' => $line_no, 'why' => 'weight عددی نیست', 'term_id' => $tid, 'value' => $raw_w];
                continue;
            }
            $w = max(0, min(100, (int) round((float) $raw_w)));

            $old = array_key_exists($tid, $current) ? (int) $current[$tid] : null;
            if ($old !== null && $old === $w) { $unchanged++; continue; }   // بدون تغییر
            // 2.3.14: هنرمندی که هنوز وزن سفارشی ندارد، وزن مؤثرش ۲۰ است. اگر در CSV
            // هم ۲۰ باشد «تغییری» نیست — نباید ۲۰ را به‌عنوان وزن سفارشی بنویسیم،
            // وگرنه هر بار برون‌بری/درون‌ریزی همهٔ هنرمندان «تغییرکرده» می‌شوند.
            if ($old === null && $w === self::default_weight()) { $unchanged++; continue; }

            $changed[$tid] = $w;
            if (count($preview) < 50) {
                $preview[] = [
                    'term_id' => $tid,
                    'name'    => $by_id[$tid]->name ?? '',
                    'slug'    => $by_id[$tid]->slug ?? '',
                    'old'     => $old,
                    'new'     => $w,
                ];
            }
        }

        return [
            'success'     => true,
            'scanned'     => $scanned,
            'changed'     => count($changed),
            'unchanged'   => $unchanged,
            'skipped'     => $skipped,
            'preview'     => $preview,
            'bad_rows'    => array_slice($bad, 0, 20),
            'changed_map' => $changed,
        ];
    }

    // صادر کردن تاریخچه به CSV (1000 ردیف آخر)
    public static function export_history_csv(int $limit=1000): string {
        $limit = max(10, min(10000, $limit)); // 1.9.3 PERF-06: سقف 10K نه 5K نامحدود
        $rows = History::get_all_recent($limit);
        $out = "id,post_id,title,field_type,old_value,new_value,delta,source,user_id,execution_id,created_at_gmt\n";
        foreach ($rows as $r) {
            $out .= implode(",", [
                self::escape_csv($r['id']),
                self::escape_csv($r['post_id']),
                self::escape_csv($r['post_title']??''),
                self::escape_csv($r['field_type']),
                self::escape_csv(mb_substr($r['old_value']??'',0,80)),
                self::escape_csv(mb_substr($r['new_value']??'',0,80)),
                self::escape_csv($r['delta']??''),
                self::escape_csv($r['source']),
                self::escape_csv($r['user_id']??''),
                self::escape_csv(substr($r['execution_id']??'',0,8)),
                self::escape_csv($r['created_at_gmt']),
            ]) . "\n";
        }
        return $out;
    }

    // صادر کردن پیکربندی تیره‌ها
    public static function export_tiers_json(): string {
        $tiers = TierManager::get_tiers();
        return wp_json_encode($tiers, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    }

    public static function import_tiers_json(string $json): array {
        $data = json_decode($json, true);
        if (!is_array($data) || empty($data)) return ['success'=>false,'message'=>'JSON نامعتبر'];
        // اعتبارسنجی سخت‌گیرانه — مو لای درز نرود
        if (count($data) < 3 || count($data) > 10) return ['success'=>false,'message'=>'تعداد دسته باید 3-10 باشد'];
        foreach ($data as $t) {
            if (empty($t['id']) || !isset($t['views_min']) || !isset($t['views_max']) || !isset($t['casts_min']) || !isset($t['avg_min'])) return ['success'=>false,'message'=>'ساختار tier نامعتبر: '.wp_json_encode($t,JSON_UNESCAPED_UNICODE)];
            $vm = (int)$t['views_max'];
            if ($vm > 15000000) return ['success'=>false,'message'=>'سقف هر دسته حداکثر 15M است — '.$t['id'].'='.$vm];
            if ((float)$t['avg_max'] > 5.0 || (float)$t['avg_min'] < 0) return ['success'=>false,'message'=>'میانگین نامعتبر: '.$t['id']];
        }
        TierManager::save_tiers($data);
        return ['success'=>true,'count'=>count($data)];
    }
}
