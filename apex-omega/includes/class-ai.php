<?php
namespace ApexOmega\Core;

if (!defined('ABSPATH')) exit;

class AI_Helper {
    const OPTION_KEY = 'apex_omega_ai_settings';

    /**
     * 2.3.8 — سقف اندازهٔ کلید API.
     *
     * ریشهٔ خطای «cURL error 100: HTTP request too large»: آپشن
     * `apex_omega_ai_settings` روی این سایت ۱۱۲ مگابایت بود (باگ رمزگذاری
     * مجدد در ۲.۳.۶ رفع شد). get_settings() آن را رمزگشایی می‌کرد و بعد
     * `'Bearer ' . $key` به‌عنوان هدر HTTP به cURL می‌رفت — هدر ۱۱۲ مگابایتی،
     * بیشتر از سقف ۱۰۰KB خودِ cURL، پس cURL پیش از ارسال ردش می‌کرد.
     * یک کلید واقعی کمتر از ۲۰۰ بایت است؛ ۴۰۹۶ بایت سخاوتمندانه است.
     */
    const MAX_KEY_BYTES = 4096;

    /** خواندن خام آپشن — بدون رمزگشایی، بدون کوئری اضافه. */
    private static function raw(): array {
        $s = get_option(self::OPTION_KEY, []);
        return is_array($s) ? $s : [];
    }

    public static function get_settings(): array {
        $defaults = [
            'provider' => 'gapgpt', // gapgpt | openai | custom
            'api_key' => '',
            'model' => 'gpt-4o-mini',
            'endpoint' => 'https://api.gapgpt.ir/v1/chat/completions',
        ];
        $saved = get_option(self::OPTION_KEY, []);
        if (!is_array($saved)) $saved = [];
        $merged = wp_parse_args($saved, $defaults);
        // decrypt api_key if encrypted
        if (!empty($merged['api_key'])) {
            $stored = $merged['api_key'];
            // اگر صفحه‌ای ماسک را ذخیره کرده باشد، به‌جای رمز، ماسک ذخیره شده است — که کلید را نابود می‌کند
            $stored = preg_replace('/[^\x20-\x7E]/', '', (string) $stored);

            // 2.3.8: مقدار متورم را هرگز رمزگشایی نکن. این هم از Fatal جلوگیری
            // می‌کند و هم از هدر غول‌آسای cURL. مقدار خراب = «کلید ناموجود»،
            // نه «کلید عجیب»؛ کاربر یک‌بار کلید را دوباره وارد می‌کند.
            if (strlen($stored) > self::MAX_KEY_BYTES) {
                $merged['api_key'] = '';
                $merged['api_key_raw'] = '';
                $merged['api_key_ok'] = false;
                $merged['api_key_had'] = true;
                $merged['api_key_corrupt'] = true;
                $merged['api_key_note'] = 'مقدار ذخیره‌شده ' . round(strlen($stored) / 1048576, 1) . 'MB است و قابل استفاده نیست — کلید را دوباره وارد کنید.';
                $merged['api_key_masked'] = '';
                return $merged;
            }
            // 2.2.37: فرمت جاری enc2: است (helpers). قبلاً فقط enc1:/b64: تشخیص داده می‌شد
            // و کلید ذخیره‌شده با فرمت جدید هرگز رمزگشایی نمی‌شد.
            $is_enc = (strpos($stored, 'enc2:') === 0) || (strpos($stored, 'enc1:') === 0) || (strpos($stored, 'b64:') === 0);
            $dec = $is_enc ? apex_omega_decrypt($stored) : '';
            if ($is_enc && $dec !== '') {
                $merged['api_key_raw'] = $dec;
                $merged['api_key'] = $dec;
            } else {
                // legacy plain — همان‌طور بمان (ولی هرگز ماسک را کلید نگیر)
                $merged['api_key_raw'] = $is_enc ? '' : $stored;
                $merged['api_key'] = $is_enc ? '' : $stored;
            }
            $merged['api_key_ok'] = ($merged['api_key'] !== '');
            $merged['api_key_had'] = ($stored !== '');
            // masked for UI
            $merged['api_key_masked'] = $merged['api_key'] ? '••••••••' : '';
            // 2.3.10: شاهدِ قابل‌نمایش برای «ذخیره شد یا نه» — طول کلید رمزگشایی‌شده
            // و طول مقدار خام ذخیره‌شده. اگر این‌ها صفر بمانند، کلید واقعاً نرفته است.
            $merged['api_key_len'] = strlen((string) $merged['api_key']);
            $merged['api_key_stored_len'] = strlen((string) $stored);
        } else {
            $merged['api_key_masked'] = '';
            $merged['api_key_raw'] = '';
            $merged['api_key_len'] = 0;
            $merged['api_key_stored_len'] = 0;
        }
        return $merged;
    }

    // آدرس قدیمی api.gapgpt.app از دسترس خارج شده → خودکار به api.gapgpt.ir مهاجرت کن
    const ENDPOINT_DEFAULT = 'https://api.gapgpt.ir/v1/chat/completions';

    public static function migrate_endpoint(): bool {
        $opt = get_option(self::OPTION_KEY, []);
        if (!is_array($opt) || empty($opt['endpoint'])) return false;
        $ep = (string)$opt['endpoint'];
        $legacy = (strpos($ep, 'api.gapgpt.app') !== false || strpos($ep, '://gapgpt.app') !== false);
        if (!$legacy) return false;
        $opt['endpoint'] = str_replace(['api.gapgpt.app', '://gapgpt.app'], ['api.gapgpt.ir', '://api.gapgpt.ir'], $ep);
        update_option(self::OPTION_KEY, $opt, false);
        error_log('[APEX Ω] AI endpoint migrated to ' . $opt['endpoint']);
        return true;
    }

    // ثبت خطای سرویس AI — اگر سرویس مرده باشد، ۳۵٪ کامنت‌ها نباید وقت تیک را بگیرند
    public static function note_failure(string $reason = ''): void {
        $prev = get_option('apex_omega_ai_last_failure', []);
        $fails = (int)($prev['fails'] ?? 0) + 1;
        if (!empty($prev['at']) && (time() - (int)$prev['at'] > 6 * HOUR_IN_SECONDS)) $fails = 1;
        update_option('apex_omega_ai_last_failure', ['at' => time(), 'fails' => $fails, 'reason' => mb_substr($reason, 0, 200)], false);
    }

    public static function note_success(): void {
        delete_option('apex_omega_ai_last_failure');
    }

    // آیا سرویس AI همین حالا خراب است؟ (خطای اخیر کمتر از ۶ ساعت پیش و ۳ خطای پشت‌سرهم)
    public static function is_service_down(): bool {
        $f = get_option('apex_omega_ai_last_failure', []);
        if (empty($f['at'])) return false;
        $fails = (int)($f['fails'] ?? 1);
        return (time() - (int)$f['at'] < 6 * HOUR_IN_SECONDS) && $fails >= 3;
    }

    /*
     * 2.2.32 — «مسیر همیشه سریع» برای حجم‌های بالا.
     * اگر کاربر در عملیات دسته‌ای بدون AI را انتخاب کند (یا موارد زیر را رد کند)،
     * حتی یک درخواست شبکه هم زده نمی‌شود؛ چون روی هاست اشتراکی هر درخواست
     * بیرونی می‌تواند کل ریکوئست را به Timeout/504 بکشاند.
     */
    const FAST_FLAG = 'apex_omega_ai_fast_until';

    public static function set_fast_mode(int $seconds = 3600): void {
        update_option(self::FAST_FLAG, time() + max(60, $seconds), false);
        self::note_failure('حالت سریع (بدون AI) روشن شد — قبل از هر درخواست بررسی می‌شود.');
        // fails=3 را دستی ست کن تا is_service_down() بلافاصله true شود
        $prev = get_option('apex_omega_ai_last_failure', []);
        $prev['fails'] = max(3, (int)($prev['fails'] ?? 0));
        $prev['at'] = time();
        update_option('apex_omega_ai_last_failure', $prev, false);
    }

    public static function fast_mode_active(): bool {
        return (int) get_option(self::FAST_FLAG, 0) > time();
    }

    public static function clear_fast_mode(): void {
        delete_option(self::FAST_FLAG);
        delete_option('apex_omega_ai_last_failure');
    }

    private static function is_allowed_endpoint(string $url): bool {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) return false;
        $allowed = ['api.gapgpt.ir','api.gapgpt.app','api.openai.com','gapgpt.ir','gapgpt.app','openrouter.ai'];
        $host = strtolower($host);
        foreach ($allowed as $a) if ($host === $a || substr($host, -strlen('.'.$a)) === '.'.$a) return true;
        return false;
    }
    /**
     * 2.2.38: کلید API را همان‌طور که هست (رمز) نگه می‌دارد.
     * get_settings() عمداً کلید را رمزگشایی می‌کند تا در نمایش/فیلد ماسک شود؛
     * اگر save بدون کلید جدید بیاید نباید با «کلید رمزگشایی‌شده» دوباره ذخیره شود.
     */
    public static function stored_key(): string {
        $saved = get_option(self::OPTION_KEY, []);
        $k = is_array($saved) ? (string) ($saved['api_key'] ?? '') : '';
        $k = (string) preg_replace('/[^\x20-\x7E]/', '', $k);
        // 2.3.8: مقدار متورم «کلید» نیست؛ آن را به‌عنوان کلید برنگردان
        if (strlen($k) > self::MAX_KEY_BYTES) return '';
        return $k;
    }

    public static function save_settings(array $data): void {
        /**
         * 2.3.8 — «ذخیرهٔ تنظیمات کار نمی‌کند».
         *
         * قبلاً این‌جا `self::get_settings()` صدا زده می‌شد که کل مقدار
         * ۱۱۲ مگابایتی را رمزگشایی می‌کرد — یعنی ذخیرهٔ یک کلید کوچک جدید
         * به همان Fatal/سقف حافظه می‌خورد. حالا فقط مقدار خام + پیش‌فرض‌ها.
         */
        $cur = wp_parse_args(self::raw(), [
            'provider' => 'gapgpt',
            'api_key' => '',
            'model' => 'gpt-4o-mini',
            'endpoint' => self::ENDPOINT_DEFAULT,
            'api_key_raw' => '',
        ]);
        $raw_key = (string) ($data['api_key'] ?? '');
        $clear = !empty($data['clear_key']);
        // 2.2.38: فیلد خالی یا مقدار ماسک = «کلید فعلی را نگه دار» (نه پاک کردن).
        // پاک کردن فقط با clear_key صریح انجام می‌شود؛ وگرنه هر بار ذخیرهٔ تنظیمات
        // (مثلاً تغییر مدل) کلید را می‌سوزاند.
        if (!$clear && ($raw_key === '' || $raw_key === '••••••••' || preg_match('/^[\x{2022}\x{25CF}\x{00B7}\s]+$/u', $raw_key))) {
            $raw_key = self::stored_key(); // رمز ذخیره‌شده، نه مقدار رمزگشایی‌شده
            if ($raw_key === '') $raw_key = (string) ($cur['api_key'] ?? '');
        }
        if ($clear) $raw_key = '';
        $raw_key = trim($raw_key);
        // already encrypted (our format)?
        $already = (strpos($raw_key, 'enc2:') === 0) || (strpos($raw_key, 'enc1:') === 0) || (strpos($raw_key, 'b64:') === 0);
        $to_store = ($raw_key === '' || $already) ? $raw_key : apex_omega_encrypt(sanitize_text_field($raw_key));
        $new = [
            'provider' => sanitize_text_field($data['provider'] ?? $cur['provider']),
            'api_key' => $to_store,
            'model' => sanitize_text_field($data['model'] ?? $cur['model']),
            'endpoint' => (function() use ($data,$cur){ $ep = esc_url_raw($data['endpoint'] ?? $cur['endpoint']); if (!self::is_allowed_endpoint($ep)) $ep = 'https://api.gapgpt.ir/v1/chat/completions'; return $ep; })(),
        ];
        // اگر کلید خالی آمد، قبلی را نگه دار (برای امنیت فرم)
        if ($to_store === '' && !empty($cur['api_key_raw'])) {
            $new['api_key'] = $cur['api_key_raw'];
        }
        update_option(self::OPTION_KEY, $new, false);
    }

    public static function is_configured(): bool {
        $s = self::get_settings();
        return !empty($s['api_key']) && !empty($s['endpoint']);
    }

    public static function test_connection(): array {
        $s = self::get_settings();
        if (empty($s['api_key'])) return ['success'=>false,'message'=>'کلید GapGPT تنظیم نشده'];
        $payload = [
            'model' => $s['model'] ?: 'gpt-4o-mini',
            'messages' => [
                ['role'=>'system','content'=>'You are a test. Reply with single word: ok'],
                ['role'=>'user','content'=>'ping'],
            ],
            'max_tokens'=>5,
            'temperature'=>0,
        ];
        $resp = wp_remote_post($s['endpoint'], [
            'headers'=>['Authorization'=>'Bearer '.$s['api_key'],'Content-Type'=>'application/json'],
            'body'=>wp_json_encode($payload, JSON_UNESCAPED_UNICODE),
            'timeout'=>12,
        ]);
        if (is_wp_error($resp)) { self::note_failure('WP_Error: '.$resp->get_error_message()); return ['success'=>false,'message'=>'خطا: '.$resp->get_error_message()]; }
        $code = wp_remote_retrieve_response_code($resp);
        $body = wp_remote_retrieve_body($resp);
        if ($code === 200) { self::note_success(); return ['success'=>true,'message'=>'اتصال موفق — GapGPT پاسخ داد','code'=>$code]; }
        $data = json_decode($body,true);
        $msg = $data['error']['message'] ?? $data['message'] ?? substr($body,0,300);
        self::note_failure('HTTP '.$code.': '.$msg);
        return ['success'=>false,'message'=>'کد '.$code.': '.$msg,'code'=>$code,'raw'=>substr($body,0,800)];
    }

    /**
     * پیشنهاد توزیع هوشمند با AI
     * ورودی: تعداد کل آثار، اطلاعات دسته‌ها
     * خروجی: counts per tier + توضیح
     */
    public static function suggest_distribution(int $total_posts, array $tiers): array {
        $settings = self::get_settings();
        if (empty($settings['api_key'])) {
            // fallback به هرم پیش‌فرض
            return [
                'success' => true,
                'source' => 'fallback_pyramid',
                'suggestion' => TierManager::suggested_pyramid($total_posts),
                'explanation' => 'کلید AI تنظیم نشده — از الگوی هرم استاندارد (2% الماس، 25% تازه) استفاده شد.',
            ];
        }

        // ساخت پرامپت فارسی حرفه‌ای
        $tiers_desc = "";
        foreach ($tiers as $t) {
            $tiers_desc .= sprintf("- %s (%s): %s تا %s بازدید، میانگین %s تا %s، %s تا %s رأی\n",
                $t['label'], $t['id'], number_format_i18n($t['views_min']), number_format_i18n($t['views_max']),
                $t['avg_min'], $t['avg_max'], number_format_i18n($t['casts_min']), number_format_i18n($t['casts_max'])
            );
        }

        $prompt = "تو یک متخصص سئو و تحلیل داده برای سایت موسیقی ایرانی هستی.\n";
        $prompt .= "سایت $total_posts آهنگ دارد.\n";
        $prompt .= "۷ دسته داریم:\n$tiers_desc\n";
        $prompt .= "یک توزیع منطقی پیشنهاد بده که هرم طبیعی داشته باشد (تعداد کم در پرطرفدار، زیاد در تازه). ";
        $prompt .= "خروجی فقط JSON باشد با کلید tier_1 تا tier_7 و مجموع دقیقاً $total_posts. ";
        $prompt .= "مثال: {\"tier_1\": 5, \"tier_2\": 12, ...} و یک جمله توضیح کوتاه به فارسی.";

        $payload = [
            'model' => $settings['model'] ?: 'gpt-4o-mini',
            'messages' => [
                ['role' => 'system', 'content' => 'تو یک تحلیلگر داده حرفه‌ای هستی. فقط JSON معتبر برگردان.'],
                ['role' => 'user', 'content' => $prompt],
            ],
            'temperature' => 0.7,
            'max_tokens' => 800,
        ];

        $args = [
            'headers' => [
                'Authorization' => 'Bearer ' . $settings['api_key'],
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => wp_json_encode($payload, JSON_UNESCAPED_UNICODE),
            'timeout' => 20,
            'data_format' => 'body',
        ];

        $resp = wp_remote_post($settings['endpoint'], $args);

        if (is_wp_error($resp)) {
            return [
                'success' => false,
                'source' => 'api_error',
                'message' => 'خطا در تماس با AI: ' . $resp->get_error_message(),
                'fallback' => TierManager::suggested_pyramid($total_posts),
            ];
        }

        $code = wp_remote_retrieve_response_code($resp);
        $body = wp_remote_retrieve_body($resp);
        $data = json_decode($body, true);

        if ($code !== 200 || empty($data['choices'][0]['message']['content'])) {
            return [
                'success' => false,
                'source' => 'api_invalid',
                'message' => 'پاسخ AI نامعتبر بود (کد '.$code.')',
                'raw' => substr($body, 0, 500),
                'fallback' => TierManager::suggested_pyramid($total_posts),
            ];
        }

        $content = $data['choices'][0]['message']['content'];
        // استخراج JSON از متن
        $json = null;
        if (preg_match('/\{.*\}/s', $content, $m)) {
            $json = json_decode($m[0], true);
        } else {
            $json = json_decode(trim($content), true);
        }

        if (!is_array($json)) {
            return [
                'success' => false,
                'source' => 'parse_error',
                'message' => 'JSON پیشنهادی قابل خواندن نبود.',
                'raw_content' => $content,
                'fallback' => TierManager::suggested_pyramid($total_posts),
            ];
        }

        // اعتبارسنجی
        $clean = [];
        $sum = 0;
        foreach (['tier_1','tier_2','tier_3','tier_4','tier_5','tier_6','tier_7'] as $k) {
            $v = isset($json[$k]) ? (int)$json[$k] : 0;
            if ($v < 0) $v = 0;
            $clean[$k] = $v;
            $sum += $v;
        }
        // اگر جمع نشد، نرمالایز
        if ($sum !== $total_posts && $sum > 0) {
            $factor = $total_posts / $sum;
            foreach ($clean as $k=>$v) $clean[$k] = (int) round($v * $factor);
            // اصلاح باقی‌مانده
            $new_sum = array_sum($clean);
            $diff = $total_posts - $new_sum;
            if ($diff !== 0) $clean['tier_7'] += $diff;
        }

        return [
            'success' => true,
            'source' => 'gapgpt',
            'suggestion' => $clean,
            'explanation' => $content,
            'raw' => $data,
        ];
    }

    /**
     * پیشنهاد مقدار برای یک آهنگ خاص (عنوان + دسته)
     */
    public static function suggest_single(string $title, array $tier): array {
        $settings = self::get_settings();
        if (empty($settings['api_key'])) return ['success'=>false,'message'=>'کلید AI نیست'];

        $prompt = "برای آهنگ با عنوان \"$title\" که در دسته \"{$tier['label']}\" (بازدید {$tier['views_min']} تا {$tier['views_max']}) قرار دارد، یک مقدار بازدید واقع‌گرایانه، تعداد رأی و میانگین پیشنهاد بده. خروجی JSON: {\"views\": 12345, \"casts\": 123, \"avg\": 4.5}";

        $payload = [
            'model' => $settings['model'],
            'messages' => [
                ['role'=>'system','content'=>'فقط JSON برگردان'],
                ['role'=>'user','content'=>$prompt],
            ],
            'temperature'=>0.8,
        ];
        $resp = wp_remote_post($settings['endpoint'], [
            'headers'=>['Authorization'=>'Bearer '.$settings['api_key'],'Content-Type'=>'application/json'],
            'body'=>wp_json_encode($payload, JSON_UNESCAPED_UNICODE),
            'timeout'=>15,
        ]);
        if (is_wp_error($resp)) return ['success'=>false,'message'=>$resp->get_error_message()];
        $body = wp_remote_retrieve_body($resp);
        $data = json_decode($body,true);
        $content = $data['choices'][0]['message']['content'] ?? '';
        if (preg_match('/\{.*\}/s',$content,$m)) {
            $j=json_decode($m[0],true);
            if ($j) return ['success'=>true,'data'=>$j,'raw'=>$content];
        }
        return ['success'=>false,'message'=>'پاسخ نامعتبر','raw'=>$content];
    }
}
