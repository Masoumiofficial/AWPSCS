<?php if (!defined('ABSPATH')) exit;
$total_posts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish'");
$evergreen = \ApexOmega\Core\Evergreen::get_settings();
$autowatch = \ApexOmega\Core\AutoWatch::get_settings();
$commentor = \ApexOmega\Core\CommentGuardian::get_settings();
$ever_enabled = !empty($evergreen['enabled']);
$aw_enabled = !empty($autowatch['enabled']);
$cm_enabled = !empty($commentor['enabled']);
$overall = ($ever_enabled?33:0)+($aw_enabled?33:0)+($cm_enabled?34:0);
$autowatch_last = get_option('apex_omega_autowatch_last_run', []);
$commentor_last = get_option('apex_omega_commentor_last_run', []);
$rhythm = \ApexOmega\Core\ArtistManager::get_rhythm_settings();
$health = \ApexOmega\Core\Scheduler::health();
$h_stalled = !empty($health['is_stalled']) || !empty($health['no_work']);
$h_dead = !empty($health['is_dead']) || (!empty($health['no_work']) && $h_stalled);
$h_rep = $health['report'] ?? ['views'=>['last'=>0,'hours_ago'=>-1,'days_ago'=>-1,'count_24h'=>0],'kksr'=>['last'=>0,'hours_ago'=>-1,'days_ago'=>-1,'count_24h'=>0],'comments'=>['last'=>0,'hours_ago'=>-1,'days_ago'=>-1,'count_24h'=>0],'reasons'=>[],'cooldown_left'=>0,'below_threshold'=>0,'eligible'=>0];
$h_when = function (array $row): string {
    if (empty($row['last'])) return 'هیچ‌وقت';
    $d = (int)($row['days_ago'] ?? 0);
    if ($d >= 2) return number_format_i18n($d) . ' روز پیش';
    return $d === 1 ? 'دیروز' : (int) max(1, (int)$row['hours_ago']) . ' ساعت پیش';
};
$h_minutes = (int)$health['minutes_since_last_run'];
$h_last = $h_minutes < 0 ? 'هیچ‌وقت' : ($h_minutes < 60 ? number_format_i18n($h_minutes) . ' دقیقه پیش' : number_format_i18n((int)round($h_minutes / 60)) . ' ساعت پیش');
$h_next = $health['next_main'] ? date_i18n('H:i', $health['next_main'] + (int)(get_option('gmt_offset') * HOUR_IN_SECONDS)) : '—';
?>
<div class="wrap apex-glass-wrap">
  <div class="apex-hero" style="background: linear-gradient(135deg,#0e7490 0%,#059669 50%,#9333ea 100%); color:#fff; border:none;">
    <div>
      <h1 style="margin:0;font-size:26px;color:#fff;">⚙️ اتوماسیون حرفه‌ای — رشد خودکار و اصولی</h1>
      <p style="margin:6px 0 0;opacity:0.9;">۳ موتور مستقل: Evergreen (رشد روزانه) + نگهبان تازه‌ها + نگهبان کامنت — هر کدام تفکیک‌شده، قابل کنترل، با درصد پیشرفت.</p>
    </div>
    <div class="apex-hero-stats" style="color:#fff;">
      <div style="background:rgba(255,255,255,0.15);"><span class="big" style="color:#fff;"><?php echo $overall; ?>٪</span><small style="color:#fff;">اتوماسیون فعال</small></div>
      <div style="background:rgba(255,255,255,0.15);"><span class="big" style="color:#fff;"><?php echo ($ever_enabled?1:0)+($aw_enabled?1:0)+($cm_enabled?1:0); ?> / 3</span><small style="color:#fff;">موتور روشن</small></div>
      <div style="background:rgba(255,255,255,0.15);"><span class="big" style="color:#fff;"><?php echo esc_html(number_format_i18n($total_posts)); ?></span><small style="color:#fff;">آهنگ تحت پوشش</small></div>
    </div>
  </div>
<!-- ⏱ سلامت زمان‌بندی — چرا آمار تغییر نمی‌کند؟ -->
<div class="apex-card" style="margin-top:14px;border-top:4px solid <?php echo $h_stalled ? '#dc2626' : '#059669'; ?>;">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
    <div>
      <h3 style="margin:0;">⏱ سلامت زمان‌بندی (WP-Cron)</h3>
      <small style="color:#64748b;">اگر اینجا قرمز است، هیچ موتوری اجرا نمی‌شود؛ آمار قفل می‌ماند.</small>
    </div>
    <span class="apex-badge" style="background:<?php echo $h_stalled ? '#fee2e2' : '#dcfce7'; ?>;color:<?php echo $h_stalled ? '#991b1b' : '#166534'; ?>;font-weight:800;">
      <?php echo $h_stalled ? '⛔ متوقف' : '✅ سالم'; ?>
    </span>
  </div>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;margin-top:10px;font-size:12px;">
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px;">آخرین تیک<br><strong><?php echo esc_html($h_last); ?></strong></div>
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px;">اجرای بعدی<br><strong><?php echo esc_html($h_next); ?></strong><?php if ($health['overdue_main'] > 300): ?><br><small style="color:#b91c1c;"><?php echo esc_html(number_format_i18n((int)round($health['overdue_main']/60)) . ' دقیقه گذشته'); ?></small><?php endif; ?></div>
    <div style="background:<?php echo ($h_rep['views']['days_ago'] >= 2 || $h_rep['views']['days_ago'] < 0) ? '#fef2f2' : '#f0fdf4'; ?>;border:1px solid #e2e8f0;border-radius:10px;padding:8px;">آخرین تغییر بازدید<br><strong><?php echo esc_html($h_when($h_rep['views'])); ?></strong><br><small style="color:#64748b;"><?php echo esc_html(number_format_i18n((int)$h_rep['views']['count_24h'])) ?> در ۲۴ ساعت</small></div>
    <div style="background:<?php echo ($h_rep['kksr']['days_ago'] >= 2 || $h_rep['kksr']['days_ago'] < 0) ? '#fef2f2' : '#f0fdf4'; ?>;border:1px solid #e2e8f0;border-radius:10px;padding:8px;">آخرین تغییر امتیاز<br><strong><?php echo esc_html($h_when($h_rep['kksr'])); ?></strong></div>
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px;">آخرین کامنت<br><strong><?php echo esc_html($h_when($h_rep['comments'])); ?></strong></div>
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px;">WP-Cron<br><strong><?php echo $health['cron_disabled'] ? '❌ غیرفعال' : '✅ فعال'; ?></strong><?php if (!empty($health['cron_lock'])): ?><br><small style="color:#b91c1c;">قفل doing_cron باز است</small><?php endif; ?></div>
  </div>
  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px;font-size:11px;color:#475569;">
    <span class="apex-badge" style="background:<?php echo $ever_enabled?'#dcfce7':'#fee2e2'; ?>;">Evergreen: <?php echo $ever_enabled?'روشن':'خاموش'; ?></span>
    <span class="apex-badge" style="background:<?php echo $aw_enabled?'#dcfce7':'#fee2e2'; ?>;">نگهبان تازه‌ها: <?php echo $aw_enabled?'روشن':'خاموش'; ?></span>
    <span class="apex-badge" style="background:<?php echo $cm_enabled?'#dcfce7':'#fee2e2'; ?>;">کامنت: <?php echo $cm_enabled?'روشن':'خاموش'; ?></span>
    <span class="apex-badge" style="background:#e0f2fe;">زیر آستانه: <?php echo esc_html(number_format_i18n((int)$h_rep['below_threshold'])); ?></span>
    <span class="apex-badge" style="background:#fef3c7;">در کول‌داون: <?php echo esc_html(number_format_i18n((int)$h_rep['cooldown_left'])); ?></span>
  </div>

  <?php if ($h_stalled): ?>
  <div style="margin-top:10px;background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:10px;font-size:12px;color:#7f1d1d;line-height:1.9;">
    <strong>چرا آمار تغییر نمی‌کند؟</strong>
    <?php if (!empty($health['no_work'])): ?>
      <br>• <strong>هر سه موتور خاموش‌اند</strong> — حتی با کرون سالم هم آمار عوض نمی‌شود. دکمهٔ «روشن کردن همه» پایین همین کارت.
    <?php endif; ?>
    <?php if (!empty($health['cron_lock'])): ?>
      <br>• قفل <code>doing_cron</code> از <?php echo esc_html(number_format_i18n((int)round((time() - (float)$health['cron_lock']) / 60))); ?> دقیقه پیش باز مانده؛ وردپرس تا پاک شدن آن کرون را اجرا نمی‌کند. دکمهٔ «ترمیم زمان‌بندی» پاکش می‌کند.
    <?php endif; ?>
    <?php foreach (($h_rep['reasons'] ?? []) as $r): ?>
      <?php if (in_array($r['code'], ['autowatch_off','evergreen_off'], true) && !empty($health['no_work'])) continue; ?>
      <br>• <?php echo esc_html($r['text']); ?>
    <?php endforeach; ?>
    <?php if ($health['cron_disabled']): ?>
      <br>• در <code>wp-config.php</code> مقدار <code>DISABLE_WP_CRON</code> روی <code>true</code> است، پس وردپرس خودش کرون را صدا نمی‌زند. یا آن را <code>false</code> کنید، یا در سرور یک Cron واقعی روی <code>wp-cron.php</code> بگذارید (هر ۵ دقیقه).
    <?php endif; ?>
    <?php if ($h_minutes < 0 || $h_minutes > 45): ?>
      <br>• یا کرون سایت قفل شده یا هیچ بازدیدی برای اجرای آن نبوده (سایت کم‌ترافیک + کرون مبتنی بر بازدید).
    <?php endif; ?>
    <br>• دکمهٔ «ترمیم زمان‌بندی» رویدادها را از نو می‌سازد؛ اگر سرور Cron واقعی دارد، آدرس زیر را به آن بدهید:
    <br><code style="font-size:11px;">wget -q -O - https://<?php echo esc_html(wp_parse_url(home_url(), PHP_URL_HOST)); ?>/wp-cron.php?doing_wp_cron</code>
  </div>
  <?php endif; ?>

  <?php if (!empty($health['ai']['down']) || (!$health['ai']['configured'])): ?>
  <div style="margin-top:10px;background:#fffbeb;border:1px solid #fde68a;border-radius:12px;padding:10px;font-size:12px;color:#78350f;line-height:1.9;">
    <strong>سرویس هوش مصنوعی:</strong>
    <?php if (!$health['ai']['configured']): ?>
      کلید AI تنظیم نشده — کامنت‌ها از استخر محلی ساخته می‌شوند (کار می‌کند، فقط تنوع کمتر).
    <?php else: ?>
      پاسخ نمی‌دهد، پس درخواست‌های AI موقتاً کنار گذاشته می‌شوند تا تیک کند نشود.
      <?php if (!empty($health['ai']['last_failure']['reason'])): ?><br><small><?php echo esc_html($health['ai']['last_failure']['reason']); ?></small><?php endif; ?>
      <br><small>آدرس فعلی: <code><?php echo esc_html($health['ai']['endpoint']); ?></code> — آدرس جدید: <code>https://api.gapgpt.ir/v1/chat/completions</code></small>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:10px;">
    <button type="button" id="apex-cron-fix" class="button button-apex" style="background:#0e7490;color:#fff;">🔧 ترمیم زمان‌بندی</button>
    <button type="button" id="apex-cron-test" class="button" style="border-color:#0e7490;color:#0e7490;font-weight:800;">▶️ اجرای فوری (بازدید + امتیاز + کامنت)</button>
    <button type="button" id="apex-automation-pause" class="button" style="border-color:#dc2626;color:#dc2626;">⏸ توقف کل اتوماسیون</button>
    <button type="button" id="apex-automation-resume" class="button" style="border-color:#059669;color:#059669;">▶️ روشن کردن همه</button>
    <span id="apex-cron-result" style="font-weight:700;font-size:12px;"></span>
  </div>
</div>

<div class="apex-card" style="margin-top:14px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
      <h3 style="margin:0;">📈 وضعیت کلی اتوماسیون</h3>
      <span class="apex-badge" style="background:<?php echo $overall>=80?'#059669':($overall>=40?'#f59e0b':'#ef4444'); ?>;color:#fff;"><?php echo $overall; ?>٪ فعال</span>
    </div>
    <div style="background:#e5e7eb;border-radius:999px;height:14px;margin-top:10px;overflow:hidden;">
      <div style="height:100%;width:<?php echo $overall; ?>%;background:linear-gradient(90deg,#0e7490,#059669);transition:width 0.6s;"></div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:10px;text-align:center;font-size:12px;">
      <div style="background:<?php echo $ever_enabled?'#ecfeff':'#fef2f2'; ?>;border:1px solid <?php echo $ever_enabled?'#06b6d4':'#fca5a5'; ?>;border-radius:8px;padding:8px;">🌱 Evergreen<br><strong><?php echo $ever_enabled?'✅ فعال':'⭕ خاموش'; ?></strong> — <?php echo $evergreen['rate_percent']; ?>٪/۵دقیقه</div>
      <div style="background:<?php echo $aw_enabled?'#fff7ed':'#fef2f2'; ?>;border:1px solid <?php echo $aw_enabled?'#f97316':'#fca5a5'; ?>;border-radius:8px;padding:8px;">👀 نگهبان تازه‌ها<br><strong><?php echo $aw_enabled?'✅ فعال':'⭕ خاموش'; ?></strong> — آستانه <?php echo number_format_i18n($autowatch['threshold']); ?></div>
      <div style="background:<?php echo $cm_enabled?'#faf5ff':'#fef2f2'; ?>;border:1px solid <?php echo $cm_enabled?'#9333ea':'#fca5a5'; ?>;border-radius:8px;padding:8px;">💬 نگهبان کامنت<br><strong><?php echo $cm_enabled?'✅ فعال':'⭕ خاموش'; ?></strong> — سقف <?php echo $commentor['max_per_post']; ?>/پست</div>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:14px;margin-top:14px;">
    <!-- Evergreen -->
    <div class="apex-card" style="border-top:4px solid #14b8a6; background:#f0fdfa;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
        <h3 style="margin:0;color:#0f766e;">🌱 رشد مداوم Evergreen</h3>
        <label style="display:flex;align-items:center;gap:6px;background:#fff;border:1px solid #14b8a6;border-radius:999px;padding:4px 12px;font-weight:800;cursor:pointer;">
          <input type="checkbox" id="apex-evergreen-enabled" <?php checked($ever_enabled,true); ?>> فعال
        </label>
      </div>
      <small style="color:#134e4a;">بعد توزیع اولیه، همه آهنگ‌ها هر ۵ دقیقه طبیعی رشد می‌کنند تا سقف 10M — S-curve + ضریب تیره.</small>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px;">
        <label>نرخ رشد هر ۵ دقیقه (%):<br><input type="number" id="apex-evergreen-rate" step="0.01" min="0.005" max="0.5" value="<?php echo esc_attr($evergreen['rate_percent']); ?>" style="width:100%;"></label>
        <label>سقف بازدید:<br><input type="number" id="apex-evergreen-max" min="50000" max="10000000" value="<?php echo esc_attr($evergreen['max_views']); ?>" style="width:100%;"></label>
      </div>
      <div style="margin-top:10px;display:flex;gap:8px;align-items:center;">
        <button id="apex-evergreen-save" type="button" class="button button-apex" style="background:#0f766e;border-color:#0f766e;">💾 ذخیره Evergreen</button>
        <span id="apex-evergreen-result" style="font-weight:700;"></span>
      </div>
      <div style="background:#fff;border-radius:8px;padding:8px;margin-top:10px;font-size:12px;color:#6b7280;">
        پیشنهاد: 0.03–0.05% = 5–8% روزانه. الماس 30٪ سریع‌تر، تازه 40٪ کندتر. <code>apex_omega_tick</code> هر ۵ دقیقه.
      </div>
    </div>

    <!-- AutoWatch -->
    <div class="apex-card" style="border-top:4px solid #f97316; background:#fff7ed;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
        <h3 style="margin:0;color:#9a3412;">👀 نگهبان پست‌های تازه</h3>
        <label style="display:flex;align-items:center;gap:6px;background:#fff;border:1px solid #f97316;border-radius:999px;padding:4px 12px;font-weight:800;cursor:pointer;">
          <input type="checkbox" id="apex-autowatch-enabled" <?php checked($aw_enabled,true); ?>> فعال
        </label>
      </div>
      <small style="color:#7c2d12;">پست‌های زیر 10K (تازه اسکریپتی) را شارژ می‌کند تا ۰ نماند — وزن‌محور + cooldown.</small>
      <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-top:12px;">
        <label>آستانه تازه:<br><input type="number" id="apex-autowatch-threshold" min="1000" max="50000" step="1000" value="<?php echo esc_attr($autowatch['threshold']); ?>" style="width:100%;"></label>
        <label>هر تیک چند پست:<br><input type="number" id="apex-autowatch-batch" min="5" max="50" step="1" value="<?php echo esc_attr($autowatch['batch']); ?>" style="width:100%;"></label>
        <label>حداقل شارژ:<br><input type="number" id="apex-autowatch-min" min="100" max="5000" step="100" value="<?php echo esc_attr($autowatch['min_views']); ?>" style="width:100%;"></label>
        <label>حداکثر شارژ:<br><input type="number" id="apex-autowatch-max" min="1000" max="50000" step="1000" value="<?php echo esc_attr($autowatch['max_views']); ?>" style="width:100%;"></label>
        <label>فقط چند روز اخیر:<br><input type="number" id="apex-autowatch-recent" min="0" max="365" step="1" value="<?php echo esc_attr($autowatch['only_recent_days']); ?>" style="width:100%;"> <small>0=همه</small></label>
        <button id="apex-autowatch-save" type="button" class="button button-apex" style="background:#ea580c;border-color:#ea580c;align-self:end;">💾 ذخیره نگهبان</button>
      </div>
      <div style="margin-top:8px;font-size:12px;color:#6b7280;">
        <?php if (!empty($autowatch_last['at'])): ?><span style="color:#065f46;">آخرین: <?php echo esc_html($autowatch_last['at']); ?> — <?php echo esc_html($autowatch_last['done']); ?> پست</span><?php endif; ?>
        <span id="apex-autowatch-result" style="font-weight:700;"></span>
      </div>
    </div>

    <!-- Commentor -->
    <div class="apex-card" style="border-top:4px solid #9333ea; background:#faf5ff;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
        <h3 style="margin:0;color:#6b21a8;">💬 نگهبان کامنت هوشمند</h3>
        <label style="display:flex;align-items:center;gap:6px;background:#fff;border:1px solid #9333ea;border-radius:999px;padding:4px 12px;font-weight:800;cursor:pointer;">
          <input type="checkbox" id="apex-commentor-enabled" <?php checked($cm_enabled,true); ?>> فعال
        </label>
      </div>
      <small style="color:#581c87;">برای هر آهنگ کامنت فارسی مرتبط با نام ایرانی انگلیسی می‌گذارد — وزن‌محور، طبیعی.</small>
      <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-top:12px;">
        <label>آستانه تازه:<br><input type="number" id="apex-commentor-threshold" min="1000" max="50000" step="1000" value="<?php echo esc_attr($commentor['threshold']); ?>" style="width:100%;"></label>
        <label>سقف هر پست:<br><input type="number" id="apex-commentor-maxpost" min="10" max="100" step="5" value="<?php echo esc_attr($commentor['max_per_post']); ?>" style="width:100%;"></label>
        <label>حداقل تازه:<br><input type="number" id="apex-commentor-min" min="1" max="5" step="1" value="<?php echo esc_attr($commentor['min_comments']); ?>" style="width:100%;"></label>
        <label>حداکثر تازه:<br><input type="number" id="apex-commentor-max" min="1" max="5" step="1" value="<?php echo esc_attr($commentor['max_comments']); ?>" style="width:100%;"></label>
        <label>رشد روزانه پرطرفدار:<br><input type="number" id="apex-commentor-daily" min="1" max="5" step="1" value="<?php echo esc_attr($commentor['daily_growth']); ?>" style="width:100%;"></label>
        <label>پردازش روزانه:<br><input type="number" id="apex-commentor-batch" min="0" max="500" step="10" value="<?php echo esc_attr($commentor['batch']); ?>" style="width:100%;"> <small>0=همه</small></label>
        <label>فقط چند روز اخیر:<br><input type="number" id="apex-commentor-recent" min="0" max="365" step="1" value="<?php echo esc_attr($commentor['only_recent_days']); ?>" style="width:100%;"> <small>0=همه</small></label>
        <label style="grid-column:1/-1;display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #c4b5fd;border-radius:10px;padding:8px 10px;">
          <input type="checkbox" id="apex-commentor-close" <?php checked(!empty($commentor['close_after_batch']), true); ?>>
          <span><strong>بستن کامنت بعد از هر اجرا</strong><br><small style="color:#6b21a8;">پیشنهاد سئو: از جمع‌شدن اسپم لینک روی آهنگ‌های قدیمی جلوگیری می‌کند. فقط پست‌هایی که خود افزونه باز کرده، دوباره بسته می‌شوند.</small></span>
        </label>
        <label style="grid-column:1/-1;display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #a7f3d0;border-radius:10px;padding:8px 10px;">
          <input type="checkbox" id="apex-commentor-title" <?php checked(!empty($commentor['mention_title']), true); ?>>
          <span><strong>اسم آهنگ در کامنت بیاید</strong><br><small style="color:#065f46;">پیش‌فرض خاموش و همیشه بهتر است خاموش بماند: کاربری که داخل صفحهٔ همان آهنگ است اسمش را تکرار نمی‌کند. تعریف از خواننده و اشاره به تیکهٔ ترانه سر جای خودش می‌ماند.</small></span>
        </label>
        <button type="button" id="apex-commentor-save" class="button button-apex" style="background:#7c3aed;">💬 ذخیره</button>
      </div>
      <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;">
        <button type="button" id="apex-commentor-run" class="button button-apex secondary" style="background:#fff;color:#7c3aed;border-color:#7c3aed;">▶️ اجرای فوری (تست)</button>
        <span id="apex-commentor-result" style="font-weight:700;"></span>
        <?php if (!empty($commentor_last['at'])): ?><small style="color:#065f46;">آخرین: <?php echo esc_html($commentor_last['at']); ?> → <?php echo esc_html($commentor_last['posts']); ?> پست → <?php echo esc_html($commentor_last['comments']); ?> کامنت</small><?php endif; ?>
      </div>
    </div>
  </div>

  <?php
  // 🩺 2.2.32 — «ردیاب خطای مهم»: دقیقاً بگو کجا مرد. بدون نیاز به لاگ هاست.
  $tr_tail = \ApexOmega\Core\Trace::tail();
  $tr_last = \ApexOmega\Core\Trace::last();
  $tr_fatal = get_option('apex_omega_fatal_log', []);
  $tr_fatal_last = is_array($tr_fatal) && !empty($tr_fatal['last']) ? $tr_fatal['last'] : [];
  $tr_err = get_option('apex_omega_last_error', []);
  ?>
  <?php
  $light_on = function_exists('apex_omega_light_mode') && apex_omega_light_mode();
  $blocked_min = function_exists('apex_omega_heavy_block_seconds') ? (int) ceil(apex_omega_heavy_block_seconds() / 60) : 0;
  ?>
  <?php if ($blocked_min > 0): ?>
  <div class="apex-card" style="margin-top:14px;border-top:4px solid #dc2626;background:#fef2f2;">
    <h3 style="margin:0;color:#991b1b;">🛑 عملیات سنگین موقتاً قفل است (~<?php echo esc_html(number_format_i18n($blocked_min)); ?> دقیقه)</h3>
    <p style="margin:6px 0 0;color:#7f1d1d;font-size:12px;">
      طی ۱۰ دقیقهٔ گذشته دو خطای «کمبود حافظه» ثبت شده است. تا پایان این بازه، عملیات دسته‌ای (افزودن کامنت گروهی،
      توزیع هوشمند، همگام‌سازی وزن، تنوع‌دهی هنرمند) با پیام روشن رد می‌شود — <strong>سایت خطا نمی‌دهد</strong>.
      تیک خودکار و نمایش آمار سالم است.
    </p>
    <p style="margin:8px 0 0;">
      <a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(add_query_arg('apex_light', '1'), 'apex_light')); ?>">✅ حالت سبک را روشن کن و قفل را بردار</a>
    </p>
  </div>
  <?php endif; ?>
  <div class="apex-card" style="margin-top:14px;border-top:4px solid <?php echo $light_on ? '#059669' : '#94a3b8'; ?>;">
    <h3 style="margin:0;color:<?php echo $light_on ? '#065f46' : '#334155'; ?>;"><?php echo $light_on ? '🍃 حالت سبک روشن است' : '⚖️ حالت سبک (برای هاست کم‌حافظه)'; ?></h3>
    <p style="margin:6px 0 0;color:#475569;font-size:12px;">
      در حالت سبک: صفحهٔ «آثار منتخب» ۲۰ ردیف نشان می‌دهد، هیستوگرام بازدید با شمارش گروهی سبک ساخته می‌شود،
      درخواست‌های AI در عملیات گروهی خاموش است و سقف هر اجرا کوچک‌تر می‌شود.
      اگر هاستت حافظهٔ کم می‌دهد (مثل خطای <code>Allowed memory size … exhausted</code>) این را روشن بگذار.
    </p>
    <p style="margin:8px 0 0;">
      <a class="button" href="<?php echo esc_url(wp_nonce_url(add_query_arg('apex_light', $light_on ? '0' : '1'), 'apex_light')); ?>">
        <?php echo $light_on ? 'خاموش کردن حالت سبک' : 'روشن کردن حالت سبک'; ?>
      </a>
    </p>
  </div>
  <div class="apex-card" id="apex-trace" style="margin-top:14px; border-top:4px solid #7c3aed;">
    <h3 style="margin:0;color:#7c3aed;">🩺 ردیاب خطا — اگر «خطای مهم» دیدی، اینجا دقیقاً می‌گوید کجا بود</h3>
    <p style="margin:6px 0 0;color:#475569;font-size:12px;">
      هر اجرای سنگین (افزودن کامنت، تیک، کرون) مراحلش را اینجا می‌نویسد. اگر اجرایی نیمه‌کاره بمیرد،
      آخرین خطِ باقی‌مانده همان نقطهٔ خطاست — همان یک خط را برای پشتیبانی بفرست.
      <br><strong>حافظه:</strong> مصرف فعلی <?php echo esc_html(\ApexOmega\Core\Trace::memory_used_mb()); ?>MB
      از سقف <?php $lim = \ApexOmega\Core\Trace::memory_limit_bytes(); echo esc_html($lim > 0 ? round($lim / 1048576) . 'MB' : 'نامحدود'); ?>
      — اگر به ۸۰٪ برسد، عملیات دسته‌ای خودش را متوقف می‌کند تا سایت خطا ندهد.
    </p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;margin-top:10px;">
      <div style="background:#faf5ff;border:1px solid #ddd6fe;border-radius:10px;padding:10px;">
        <strong style="color:#5b21b6;">آخرین مرحلهٔ ثبت‌شده</strong><br>
        <small style="color:#6b7280;"><?php echo !empty($tr_last['at']) ? esc_html(human_time_diff((int)$tr_last['at'], time())) . ' پیش' : 'هنوز چیزی ثبت نشده'; ?></small>
        <pre style="white-space:pre-wrap;word-break:break-word;background:#fff;border:1px solid #ede9fe;border-radius:8px;padding:8px;margin:6px 0 0;font-size:11px;max-height:120px;overflow:auto;"><?php echo esc_html($tr_last['line'] ?? '—'); ?></pre>
      </div>
      <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:10px;">
        <strong style="color:#991b1b;">آخرین Fatal</strong><br>
        <small style="color:#6b7280;"><?php echo !empty($tr_fatal_last['at']) ? esc_html(human_time_diff((int)$tr_fatal_last['at'], time())) . ' پیش' : 'هیچ Fatal ثبت نشده ✅'; ?></small>
        <pre style="white-space:pre-wrap;word-break:break-word;background:#fff;border:1px solid #fee2e2;border-radius:8px;padding:8px;margin:6px 0 0;font-size:11px;max-height:120px;overflow:auto;"><?php echo esc_html(!empty($tr_fatal_last['msg']) ? $tr_fatal_last['msg'] . ' — ' . ($tr_fatal_last['file'] ?? '') : '—'); ?></pre>
      </div>
      <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:10px;padding:10px;">
        <strong style="color:#9a3412;">آخرین خطای اجرایی</strong><br>
        <small style="color:#6b7280;"><?php echo !empty($tr_err['at']) ? esc_html(human_time_diff((int)$tr_err['at'], time())) . ' پیش' : 'هیچ خطایی ثبت نشده ✅'; ?></small>
        <pre style="white-space:pre-wrap;word-break:break-word;background:#fff;border:1px solid #ffedd5;border-radius:8px;padding:8px;margin:6px 0 0;font-size:11px;max-height:120px;overflow:auto;"><?php echo esc_html(!empty($tr_err['message']) ? $tr_err['message'] . ' — ' . ($tr_err['file'] ?? '') : '—'); ?></pre>
      </div>
    </div>
    <?php $log_tail = \ApexOmega\Core\Trace::log_read(4000); ?>
    <div style="margin-top:10px;background:#0f172a;border-radius:10px;padding:10px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
        <strong style="color:#e2e8f0;font-size:12px;">📄 لاگ داخلی افزونه (بدون نیاز به لاگ هاست)</strong>
        <span style="color:#94a3b8;font-size:11px;">
          <?php echo \ApexOmega\Core\Trace::log_writable() ? 'قابل نوشتن ✅' : 'قابل نوشتن نیست ⚠️ (wp-content اجازه نمی‌دهد)'; ?>
          — <?php echo esc_html(wp_basename(\ApexOmega\Core\Trace::log_file())); ?>
        </span>
      </div>
      <pre style="white-space:pre-wrap;word-break:break-word;background:#020617;color:#cbd5e1;border-radius:8px;padding:8px;font-size:11px;max-height:220px;overflow:auto;margin:6px 0 0;direction:ltr;text-align:left;"><?php echo esc_html($log_tail !== '' ? $log_tail : '— هنوز خطایی ثبت نشده —'); ?></pre>
      <p style="display:flex;gap:6px;flex-wrap:wrap;margin:6px 0 0;">
        <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(add_query_arg('apex_log_download', '1'), 'apex_log_download')); ?>">⬇️ دانلود لاگ</a>
        <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(add_query_arg('apex_log_clear', '1'), 'apex_log_clear')); ?>">🧹 پاک کردن لاگ</a>
      </p>
    </div>
    <details style="margin-top:10px;">
      <summary style="cursor:pointer;color:#475569;font-size:12px;">نمایش ردپای کامل آخرین اجرا (حداکثر ۱۶۰۰ کاراکتر)</summary>
      <pre style="white-space:pre-wrap;word-break:break-word;background:#0f172a;color:#e2e8f0;border-radius:8px;padding:10px;font-size:11px;max-height:240px;overflow:auto;"><?php echo esc_html($tr_tail !== '' ? $tr_tail : '—'); ?></pre>
    </details>
    <p style="margin:8px 0 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
      <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(add_query_arg('apex_trace_clear', '1'), 'apex_trace_clear')); ?>">🧹 پاک کردن ردپا</a>
      <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(add_query_arg('apex_ai_fast', '1'), 'apex_ai_fast')); ?>">⚡ روشن کردن «حالت بدون AI» (۶۰ دقیقه)</a>
      <span style="color:#6b7280;font-size:11px;">اگر هنگام افزودن کامنت سایت کند/خطا می‌شود، این را بزن؛ همهٔ کامنت‌ها محلی ساخته می‌شوند.</span>
      <span style="color:#6b7280;font-size:11px;">اگر ردپا خالی است یعنی از نسخهٔ ۲.۲.۳۲ هنوز اجرایی انجام نشده.</span>
      <?php if ($log_tail !== ''): ?>
        <span class="apex-pill" style="background:#fee2e2;color:#991b1b;border-color:#fecaca;">⚠️ لاگ داخلی خطا دارد — پایین را ببین</span>
      <?php endif; ?>
    </p>
  </div>

  <div class="apex-card" style="margin-top:14px; border-top:4px solid #0e7490; background:#ecfeff;">
    <h3 style="margin:0;color:#0e7490;">🧠 چطور اصولی نگه داریم؟</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;margin-top:10px;">
      <div style="background:#fff;border:1px solid #a5f3fc;border-radius:10px;padding:12px;"><strong>۱) وزن‌ها واقعی</strong><br><small>معین 95، ناشناس 20 — بعد وزن عوض شد یک‌کلیک همگام‌سازی بزن.</small></div>
      <div style="background:#fff;border:1px solid #99f6e4;border-radius:10px;padding:12px;"><strong>۲) Evergreen روشن</strong><br><small>0.03–0.04% روزانه 6–8% — تا سقف تیره می‌ماند.</small></div>
      <div style="background:#fff;border:1px solid #fed7aa;border-radius:10px;padding:12px;"><strong>۳) نگهبان‌ها روشن</strong><br><small>تازه‌ها 0 نمی‌مانند، میلیونی‌ها دست نمی‌خورند.</small></div>
    </div>
  </div>
</div>
<script>
(function(){
  function getNonce(){ return (window.ApexOmega&&ApexOmega.nonce) || document.querySelector('input[name=\"_wpnonce\"]')?.value || ''; }
  function getAjax(){ return (window.ApexOmega&&ApexOmega.ajax_url) || '/wp-admin/admin-ajax.php'; }
  function apexPost(action, extra){ var fd=new FormData(); fd.append('action',action); fd.append('_ajax_nonce',getNonce()); for(var k in extra) fd.append(k, extra[k]); return fetch(getAjax(),{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.text().then(t=>{ try{return JSON.parse(t);}catch(e){ throw new Error(t.slice(0,300).replace(/<[^>]*>/g,''));}})); }
  function qs(id){return document.getElementById(id);}
  function bindOnce(id, h){ var el=qs(id); if(!el||el.dataset.vanilla) return; el.dataset.vanilla='1'; el.addEventListener('click', e=>{e.preventDefault(); e.stopImmediatePropagation(); h(el,e);});}
  function run(){
    bindOnce('apex-evergreen-save', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='ذخیره…';
      var enabled=qs('apex-evergreen-enabled')?.checked?1:0, rate=parseFloat(qs('apex-evergreen-rate')?.value)||0.04, max=parseInt(qs('apex-evergreen-max')?.value)||10000000;
      var resEl=qs('apex-evergreen-result'); if(resEl) resEl.textContent='در حال ذخیره…';
      apexPost('apex_save_evergreen',{enabled:enabled,rate_percent:rate,max_views:max}).then(j=>{ if(j.success){ if(resEl){resEl.textContent='✅ ذخیره شد'; resEl.style.color='#065f46';}} else if(resEl){resEl.textContent='❌ '+(j.data.message||'خطا'); resEl.style.color='#991b1b';}}).catch(err=>{ if(resEl){resEl.textContent='❌ '+err; resEl.style.color='#991b1b';}}).finally(()=>{ btn.disabled=false; btn.textContent=o; });
    });
    bindOnce('apex-autowatch-save', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='ذخیره…';
      var enabled=qs('apex-autowatch-enabled')?.checked?1:0, threshold=parseInt(qs('apex-autowatch-threshold')?.value)||10000, minv=parseInt(qs('apex-autowatch-min')?.value)||500, maxv=parseInt(qs('apex-autowatch-max')?.value)||10000, batch=parseInt(qs('apex-autowatch-batch')?.value)||20, recent=parseInt(qs('apex-autowatch-recent')?.value)||60;
      var resEl=qs('apex-autowatch-result'); if(resEl) resEl.textContent='در حال ذخیره…';
      apexPost('apex_save_autowatch',{enabled:enabled,threshold:threshold,min_views:minv,max_views:maxv,batch:batch,only_recent_days:recent}).then(j=>{ if(j.success){ if(resEl){resEl.textContent='✅ '+j.data.message; resEl.style.color='#065f46';}} else if(resEl){resEl.textContent='❌ '+(j.data?.message||'خطا'); resEl.style.color='#991b1b';}}).catch(err=>{ if(resEl){resEl.textContent='❌ '+err; resEl.style.color='#991b1b';}}).finally(()=>{ btn.disabled=false; btn.textContent='💾 ذخیره نگهبان'; });
    });
    bindOnce('apex-cron-fix', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='در حال ترمیم…'; var resEl=qs('apex-cron-result');
      apexPost('apex_cron_fix',{resume:1}).then(j=>{ if(j.success && resEl){ resEl.textContent='✅ '+j.data.message; resEl.style.color='#065f46'; setTimeout(()=>location.reload(), 900); } else if(resEl){ resEl.textContent='❌ '+(j.data?.message||'خطا'); resEl.style.color='#991b1b'; } }).catch(e=>{ if(resEl){ resEl.textContent='❌ '+e; resEl.style.color='#991b1b'; } }).finally(()=>{ btn.disabled=false; btn.textContent=o; });
    });
    bindOnce('apex-cron-test', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='⏳ در حال اجرای موتورها…'; var resEl=qs('apex-cron-result');
      if(resEl){ resEl.textContent='⏳ اجرای همهٔ موتورها (بازدید/امتیاز/کامنت)…'; resEl.style.color='#0e7490'; }
      apexPost('apex_run_tick',{deep:1}).then(j=>{
        if(j.success && resEl){
          var r=j.data.run||{}; resEl.textContent='✅ '+j.data.message; resEl.style.color = (r.changed>0?'#065f46':'#92400e');
        } else if(resEl){ resEl.textContent='❌ '+(j.data?.message||j.data?.msg||'خطا در اجرا'); resEl.style.color='#991b1b'; }
      }).catch(e=>{ if(resEl){ resEl.textContent='❌ '+e; resEl.style.color='#991b1b'; } }).finally(()=>{ btn.disabled=false; btn.textContent=o; setTimeout(()=>location.reload(), 2500); });
    });
    bindOnce('apex-automation-pause', function(btn){
      if(!confirm('همهٔ موتورها (Evergreen، نگهبان پست تازه، کامنت) خاموش شوند؟')) return;
      btn.disabled=true; apexPost('apex_automation_pause_all',{}).then(j=>{ if(j.success){ location.reload(); } }).finally(()=>{ btn.disabled=false; });
    });
    bindOnce('apex-automation-resume', function(btn){
      btn.disabled=true; apexPost('apex_automation_resume_all',{}).then(j=>{ if(j.success){ location.reload(); } }).finally(()=>{ btn.disabled=false; });
    });
    bindOnce('apex-commentor-save', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='ذخیره…';
      var enabled=qs('apex-commentor-enabled')?.checked?1:0, threshold=parseInt(qs('apex-commentor-threshold')?.value)||10000, minc=parseInt(qs('apex-commentor-min')?.value)||2, maxc=parseInt(qs('apex-commentor-max')?.value)||4, daily=parseInt(qs('apex-commentor-daily')?.value)||2, maxpost=parseInt(qs('apex-commentor-maxpost')?.value)||60, batch=parseInt(qs('apex-commentor-batch')?.value), recent=parseInt(qs('apex-commentor-recent')?.value)||0, closeAfter=qs('apex-commentor-close')?.checked?1:0, mentionTitle=qs('apex-commentor-title')?.checked?1:0; if(isNaN(batch)) batch=0;
      var resEl=qs('apex-commentor-result'); if(resEl) resEl.textContent='در حال ذخیره…';
      apexPost('apex_save_commentor',{enabled:enabled,threshold:threshold,min_comments:minc,max_comments:maxc,daily_growth:daily,max_per_post:maxpost,batch:batch,only_recent_days:recent,close_after_batch:closeAfter,mention_title:mentionTitle}).then(j=>{ if(j.success){ if(resEl){resEl.textContent='✅ '+j.data.message; resEl.style.color='#065f46';}} else if(resEl){resEl.textContent='❌ '+(j.data?.message||'خطا'); resEl.style.color='#991b1b';}}).catch(err=>{ if(resEl){resEl.textContent='❌ '+err; resEl.style.color='#991b1b';}}).finally(()=>{ btn.disabled=false; btn.textContent='💬 ذخیره'; });
    });
    bindOnce('apex-commentor-run', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='در حال اجرا…'; var resEl=qs('apex-commentor-result'); if(resEl) resEl.textContent='⏳ در حال اجرا…';
      apexPost('apex_run_commentor_now',{}).then(j=>{ if(j.success){ if(resEl){ var l=j.data.last||{}; resEl.innerHTML='✅ '+(l.posts||0)+' پست → '+(l.comments||0)+' کامنت'; resEl.style.color='#065f46';}} else if(resEl){ resEl.textContent='❌ '+(j.data?.message||'خطا'); resEl.style.color='#991b1b'; }}).catch(err=>{ if(resEl){resEl.textContent='❌ '+err;}}).finally(()=>{ btn.disabled=false; btn.textContent='▶️ اجرای فوری (تست)'; });
    });
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',run); else run(); setTimeout(run,600);
})();
</script>
