<?php if (!defined('ABSPATH')) exit;
$artist_tax = \ApexOmega\Core\ArtistManager::detect_artist_taxonomy();
// 2.3.12 — صفحه‌بندی واقعی. قبلاً همیشه فقط ۸۰ ترم اول (پرشمارترین) نمایش داده
// می‌شد و بقیهٔ هنرمندان نه دیده می‌شدند و نه قابل امتیازدهی بودند.
$art_page_req = isset($_GET['ap']) ? max(1, (int) $_GET['ap']) : 1;
$art_per_page = isset($_GET['pp']) ? max(10, min(200, (int) $_GET['pp'])) : 50;
$art_search   = isset($_GET['aq']) ? sanitize_text_field(wp_unslash($_GET['aq'])) : '';
$art_orderby  = isset($_GET['ob']) ? sanitize_key($_GET['ob']) : 'count';
if (!in_array($art_orderby, ['count', 'name', 'weight'], true)) $art_orderby = 'count';
$art_order    = (isset($_GET['od']) && strtoupper($_GET['od']) === 'ASC') ? 'ASC' : 'DESC';
$art_page_data = $artist_tax ? \ApexOmega\Core\ArtistManager::get_artists_page($artist_tax, [
    'page' => $art_page_req, 'per_page' => $art_per_page, 'search' => $art_search,
    'orderby' => $art_orderby, 'order' => $art_order,
]) : ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $art_per_page, 'pages' => 0];
$artists = $art_page_data['items'];
$art_total = $art_page_data['total'];
$art_pages = $art_page_data['pages'];
$art_page  = $art_page_data['page'];
$available_taxes = \ApexOmega\Core\ArtistManager::get_available_taxonomies();
$saved_tax = get_option(\ApexOmega\Core\ArtistManager::OPTION_TAXONOMY, '');
$weights_opt = get_option(\ApexOmega\Core\ArtistManager::OPTION_WEIGHTS, []);
$total_artists = (int) $art_total;              // 2.3.12: کل هنرمندان، نه فقط همین صفحه
$weighted = 0; foreach($artists as $a) if(!empty($a['has_weight'])) $weighted++;
$pct_artists = $total_artists ? round($weighted / $total_artists * 100) : 0;
$art_showing_from = $total_artists ? (($art_page - 1) * $art_per_page + 1) : 0;
$art_showing_to   = min($total_artists, $art_page * $art_per_page);
// کل وزن‌گذاری‌شده‌ها (نه فقط این صفحه) برای درصد درست
$all_weights_now = get_option(\ApexOmega\Core\ArtistManager::OPTION_WEIGHTS, []);
$weighted_all = is_array($all_weights_now) ? count($all_weights_now) : 0;
$pct_artists = $total_artists ? min(100, round($weighted_all / $total_artists * 100)) : 0;
$weighted = $weighted_all;
$rhythm = \ApexOmega\Core\ArtistManager::get_rhythm_settings();
$tiers = \ApexOmega\Core\TierManager::get_tiers();
$total_posts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish'");
?>
<div class="wrap apex-glass-wrap">
  <div class="apex-hero" style="background: linear-gradient(135deg,#7c3aed 0%,#f59e0b 100%); color:#fff; border:none;">
    <div>
      <h1 style="margin:0;font-size:26px;color:#fff;">🎤 هنرمندان و الگوی ریتم — پنل حرفه‌ای</h1>
      <p style="margin:6px 0 0;opacity:0.9;">وزن هر هنرمند = سرنوشت بازدیدش. اینجا 100% حرفه‌ای و تفکیک‌شده مدیریت می‌شود.</p>
    </div>
    <div class="apex-hero-stats" style="color:#fff;">
      <div style="background:rgba(255,255,255,0.15);"><span class="big" style="color:#fff;"><?php echo esc_html($total_artists); ?></span><small style="color:#fff;">هنرمند شناسایی‌شده</small></div>
      <div style="background:rgba(255,255,255,0.15);"><span class="big" style="color:#fff;"><?php echo esc_html($weighted); ?> / <?php echo esc_html($total_artists); ?></span><small style="color:#fff;">وزن‌گذاری شده (<?php echo $pct_artists; ?>٪)</small></div>
      <div style="background:rgba(255,255,255,0.15);"><span class="big" style="color:#fff;"><?php echo esc_html(number_format_i18n($total_posts)); ?></span><small style="color:#fff;">آهنگ کل</small></div>
    </div>
  </div>
<div class="apex-card" style="margin-top:14px;border-top:4px solid #ef4444;background:rgba(255,255,255,0.92);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
      <div>
        <h3 style="margin:0;">🔥 دستهٔ آهنگ‌های ترند</h3>
        <small style="color:#64748b;">آهنگ‌های داخل دستهٔ «ترند» بازهٔ اختصاصی می‌گیرند و با بقیهٔ آثار قاطی نمی‌شوند.</small>
      </div>
      <span class="apex-badge" style="background:linear-gradient(135deg,#ef4444,#f59e0b);color:#fff;">۵۰۰k تا ۲.۸M</span>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:10px;background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;padding:10px;">
      <div style="font-size:12px;color:#9a3412;line-height:1.8;">
        بازدید هر آهنگ ترند بین <strong>۵۰۰٬۰۰۰</strong> و <strong>۲٬۸۰۰٬۰۰۰</strong> تنظیم می‌شود، امتیاز هم با همان بازه هماهنگ می‌شود و کامنت‌ها لحن وایرال/نوستالژی می‌گیرند (همیشه با نام همان خواننده و آهنگ).
      </div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:10px;">
      <button type="button" id="apex-trend-sync" class="button button-apex" style="background:linear-gradient(135deg,#ef4444,#f59e0b);border-color:#ef4444;color:#fff;font-weight:800;">🔥 همگام‌سازی همهٔ آهنگ‌های ترند</button>
      <span id="apex-trend-result" style="font-weight:700;color:#9a3412;font-size:12px;"></span>
    </div>
    <div id="apex-trend-progress" style="display:none;margin-top:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;font-size:11px;font-weight:800;color:#1e293b;margin-bottom:6px;">
        <span id="apex-trend-progress-text">0 از 0</span><span id="apex-trend-progress-pct" style="background:#ef4444;color:#fff;padding:2px 8px;border-radius:999px;font-size:10px;">0%</span>
      </div>
      <div style="background:#e5e7eb;border-radius:999px;height:14px;overflow:hidden;box-shadow:inset 0 1px 3px rgba(0,0,0,0.08);">
        <div id="apex-trend-progress-bar" style="height:100%;width:0%;background:linear-gradient(90deg,#ef4444,#f59e0b);transition:width 0.5s cubic-bezier(0.2,0.8,0.2,1);"></div>
      </div>
      <small id="apex-trend-progress-detail" style="color:#64748b;font-size:11px;display:block;margin-top:6px;"></small>
    </div>
  </div>

<div class="apex-card" style="margin-top:14px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
      <h3 style="margin:0;">📊 پیشرفت وزن‌گذاری</h3>
      <span class="apex-badge" style="background:<?php echo $pct_artists>=80 ? '#059669' : ($pct_artists>=40 ? '#f59e0b' : '#ef4444'); ?>;color:#fff;"><?php echo $pct_artists; ?>٪ تکمیل</span>
    </div>
    <div style="background:#e5e7eb;border-radius:999px;height:14px;margin-top:10px;overflow:hidden;">
      <div style="height:100%;width:<?php echo $pct_artists; ?>%;background:linear-gradient(90deg,#7c3aed,#f59e0b);transition:width 0.6s;"></div>
    </div>
    <small style="color:#6b7280;"><?php echo (int)$weighted; ?> هنرمند وزن سفارشی دارد، <?php echo max(0, $total_artists-$weighted); ?> هنوز پیش‌فرض (۲۰) است (نیاز به بررسی). برای نتیجه 100٪، همه ابرستاره‌ها را 90+ کن.</small>
  </div>

  <div class="apex-card" style="border-top:4px solid #f59e0b;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
      <h3 style="margin:0;">🎤 توزیع بر اساس محبوبیت آرتیست</h3>
      <label style="background:#fef3c7;border:1px solid #f59e0b;border-radius:999px;padding:6px 14px;font-weight:800;cursor:pointer;">
        <input type="checkbox" id="apex-artist-aware" checked> فعال: آرتیست‌های پرطرفدار → دسته الماس
      </label>
    </div>
    <p style="color:#6b7280;margin:8px 0 0;">تاکسونومی شناسایی‌شده: <code><?php echo $artist_tax ? esc_html($artist_tax) : 'یافت نشد'; ?></code> — وزن 0–100: 90+=الماس، 75+=پرطرفدار، ... 0–15=تازه</p>
    <div style="margin-top:10px; display:flex; gap:10px; flex-wrap:wrap; align-items:center; background:#fffbeb; border:1px solid #fde68a; border-radius:10px; padding:10px;">
      <label style="font-weight:800;">تاکسونومی آرتیست:</label>
      <select id="apex-artist-taxonomy" style="min-width:220px;">
        <option value="__auto__" <?php selected($saved_tax,''); ?>>🔍 خودکار (تشخیص هوشمند)</option>
        <?php foreach ($available_taxes as $tax => $info): ?>
          <option value="<?php echo esc_attr($tax); ?>" <?php selected($saved_tax,$tax); ?>><?php echo esc_html($info['label'] . ' (' . $tax . ') — ' . $info['count'] . ' ترم' . ($info['public']?'':' — غیرعمومی')); ?></option>
        <?php endforeach; ?>
      </select>
      <button type="button" id="apex-taxonomy-save" class="button button-apex secondary">ذخیره تاکسونومی</button>
      <span id="apex-taxonomy-result" style="color:#065f46;font-weight:700;"></span>
    </div>
    <?php if ($artist_tax && !empty($artists)): ?>
      <?php
        // 2.3.13 — وضعیت واقعی ذخیره، بدون حدس: چند وزن ذخیره شده، آخرین ذخیره کِی و از چه مسیری.
        $__w_all = get_option(\ApexOmega\Core\ArtistManager::OPTION_WEIGHTS, []);
        $__w_n = is_array($__w_all) ? count($__w_all) : 0;
        $__last = get_option('apex_omega_last_weights_save', []);
      ?>
      <div style="margin-top:10px;display:flex;gap:14px;flex-wrap:wrap;align-items:center;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:8px 12px;font-size:12px;color:#065f46;">
        <span>💾 وزن‌های ذخیره‌شده در دیتابیس: <strong id="apex-weights-stored"><?php echo esc_html($__w_n); ?></strong></span>
        <?php if (!empty($__last['at'])): ?>
          <span>آخرین ذخیره: <strong><?php echo esc_html(date_i18n('Y-m-d H:i', (int)$__last['at'] + (int)(get_option('gmt_offset') * HOUR_IN_SECONDS))); ?></strong>
          — ارسال‌شده: <?php echo esc_html((int)($__last['sent'] ?? 0)); ?>، تأییدشده: <?php echo esc_html(max(0, (int)($__last['sent'] ?? 0) - (int)($__last['missing'] ?? 0))); ?>
          <?php if (!empty($__last['via'])): ?>(مسیر: <?php echo esc_html($__last['via']); ?>)<?php endif; ?></span>
        <?php else: ?>
          <span>هنوز ذخیره‌ای ثبت نشده است.</span>
        <?php endif; ?>
        <span style="color:#047857">اگر بعد از ذخیره این عدد زیاد نشد، ذخیره واقعاً انجام نشده — نه اینکه نمایش اشتباه باشد.</span>
      </div>
      <div id="apex-artist-toolbar" style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:10px;">
        <label style="display:flex;align-items:center;gap:6px;font-weight:700;font-size:12px;">
          🔎 جست‌وجوی هنرمند
          <input type="search" id="apex-artist-search" value="<?php echo esc_attr($art_search); ?>" placeholder="نام هنرمند…" style="min-width:180px;padding:6px 10px;border-radius:8px;border:1px solid #cbd5e1;">
        </label>
        <label style="display:flex;align-items:center;gap:6px;font-weight:700;font-size:12px;">
          مرتب‌سازی
          <select id="apex-artist-order" style="padding:6px 8px;border-radius:8px;border:1px solid #cbd5e1;">
            <option value="count:DESC" <?php selected($art_orderby.'-'.$art_order, 'count-DESC'); ?>>بیشترین آهنگ</option>
            <option value="count:ASC" <?php selected($art_orderby.'-'.$art_order, 'count-ASC'); ?>>کمترین آهنگ</option>
            <option value="name:ASC" <?php selected($art_orderby.'-'.$art_order, 'name-ASC'); ?>>نام (الفبا)</option>
            <option value="weight:DESC" <?php selected($art_orderby.'-'.$art_order, 'weight-DESC'); ?>>وزن (بیشتر→کمتر)</option>
            <option value="weight:ASC" <?php selected($art_orderby.'-'.$art_order, 'weight-ASC'); ?>>وزن (کمتر→بیشتر)</option>
          </select>
        </label>
        <label style="display:flex;align-items:center;gap:6px;font-weight:700;font-size:12px;">
          در هر صفحه
          <select id="apex-artist-perpage" style="padding:6px 8px;border-radius:8px;border:1px solid #cbd5e1;">
            <?php foreach ([25, 50, 100, 200] as $pp): ?>
              <option value="<?php echo $pp; ?>" <?php selected($art_per_page, $pp); ?>><?php echo $pp; ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <span style="margin-right:auto;color:#334155;font-size:12px;font-weight:700;">
          نمایش <strong id="apex-artist-range"><?php echo esc_html($art_showing_from . '–' . $art_showing_to); ?></strong>
          از <strong id="apex-artist-total"><?php echo esc_html((int)$total_artists); ?></strong> هنرمند
          — صفحهٔ <strong id="apex-artist-page-now"><?php echo esc_html($art_page); ?></strong> از <strong id="apex-artist-pages"><?php echo esc_html(max(1,$art_pages)); ?></strong>
        </span>
      </div>

      <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;">
        <button type="button" id="apex-artist-ai" class="button button-apex secondary">🤖 امتیازدهی AI — فقط همین صفحه</button>
        <button type="button" id="apex-artist-ir" class="button button-apex secondary">🌐 امتیاز از سایت ایرانی (همه)</button>
        <button type="button" id="apex-artist-save" class="button button-apex">💾 ذخیره وزن‌ها</button>
        <span style="margin-right:auto;color:#6b7280;font-size:12px;">وزن 0–100 — تغییرهای هر صفحه با «ذخیره» همان صفحه ذخیره می‌شود</span>
      </div>
      <div style="max-height:420px;overflow:auto;margin-top:10px;border:1px solid #e5e7eb;border-radius:10px;">
        <table class="apex-table" style="margin:0;">
          <thead><tr><th>آرتیست</th><th>تعداد</th><th>وزن</th><th>دسته</th><th>اسلایدر</th><th>تنوع</th></tr></thead>
          <tbody id="apex-artist-rows">
            <?php foreach ($artists as $a): ?>
              <tr data-tid="<?php echo esc_attr($a['term_id']); ?>"<?php echo empty($a['has_weight']) ? ' style="opacity:.62"' : ''; ?>>
                <td><strong><?php echo esc_html($a['name']); ?></strong> <small>(<?php echo esc_html($a['slug']); ?>)</small><?php if (empty($a['has_weight'])): ?> <small style="color:#b45309;font-weight:700">پیش‌فرض</small><?php endif; ?></td>
                <td><?php echo esc_html($a['count']); ?> <small style="color:#6b7280;">(<?php echo $total_posts? round($a['count']/$total_posts*100,1):0; ?>٪ کل)</small></td>
                <td><input type="number" class="apex-artist-weight" data-tid="<?php echo esc_attr($a['term_id']); ?>" value="<?php echo esc_attr($a['weight']); ?>" min="0" max="100" style="width:80px;text-align:center;font-weight:800;"></td>
                <td><span class="apex-badge" style="background:<?php echo esc_attr($tiers[array_search($a['tier_hint'], array_column($tiers,'id'))]['color'] ?? '#6b7280'); ?>;color:#fff;"><?php echo esc_html($tiers[array_search($a['tier_hint'], array_column($tiers,'id'))]['label'] ?? $a['tier_hint']); ?></span></td>
                <td><input type="range" class="apex-artist-slider" data-tid="<?php echo esc_attr($a['term_id']); ?>" min="0" max="100" value="<?php echo esc_attr($a['weight']); ?>" style="width:120px;accent-color:#f59e0b;"></td>
                <td><button type="button" class="button button-apex secondary apex-reseed-btn" data-tid="<?php echo esc_attr($a['term_id']); ?>" data-name="<?php echo esc_attr($a['name']); ?>" data-count="<?php echo esc_attr($a['count']); ?>" style="padding:2px 8px;font-size:11px;white-space:nowrap">🔀 تنوع‌دهی</button></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div id="apex-artist-pager" style="margin-top:10px;display:flex;justify-content:center;align-items:center;gap:6px;flex-wrap:wrap;">
        <button type="button" class="button apex-page-btn" data-page="1" <?php disabled($art_page <= 1); ?>>« اول</button>
        <button type="button" class="button apex-page-btn" data-page="<?php echo max(1, $art_page - 1); ?>" <?php disabled($art_page <= 1); ?>>‹ قبلی</button>
        <?php
          $win_from = max(1, $art_page - 2);
          $win_to   = min(max(1, $art_pages), $art_page + 2);
          for ($p = $win_from; $p <= $win_to; $p++):
        ?>
          <button type="button" class="button apex-page-btn<?php echo $p === $art_page ? ' button-primary' : ''; ?>" data-page="<?php echo $p; ?>" <?php echo $p === $art_page ? 'aria-current="page"' : ''; ?>><?php echo $p; ?></button>
        <?php endfor; ?>
        <button type="button" class="button apex-page-btn" data-page="<?php echo min(max(1, $art_pages), $art_page + 1); ?>" <?php disabled($art_page >= $art_pages); ?>>بعدی ›</button>
        <button type="button" class="button apex-page-btn" data-page="<?php echo max(1, $art_pages); ?>" <?php disabled($art_page >= $art_pages); ?>>آخر »</button>
        <span style="margin-right:8px;font-size:12px;color:#64748b;">پرش به صفحه:</span>
        <input type="number" id="apex-artist-goto" min="1" max="<?php echo max(1, $art_pages); ?>" value="<?php echo esc_attr($art_page); ?>" style="width:70px;text-align:center;">
      </div>
      <div id="apex-artist-result" style="margin-top:8px;"></div>

      <?php
        // 2.3.14 — برون‌بری/درون‌ریزی CSV هنرمندان
        $__imp_last = get_option('apex_omega_last_artist_import', []);
      ?>
      <div id="apex-csv-box" style="margin-top:14px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:14px;padding:14px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
          <h3 style="margin:0;font-size:15px;">📄 برون‌بری و درون‌ریزی CSV هنرمندان</h3>
          <span class="apex-badge" style="background:#1e293b;color:#fff">همهٔ <?php echo esc_html((int)$total_artists); ?> هنرمند</span>
        </div>
        <p style="margin:8px 0 0;font-size:12px;color:#475569;line-height:1.9;">
          فایل شامل ستون‌های <code>term_id, slug, count, weight, tier_hint, name, weight_source</code> است.
          فقط ستون <strong>weight</strong> را تغییر دهید (۰ تا ۱۰۰) و همان فایل را برگردانید —
          فقط ردیف‌هایی که عوض شده‌اند نوشته می‌شوند و بقیه دست‌نخورده می‌مانند.
          اگر وزن یک ردیف را خالی بگذارید، آن ردیف نادیده گرفته می‌شود.
        </p>

        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;align-items:center;">
          <button type="button" id="apex-csv-export" class="button button-primary">⬇️ دانلود CSV همهٔ هنرمندان</button>
          <label class="button" style="cursor:pointer;margin:0;">
            📤 انتخاب فایل CSV
            <input type="file" id="apex-csv-file" accept=".csv,text/csv" style="display:none;">
          </label>
          <span id="apex-csv-file-name" style="font-size:12px;color:#64748b;"></span>
          <button type="button" id="apex-csv-clear" class="button" style="display:none;">✖ پاک کردن</button>
        </div>

        <details style="margin-top:10px;">
          <summary style="cursor:pointer;font-size:12px;color:#334155;font-weight:700;">یا محتوای CSV را اینجا بچسبانید</summary>
          <textarea id="apex-csv-text" rows="5" placeholder="term_id,slug,count,weight,tier_hint,name,weight_source&#10;123,artist-slug,12,85,tier_2,نام هنرمند,custom" style="width:100%;margin-top:8px;padding:10px;border-radius:10px;border:1px solid #cbd5e1;font-family:ui-monospace,monospace;font-size:12px;direction:ltr;"></textarea>
        </details>

        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;align-items:center;">
          <button type="button" id="apex-csv-preview" class="button">🔍 پیش‌نمایش تغییرات</button>
          <button type="button" id="apex-csv-apply" class="button button-primary" disabled>✅ اعمال تغییرات</button>
          <span style="font-size:12px;color:#64748b;">مرحلهٔ اول هیچ چیزی را تغییر نمی‌دهد</span>
        </div>

        <div id="apex-csv-report" style="margin-top:10px;font-size:13px;"></div>

        <?php if (!empty($__imp_last['at'])): ?>
          <div style="margin-top:10px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:8px 12px;font-size:12px;color:#065f46;">
            آخرین درون‌ریزی: <strong><?php echo esc_html(date_i18n('Y-m-d H:i', (int)$__imp_last['at'] + (int)(get_option('gmt_offset') * HOUR_IN_SECONDS))); ?></strong>
            — بررسی‌شده: <?php echo esc_html((int)($__imp_last['scanned'] ?? 0)); ?>،
            تغییر: <?php echo esc_html((int)($__imp_last['changed'] ?? 0)); ?>،
            تأیید: <?php echo esc_html((int)($__imp_last['verified'] ?? 0)); ?>،
            بدون تغییر: <?php echo esc_html((int)($__imp_last['unchanged'] ?? 0)); ?>
          </div>
        <?php endif; ?>
      </div>
    <?php elseif ($artist_tax && $art_search !== ''): ?>
      <div class="apex-alert warning">هیچ هنرمندی با «<?php echo esc_html($art_search); ?>» پیدا نشد. <a href="<?php echo esc_url(admin_url('admin.php?page=apex-omega-artists')); ?>">پاک کردن جست‌وجو</a></div>
    <?php elseif ($artist_tax): ?>
      <div class="apex-alert warning">تاکسونومی <?php echo esc_html($artist_tax); ?> خالی است.</div>
    <?php else: ?>
      <div class="apex-alert warning">تاکسونومی آرتیست یافت نشد. از انتخابگر بالا دستی انتخاب کن یا این بخش را نادیده بگیر.</div>
    <?php endif; ?>
  </div>

  <?php if (isset($_GET['apex_weights_saved'])): $ws = (int)$_GET['apex_weights_saved']; $wt = (int)($_GET['apex_weights_total'] ?? 0); ?>
  <div class="apex-alert <?php echo $ws > 0 ? 'success' : 'error'; ?>" style="margin-top:12px;">
    <?php if ($ws > 0): ?>
      ✅ با روش پشتیبان ذخیره شد: <?php echo esc_html($ws); ?> وزن نوشته شد و تأیید شد (مجموع <?php echo esc_html($wt); ?> وزن در دیتابیس).
    <?php else: ?>
      ❌ ذخیرهٔ پشتیبان هم تأیید نشد — مقدارها در دیتابیس نرفتند. لطفاً این متن را بفرستید: <?php echo esc_html('saved=0 total=' . $wt); ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="apex-card" style="margin-top:14px; border-top:4px solid #7c3aed; background:#f5f3ff;">
    <div style="display:flex;justify-content:space-between;align-items:start;flex-wrap:wrap;gap:10px;">
      <div>
        <h3 style="margin:0;">🎛️ الگوی ریتم حرفه‌ای — اولویت با اسم خواننده</h3>
        <small style="color:#6b7280;">خواننده نوپا حتی با عنوان "بهت قول میدم" هرگز یک‌شبه ملیونی نمی‌شود.</small>
      </div>
      <span class="apex-badge" style="background:#7c3aed;color:#fff;">قابل کنترل کامل</span>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-top:12px;">
      <label>نسبت وزن خواننده (%):<br><input type="range" id="apex-rhythm-artist-ratio" min="50" max="95" step="5" value="<?php echo esc_attr((int)($rhythm['artist_ratio']*100)); ?>" style="width:100%;"> <strong id="apex-rhythm-artist-val"><?php echo (int)($rhythm['artist_ratio']*100); ?>%</strong> <small style="color:#6b7280;">عنوان: <span id="apex-rhythm-title-val"><?php echo (int)($rhythm['title_ratio']*100); ?>%</span></small></label>
      <label>آستانه نوپا:<br><input type="number" id="apex-rhythm-threshold" min="15" max="50" value="<?php echo esc_attr($rhythm['unknown_threshold']); ?>" style="width:100%;"> <small style="color:#6b7280;">خواننده با وزن کمتر از این = نوپا</small></label>
      <label>سقف نوپا (حتی با هیت):<br><input type="number" id="apex-rhythm-cap" min="30" max="65" value="<?php echo esc_attr($rhythm['unknown_cap']); ?>" style="width:100%;"> <small style="color:#6b7280;">وزن نهایی نوپا از این بیشتر نمی‌شود</small></label>
      <label style="display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #ddd;border-radius:10px;padding:10px;align-self:end;">
        <input type="checkbox" id="apex-rhythm-pair" <?php checked($rhythm['require_pair'], true); ?>> <span><strong>جفت خواننده+عنوان الزامی</strong><br><small>عنوان تکراری نوپا اعتبار ندارد</small></span>
      </label>
    </div>
    <div style="margin-top:10px; background:#fff; border:1px dashed #7c3aed; border-radius:10px; padding:10px; font-size:13px; color:#4c1d95;">
      <strong>مثال:</strong> محسن یگانه (96) + "بهت قول میدم" = <code>96×0.85 + 99×0.15 = 96.5 → الماس</code> | نوپا (18) + همین عنوان = <code>18×0.97 + 99×0.03 = 20.4 → تازه (سقف 45)</code>
    </div>
    <div style="margin-top:10px; display:flex; gap:8px; flex-wrap:wrap;">
      <button type="button" id="apex-rhythm-save" class="button button-apex" style="background:#7c3aed;border-color:#7c3aed;">💾 ذخیره الگوی ریتم</button>
      <span id="apex-rhythm-result" style="font-weight:700;"></span>
    </div>
  </div>
</div>

<!-- 🎛️ پاپ‌آپ تنوع‌دهی با بازه قابل تنظیم — glass iPhone -->
<div id="apex-reseed-modal" style="display:none;position:fixed;inset:0;z-index:99999;align-items:center;justify-content:center;padding:16px;">
  <div id="apex-reseed-backdrop" style="position:absolute;inset:0;background:rgba(15,23,42,0.45);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);"></div>
  <div style="position:relative;width:100%;max-width:560px;max-height:90vh;overflow:auto;background:rgba(255,255,255,0.96);backdrop-filter:blur(22px) saturate(180%);-webkit-backdrop-filter:blur(22px) saturate(180%);border:1px solid rgba(255,255,255,0.85);border-radius:22px;box-shadow:0 24px 64px rgba(15,23,42,0.18), 0 1px 0 rgba(255,255,255,0.9) inset;padding:0;animation:apexFade 0.2s ease;">
    <div style="padding:18px 20px 14px;border-bottom:1px solid rgba(15,23,42,0.06);display:flex;justify-content:space-between;align-items:center;gap:12px;position:sticky;top:0;background:rgba(255,255,255,0.96);border-radius:22px 22px 0 0;z-index:1;">
      <div>
        <h3 style="margin:0;font-size:16px;font-weight:900;color:#0f172a;display:flex;gap:8px;align-items:center;">🔀 تنوع‌دهی هنرمند <span style="background:linear-gradient(135deg,#7c3aed,#f59e0b);-webkit-background-clip:text;-webkit-text-fill-color:transparent;" id="apex-reseed-artist-name"></span></h3>
        <small id="apex-reseed-artist-meta" style="color:#64748b;font-size:11px;"></small>
      </div>
      <button type="button" id="apex-reseed-close" style="width:32px;height:32px;border-radius:999px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.8);cursor:pointer;font-size:16px;line-height:1;">✕</button>
    </div>
    <div style="padding:16px 20px;">
      <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:14px;padding:10px 12px;font-size:12px;color:#92400e;line-height:1.7;">
        <strong>هرگز کم نمی‌شود</strong> — بازه انتخابی فقط برای <strong>افزایش متنوع</strong> استفاده می‌شود. اگر آهنگی الان ۶۰۰k باشد و بازه ۱۰۰k-۳۰۰k انتخاب کنید، به‌جای کاهش، تا <strong>۳-۲۲٪ افزایش</strong> می‌گیرد. تنوع واقعی با هش ID هر آهنگ تضمین می‌شود.
      </div>
      <div style="margin-top:14px;">
        <label style="font-size:12px;font-weight:800;color:#1e293b;display:block;margin-bottom:6px;">بازه دلخواه بازدید (هر آهنگ عددی متفاوت در همین بازه می‌گیرد):</label>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <label class="apex-f" style="margin:0;"><span style="font-size:11px;font-weight:700;color:#475569;">کف بازه (حداقل)</span><input type="number" id="apex-reseed-min" min="1000" max="12000000" step="1000" placeholder="100000" style="width:100%;padding:10px 12px;border-radius:12px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.9);font-weight:700;"></label>
          <label class="apex-f" style="margin:0;"><span style="font-size:11px;font-weight:700;color:#475569;">سقف بازه (حداکثر)</span><input type="number" id="apex-reseed-max" min="1000" max="12000000" step="1000" placeholder="300000" style="width:100%;padding:10px 12px;border-radius:12px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.9);font-weight:700;"></label>
        </div>
        <small style="color:#64748b;font-size:11px;display:block;margin-top:6px;">مثال: ۱۰۰,۰۰۰ تا ۳۰۰,۰۰۰ → هر آهنگ عددی یکتا بین این دو می‌گیرد + هرگز کم نمی‌شود.</small>
      </div>
      <div style="margin-top:12px;">
        <span style="font-size:11px;font-weight:800;color:#334155;">پیشنهادهای سریع:</span>
        <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
          <button type="button" class="apex-range-preset" data-min="10000" data-max="30000" style="padding:6px 10px;border-radius:999px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.85);font-size:11px;font-weight:700;cursor:pointer;">10k – 30k</button>
          <button type="button" class="apex-range-preset" data-min="30000" data-max="80000" style="padding:6px 10px;border-radius:999px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.85);font-size:11px;font-weight:700;cursor:pointer;">30k – 80k</button>
          <button type="button" class="apex-range-preset" data-min="80000" data-max="200000" style="padding:6px 10px;border-radius:999px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.85);font-size:11px;font-weight:700;cursor:pointer;">80k – 200k</button>
          <button type="button" class="apex-range-preset" data-min="100000" data-max="300000" style="padding:6px 10px;border-radius:999px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.85);font-size:11px;font-weight:700;cursor:pointer;">100k – 300k ⭐</button>
          <button type="button" class="apex-range-preset" data-min="200000" data-max="500000" style="padding:6px 10px;border-radius:999px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.85);font-size:11px;font-weight:700;cursor:pointer;">200k – 500k</button>
          <button type="button" class="apex-range-preset" data-min="500000" data-max="900000" style="padding:6px 10px;border-radius:999px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.85);font-size:11px;font-weight:700;cursor:pointer;">500k – 900k</button>
          <button type="button" class="apex-range-preset" data-min="900000" data-max="2000000" style="padding:6px 10px;border-radius:999px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.85);font-size:11px;font-weight:700;cursor:pointer;">0.9M – 2M</button>
          <button type="button" class="apex-range-preset" data-min="1000000" data-max="5000000" style="padding:6px 10px;border-radius:999px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.85);font-size:11px;font-weight:700;cursor:pointer;">1M – 5M</button>
          <button type="button" class="apex-range-preset" data-min="500000" data-max="2800000" style="padding:6px 10px;border-radius:999px;border:1px solid #ef4444;background:#fef2f2;font-size:11px;font-weight:800;cursor:pointer;">🔥 ترند 500k – 2.8M</button>
          <button type="button" class="apex-range-preset" data-min="8000000" data-max="12000000" style="padding:6px 10px;border-radius:999px;border:1px solid #f59e0b;background:#fffbeb;font-size:11px;font-weight:800;cursor:pointer;">💎 8M – 12M پرمیوم</button>
          <button type="button" class="apex-range-preset" data-min="" data-max="" data-auto="1" style="padding:6px 10px;border-radius:999px;border:1px dashed #7c3aed;background:#f5f3ff;font-size:11px;font-weight:800;cursor:pointer;">🤖 خودکار هوشمند</button>
        </div>
      </div>
      <div id="apex-reseed-preview" style="margin-top:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;font-size:11px;color:#475569;line-height:1.7;display:none;"></div>
      <div id="apex-reseed-progress" style="display:none;margin-top:12px;background:rgba(255,255,255,0.9);border:1px solid rgba(124,58,237,0.12);border-radius:14px;padding:12px;">
        <div style="display:flex;justify-content:space-between;align-items:center;font-size:11px;font-weight:800;color:#1e293b;margin-bottom:8px;">
          <span id="apex-reseed-progress-text">0 از 0</span><span id="apex-reseed-progress-pct" style="background:#7c3aed;color:#fff;padding:2px 8px;border-radius:999px;font-size:10px;">0%</span>
        </div>
        <div style="background:#e5e7eb;border-radius:999px;height:14px;overflow:hidden;box-shadow:inset 0 1px 3px rgba(0,0,0,0.08);">
          <div id="apex-reseed-progress-bar" style="height:100%;width:0%;background:linear-gradient(90deg,#7c3aed,#f59e0b);transition:width 0.5s cubic-bezier(0.2,0.8,0.2,1);"></div>
        </div>
        <small id="apex-reseed-progress-detail" style="color:#64748b;font-size:11px;display:block;margin-top:8px;line-height:1.6;"></small>
      </div>
    </div>
    <div style="padding:12px 20px 18px;display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;border-top:1px solid rgba(15,23,42,0.06);background:rgba(248,250,252,0.7);border-radius:0 0 22px 22px;">
      <button type="button" id="apex-reseed-cancel" style="padding:10px 16px;border-radius:12px;border:1px solid rgba(15,23,42,0.08);background:rgba(255,255,255,0.9);font-weight:700;cursor:pointer;">لغو</button>
      <button type="button" id="apex-reseed-apply" style="padding:10px 18px;border-radius:12px;border:1px solid rgba(124,58,237,0.2);background:linear-gradient(180deg,#7c3aed,#6d28d9);color:#fff;font-weight:800;cursor:pointer;box-shadow:0 8px 18px rgba(124,58,237,0.22);">✅ اعمال تنوع</button>
    </div>
  </div>
</div>

<script>
(function(){
  function getNonce(){ return (window.ApexOmega&&ApexOmega.nonce) || document.querySelector('input[name=\"_wpnonce\"]')?.value || document.querySelector('#_wpnonce')?.value || ''; }
  function getAjax(){ return (window.ApexOmega&&ApexOmega.ajax_url) || '/wp-admin/admin-ajax.php'; }
  function apexPost(action, extra){
    var fd=new FormData(); fd.append('action',action); fd.append('_ajax_nonce',getNonce());
    for(var k in extra){ if(extra.hasOwnProperty(k)) fd.append(k, extra[k]); }
    return fetch(getAjax(),{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){ return r.text().then(function(txt){ try{ return JSON.parse(txt); }catch(e){ var clean=txt.replace(/<[^>]*>/g,' ').trim().slice(0,300); throw new Error('پاسخ غیرمنتظره: '+clean); } }); });
  }
  function qs(id){ return document.getElementById(id); }
  function bindOnce(id, handler){ var el=qs(id); if(!el || el.dataset.vanilla) return; el.dataset.vanilla='1'; el.addEventListener('click', function(e){ e.preventDefault(); e.stopImmediatePropagation(); handler(el,e); }); }
  function run(){
    bindOnce('apex-taxonomy-save', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='ذخیره…';
      var tax=qs('apex-artist-taxonomy')?.value||''; var resEl=qs('apex-taxonomy-result');
      apexPost('apex_save_artist_taxonomy',{taxonomy:tax}).then(function(j){
        if(j.success){ if(resEl) resEl.textContent='✅ '+j.data.message+' — '+j.data.taxonomy; resEl.style.color='#065f46'; setTimeout(()=>location.reload(),700); }
        else if(resEl){resEl.textContent='❌ '+j.data.message; resEl.style.color='#991b1b';}
      }).catch(e=>{ if(resEl) resEl.textContent='❌ '+e;}).finally(()=>{ btn.disabled=false; btn.textContent=o;});
    });
    // ——— 2.3.14: برون‌بری / درون‌ریزی CSV ———
    (function(){
      var btnExp = qs('apex-csv-export'), fileEl = qs('apex-csv-file'), txt = qs('apex-csv-text');
      var btnPrev = qs('apex-csv-preview'), btnApply = qs('apex-csv-apply');
      var rep = qs('apex-csv-report'), nameEl = qs('apex-csv-file-name'), btnClear = qs('apex-csv-clear');
      if (!btnExp || !btnPrev || !btnApply || !rep) return;
      var csvData = '';

      btnExp.addEventListener('click', function(){
        btnExp.disabled = true; var old = btnExp.textContent; btnExp.textContent = 'در حال ساخت…';
        var fd = new FormData(); fd.append('action','apex_export_artist_csv'); fd.append('_ajax_nonce', getNonce());
        fetch(getAjax(), {method:'POST', body:fd, credentials:'same-origin'})
          .then(function(r){ return r.json(); })
          .then(function(j){
            if (!j.success) throw new Error((j.data && j.data.message) || 'خطا');
            var csv = j.data.csv || '';
            var blob = new Blob(['\ufeff' + csv.replace(/^\ufeff/,'')], {type:'text/csv;charset=utf-8'});
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'apex-artists-' + new Date().toISOString().slice(0,10) + '.csv';
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function(){ URL.revokeObjectURL(a.href); }, 4000);
            rep.innerHTML = '<div class="apex-alert success">✅ فایل دانلود شد (' + (csv.split('\n').length - 1) + ' ردیف). ستون weight را ویرایش کنید و دوباره بارگذاری کنید.</div>';
          })
          .catch(function(e){ rep.innerHTML = '<div class="apex-alert error">❌ ' + e.message + '</div>'; })
          .finally(function(){ btnExp.disabled = false; btnExp.textContent = old; });
      });

      if (fileEl) fileEl.addEventListener('change', function(){
        var f = this.files && this.files[0]; if (!f) return;
        var fr = new FileReader();
        fr.onload = function(){
          csvData = String(fr.result || '');
          if (txt) txt.value = '';
          if (nameEl) nameEl.textContent = f.name + ' (' + Math.round(f.size/1024) + ' KB)';
          if (btnClear) btnClear.style.display = 'inline-block';
          btnApply.disabled = true;
          rep.innerHTML = '<div class="apex-alert warning">فایل خوانده شد — «پیش‌نمایش تغییرات» را بزنید.</div>';
        };
        fr.readAsText(f, 'utf-8');
      });

      if (btnClear) btnClear.addEventListener('click', function(){
        csvData = ''; if (fileEl) fileEl.value = ''; if (txt) txt.value = '';
        if (nameEl) nameEl.textContent = ''; this.style.display = 'none';
        btnApply.disabled = true; rep.innerHTML = '';
      });

      function currentCsv(){
        if (csvData) return csvData;
        return txt ? (txt.value || '') : '';
      }

      function renderReport(d, applied){
        var h = '<div class="apex-alert ' + (applied ? 'success' : 'info') + '">' + (applied ? '✅ ' : '🔍 ') + (d.message || '') + '</div>';
        h += '<div style="display:flex;gap:16px;flex-wrap:wrap;font-size:12px;margin:6px 0;color:#334155">'
           + '<span>بررسی‌شده: <strong>' + (d.scanned||0) + '</strong></span>'
           + '<span>تغییر: <strong style="color:#b45309">' + (d.changed||0) + '</strong></span>'
           + '<span>بدون تغییر: <strong style="color:#059669">' + (d.unchanged||0) + '</strong></span>'
           + '<span>نادیده: <strong style="color:#dc2626">' + (d.skipped||0) + '</strong></span>'
           + (d.total_stored !== undefined ? '<span>کل وزن‌های ذخیره‌شده: <strong>' + d.total_stored + '</strong></span>' : '')
           + '</div>';
        if ((d.preview || []).length) {
          h += '<div style="max-height:260px;overflow:auto;border:1px solid #e2e8f0;border-radius:10px;margin-top:6px;">'
             + '<table class="apex-table" style="margin:0;font-size:12px"><thead><tr><th>term_id</th><th>هنرمند</th><th>قبل</th><th>بعد</th></tr></thead><tbody>';
          d.preview.forEach(function(p){
            h += '<tr><td>' + p.term_id + '</td><td>' + (p.name || p.slug || '') + '</td>'
               + '<td>' + (p.old === null ? '<em>پیش‌فرض</em>' : p.old) + '</td>'
               + '<td><strong style="color:#b45309">' + p.new + '</strong></td></tr>';
          });
          h += '</tbody></table></div>';
          if ((d.changed||0) > d.preview.length) h += '<small style="color:#64748b">… و ' + ((d.changed||0) - d.preview.length) + ' تغییر دیگر (فقط ۵۰ مورد اول نمایش داده می‌شود)</small>';
        }
        if ((d.bad_rows || []).length) {
          h += '<details style="margin-top:8px;"><summary style="cursor:pointer;color:#991b1b;font-size:12px;font-weight:700;">' + d.bad_rows.length + ' ردیف نادیده گرفته شد (کلیک کنید)</summary><ul style="font-size:12px;color:#991b1b;margin:6px 0 0 16px;">';
          d.bad_rows.forEach(function(b){ h += '<li>خط ' + b.line + ': ' + b.why + ' — term_id=' + (b.term_id||'-') + ' slug=' + (b.slug||'-') + '</li>'; });
          h += '</ul></details>';
        }
        rep.innerHTML = h;
      }

      function run(dry){
        var csv = currentCsv();
        if (!csv.trim()) { rep.innerHTML = '<div class="apex-alert error">اول فایل را انتخاب کنید یا متن CSV را بچسبانید.</div>'; return; }
        var btn = dry ? btnPrev : btnApply;
        var old = btn.textContent; btn.disabled = true; btn.textContent = dry ? 'در حال بررسی…' : 'در حال اعمال…';
        var fd = new FormData();
        fd.append('action', 'apex_import_artist_csv');
        fd.append('_ajax_nonce', getNonce());
        fd.append('csv', csv);
        if (dry) fd.append('dry_run', '1');
        fetch(getAjax(), {method:'POST', body:fd, credentials:'same-origin'})
          .then(function(r){ return r.text().then(function(t){ var j=null; try{ j=JSON.parse(t); }catch(e){ throw new Error('پاسخ غیرمنتظره: ' + t.replace(/<[^>]*>/g,' ').trim().slice(0,120)); } return j; }); })
          .then(function(j){
            var d = j.data || {};
            if (j.success) {
              renderReport(d, !dry);
              if (dry) { btnApply.disabled = (d.changed||0) === 0; }
              else {
                btnApply.disabled = true; csvData = ''; if (fileEl) fileEl.value=''; if (txt) txt.value='';
                if (nameEl) nameEl.textContent = ''; if (btnClear) btnClear.style.display='none';
                // شمارندهٔ بالای صفحه و برچسب‌های «پیش‌فرض» را با یک رفرش سبک به‌روز کن
                setTimeout(function(){ location.reload(); }, 1600);
              }
            } else {
              renderReport(d, !dry);
              btnApply.disabled = true;
            }
          })
          .catch(function(e){ rep.innerHTML = '<div class="apex-alert error">❌ ' + e.message + '</div>'; })
          .finally(function(){ btn.disabled = false; btn.textContent = old; });
      }

      btnPrev.addEventListener('click', function(){ run(true); });
      btnApply.addEventListener('click', function(){ run(false); });
    })();

    bindOnce('apex-artist-save', function(btn){
      var weights={};
      // وزن‌های صفحه‌های قبلی که هنوز ذخیره نشده‌اند
      Object.keys(_apDirty).forEach(function(tid){ weights[tid]=_apDirty[tid]; });
      document.querySelectorAll('.apex-artist-weight').forEach(function(el){ weights[el.dataset.tid]=el.value; });
      btn.textContent='ذخیره…'; var resEl=qs('apex-artist-result');
      var fd=new FormData(); fd.append('action','apex_save_artist_weights'); fd.append('_ajax_nonce',getNonce());
      for(var tid in weights) fd.append('weights['+tid+']', weights[tid]);
      // 2.3.13: اگر AJAX خطا داد یا جواب JSON نبود، همان داده‌ها را با POST معمولی می‌فرستیم
      function fallback(){
        var f=document.createElement('form'); f.method='post'; f.style.display='none';
        f.action=location.pathname + '?page=apex-omega-artists';
        function add(n,v){ var i=document.createElement('input'); i.type='hidden'; i.name=n; i.value=v; f.appendChild(i); }
        add('apex_weights_post','1');
        add('_wpnonce_weights', <?php echo wp_json_encode(wp_create_nonce('apex_weights_post')); ?>);
        add('weights', JSON.stringify(weights));
        add('apex_return_page','apex-omega-artists');
        document.body.appendChild(f); f.submit();
      }
      fetch(getAjax(),{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){
        return r.text().then(function(t){
          var j=null; try { j=JSON.parse(t); } catch(e){}
          if(!j){ throw new Error('پاسخ غیرمنتظره از admin-ajax: '+t.replace(/<[^>]*>/g,' ').trim().slice(0,120)); }
          return j;
        });
      }).then(function(j){
        if(j.success){
          _apDirty={};
          if(resEl) resEl.innerHTML='<div class=\"apex-alert success\">✅ ذخیره و <strong>تأیید شد</strong>: '+j.data.count+' وزن ارسال شد، '+j.data.total_stored+' وزن در دیتابیس است. بعد از رفرش هم باقی می‌ماند.</div>';
          document.querySelectorAll('.apex-artist-weight').forEach(function(el){ var tr=el.closest('tr'); if(tr) tr.style.opacity='1'; });
        } else {
          var msg = (j.data && j.data.message) || 'خطا';
          if(resEl) resEl.innerHTML='<div class=\"apex-alert error\">❌ '+msg+'<br><small>در حال تلاش با روش پشتیبان…</small></div>';
          setTimeout(fallback, 600);
        }
      }).catch(function(e){
        if(resEl) resEl.innerHTML='<div class=\"apex-alert error\">⚠️ AJAX پاسخ نداد ('+String(e.message||e).slice(0,120)+')<br><small>در حال ذخیره با روش پشتیبان…</small></div>';
        setTimeout(fallback, 600);
      }).finally(()=>btn.textContent='💾 ذخیره وزن‌ها');
    });
    // ——— 2.3.12: صفحه‌بندی + جست‌وجو + مرتب‌سازی (بدون رفرش) ———
    var _apState = { page: <?php echo (int) $art_page; ?>, per_page: <?php echo (int) $art_per_page; ?>, search: <?php echo wp_json_encode($art_search); ?>, orderby: <?php echo wp_json_encode($art_orderby); ?>, order: <?php echo wp_json_encode($art_order); ?> };
    var _apDirty = {};   // وزن‌های تغییرکرده که هنوز ذخیره نشده‌اند (بین صفحه‌ها حفظ می‌شود)
    function apMarkDirty(tid, val){ _apDirty[tid] = val; }
    function apApplyDirty(){
      document.querySelectorAll('.apex-artist-weight, .apex-artist-slider').forEach(function(el){
        if (_apDirty[el.dataset.tid] !== undefined) el.value = _apDirty[el.dataset.tid];
      });
    }
    function apLoad(page){
      var tbody = qs('apex-artist-rows'); if(!tbody) return;
      var resEl = qs('apex-artist-result');
      tbody.style.opacity='0.4';
      apexPost('apex_artist_page', { page: page, per_page: _apState.per_page, search: _apState.search, orderby: _apState.orderby, order: _apState.order }).then(function(j){
        if(!j.success){ if(resEl) resEl.innerHTML='<div class="apex-alert error">'+(j.data&&j.data.message||'خطا')+'</div>'; return; }
        var d = j.data;
        tbody.innerHTML = d.html || '<tr><td colspan="6" style="text-align:center;color:#64748b">هنرمندی نیست</td></tr>';
        _apState.page = d.page;
        qs('apex-artist-range').textContent = d.first_on_page ? (d.first_on_page + '–' + d.last_on_page) : '0';
        qs('apex-artist-total').textContent = d.total;
        qs('apex-artist-page-now').textContent = d.page;
        qs('apex-artist-pages').textContent = Math.max(1, d.pages);
        var pg = qs('apex-artist-goto'); if(pg){ pg.value = d.page; pg.max = Math.max(1, d.pages); }
        document.querySelectorAll('.apex-page-btn').forEach(function(b){ b.classList.remove('button-primary'); b.removeAttribute('aria-current'); });
        document.querySelectorAll('.apex-page-btn').forEach(function(b){
          var p = parseInt(b.dataset.page);
          b.disabled = (b.textContent.indexOf('اول')>=0 || b.textContent.indexOf('قبلی')>=0) ? d.page<=1
                     : ((b.textContent.indexOf('بعدی')>=0 || b.textContent.indexOf('آخر')>=0) ? d.page>=d.pages : false);
          if (p === d.page) { b.classList.add('button-primary'); b.setAttribute('aria-current','page'); }
        });
        apApplyDirty();
        var url = new URL(location.href);
        url.searchParams.set('ap', d.page);
        url.searchParams.set('pp', _apState.per_page);
        if (_apState.search) url.searchParams.set('aq', _apState.search); else url.searchParams.delete('aq');
        url.searchParams.set('ob', _apState.orderby); url.searchParams.set('od', _apState.order);
        history.replaceState(null, '', url.toString());
        var top = document.getElementById('apex-artist-toolbar');
        if (top) top.scrollIntoView({behavior:'smooth', block:'center'});
      }).catch(function(e){
        if(resEl) resEl.innerHTML='<div class="apex-alert error">❌ '+e+'</div>';
      }).finally(function(){ tbody.style.opacity='1'; });
    }
    document.querySelectorAll('.apex-page-btn').forEach(function(b){
      b.addEventListener('click', function(){ if(b.disabled) return; apLoad(parseInt(b.dataset.page)||1); });
    });
    var gotoEl = qs('apex-artist-goto');
    if (gotoEl) gotoEl.addEventListener('keydown', function(e){ if(e.key==='Enter'){ e.preventDefault(); apLoad(Math.max(1, parseInt(this.value)||1)); } });
    var searchEl = qs('apex-artist-search');
    if (searchEl) { var _st=null; searchEl.addEventListener('input', function(){ clearTimeout(_st); var v=this.value; _st=setTimeout(function(){ _apState.search=v; apLoad(1); }, 450); }); }
    var orderEl = qs('apex-artist-order');
    if (orderEl) orderEl.addEventListener('change', function(){ var p=this.value.split(':'); _apState.orderby=p[0]; _apState.order=p[1]; apLoad(1); });
    var ppEl = qs('apex-artist-perpage');
    if (ppEl) ppEl.addEventListener('change', function(){ _apState.per_page=parseInt(this.value)||50; apLoad(1); });
    // تغییر وزن‌ها را برای حفظ بین صفحه‌ها ثبت کن (و روی اسلایدر/عدد همگام کن)
    document.addEventListener('input', function(e){
      var el = e.target;
      if (!el.classList || (!el.classList.contains('apex-artist-weight') && !el.classList.contains('apex-artist-slider'))) return;
      apMarkDirty(el.dataset.tid, el.value);
      var pair = el.classList.contains('apex-artist-weight') ? '.apex-artist-slider' : '.apex-artist-weight';
      var other = document.querySelector(pair + '[data-tid="' + el.dataset.tid + '"]');
      if (other) other.value = el.value;
    });

    bindOnce('apex-artist-ai', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='AI در حال امتیازدهی…'; var resEl=qs('apex-artist-result');
      var ids=[]; document.querySelectorAll('.apex-artist-weight').forEach(function(el){ ids.push(el.dataset.tid); });
      if(!ids.length){ if(resEl) resEl.innerHTML='<div class="apex-alert error">هنرمندی در این صفحه نیست</div>'; btn.disabled=false; btn.textContent=o; return; }
      apexPost('apex_auto_artist_ai_ids',{term_ids:ids.join(',')}).then(function(j){
        if(j.success){ Object.keys(j.data.weights||{}).forEach(function(tid){ var w=j.data.weights[tid]; var inp=document.querySelector('.apex-artist-weight[data-tid=\"'+tid+'\"]'); if(inp) inp.value=w; var sl=document.querySelector('.apex-artist-slider[data-tid=\"'+tid+'\"]'); if(sl) sl.value=w; }); if(resEl) resEl.innerHTML='<div class=\"apex-alert success\">✅ AI امتیاز داد: '+(Object.keys(j.data.weights||{}).length)+' آرتیست</div>';}
        else if(resEl) resEl.innerHTML='<div class=\"apex-alert error\">'+(j.data.message||'خطا')+'</div>';
      }).catch(e=>{ if(resEl) resEl.innerHTML='<div class=\"apex-alert error\">❌ '+e+'</div>';}).finally(()=>{btn.disabled=false; btn.textContent=o;});
    });
    bindOnce('apex-artist-ir', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='در حال خواندن از سایت ایرانی…'; var resEl=qs('apex-artist-result');
      apexPost('apex_auto_artist_ir',{}).then(function(j){
        if(j.success){ Object.keys(j.data.weights||{}).forEach(function(tid){ var w=j.data.weights[tid]; var inp=document.querySelector('.apex-artist-weight[data-tid=\"'+tid+'\"]'); if(inp) inp.value=w; var sl=document.querySelector('.apex-artist-slider[data-tid=\"'+tid+'\"]'); if(sl) sl.value=w; }); if(resEl) resEl.innerHTML='<div class=\"apex-alert success\">🌐 از سایت ایرانی امتیاز گرفته شد: '+(Object.keys(j.data.weights||{}).length)+'</div>';}
        else if(resEl) resEl.innerHTML='<div class=\"apex-alert error\">'+(j.data.message||'خطا')+'</div>';
      }).catch(e=>{ if(resEl) resEl.innerHTML='<div class=\"apex-alert error\">❌ '+e+'</div>';}).finally(()=>{btn.disabled=false; btn.textContent=o;});
    });
    bindOnce('apex-rhythm-save', function(btn){
      btn.disabled=true; var o=btn.textContent; btn.textContent='ذخیره…';
      var ar=(parseInt(qs('apex-rhythm-artist-ratio')?.value)||85)/100, th=parseInt(qs('apex-rhythm-threshold')?.value)||30, cap=parseInt(qs('apex-rhythm-cap')?.value)||45, pair=qs('apex-rhythm-pair')?.checked?1:0;
      var resEl=qs('apex-rhythm-result'); if(resEl) resEl.textContent='در حال ذخیره…';
      apexPost('apex_save_rhythm',{artist_ratio:ar,unknown_threshold:th,unknown_cap:cap,require_pair:pair}).then(function(j){
        if(j.success){ if(resEl) resEl.textContent='✅ '+j.data.message; resEl.style.color='#065f46';}
        else if(resEl){resEl.textContent='❌ '+(j.data.message||'خطا'); resEl.style.color='#991b1b';}
      }).catch(function(err){ if(resEl) resEl.textContent='❌ '+err; }).finally(function(){ btn.disabled=false; btn.textContent='💾 ذخیره الگوی ریتم';});
    });
    var ratio=qs('apex-rhythm-artist-ratio'); if(ratio && !ratio.dataset.vanilla){ ratio.dataset.vanilla='1'; ratio.addEventListener('input', function(){ var v=parseInt(this.value||85); var a=qs('apex-rhythm-artist-val'); if(a) a.textContent=v+'%'; var t=qs('apex-rhythm-title-val'); if(t) t.textContent=(100-v)+'%';});}
    // ——— تنوع‌دهی پاپ‌آپ با بازه قابل تنظیم ———
    var _reseedTid=null,_reseedBtn=null;
    function formatNum(n){ if(!n) return '-'; return Number(n).toLocaleString('fa-IR'); }
    function openReseedModal(tid,name,count){
      _reseedTid=tid;
      var modal=qs('apex-reseed-modal'); if(!modal) return;
      qs('apex-reseed-artist-name').textContent=name||('ID '+tid);
      qs('apex-reseed-artist-meta').textContent=(count? count+' آهنگ • ':'')+'بازه مورد نظر را انتخاب کن (هرگز کم نمی‌شود)';
      var minEl=qs('apex-reseed-min'), maxEl=qs('apex-reseed-max');
      if(!minEl.value) minEl.value='100000';
      if(!maxEl.value) maxEl.value='300000';
      updateReseedPreview();
      modal.style.display='flex';
      document.body.style.overflow='hidden';
    }
    function closeReseedModal(){
      var modal=qs('apex-reseed-modal'); if(modal) modal.style.display='none';
      document.body.style.overflow='';
      _reseedTid=null; _reseedBtn=null;
    }
    function updateReseedPreview(){
      var minEl=qs('apex-reseed-min'), maxEl=qs('apex-reseed-max'), box=qs('apex-reseed-preview');
      if(!minEl||!maxEl||!box) return;
      var mn=parseInt(minEl.value||0), mx=parseInt(maxEl.value||0);
      if(!mn && !mx){ box.style.display='none'; return; }
      if(mn && mx && mn>mx){ box.innerHTML='<span style="color:#dc2626;">⚠️ کف بازه از سقف بیشتر است — جابجا می‌شود</span>'; box.style.display='block'; return; }
      var range = mn && mx ? formatNum(mn)+' تا '+formatNum(mx) : (mn? 'از '+formatNum(mn): 'تا '+formatNum(mx));
      box.innerHTML='📊 پیش‌نمایش: هر آهنگ عددی یکتا در بازه <strong>'+range+'</strong> می‌گیرد. تفاوت 100k-300k حدود <strong>200,000</strong> تنوع ایجاد می‌کند (نه 100). همه افزایشی.';
      box.style.display='block';
    }
    document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeReseedModal(); });
    document.querySelectorAll('.apex-range-preset').forEach(function(b){
      b.addEventListener('click', function(){
        var mn=this.getAttribute('data-min'), mx=this.getAttribute('data-max'), auto=this.getAttribute('data-auto');
        var minEl=qs('apex-reseed-min'), maxEl=qs('apex-reseed-max');
        if(auto){ minEl.value=''; maxEl.value=''; }
        else { minEl.value=mn; maxEl.value=mx; }
        updateReseedPreview();
        document.querySelectorAll('.apex-range-preset').forEach(function(x){ x.style.outline=''; x.style.boxShadow=''; });
        this.style.outline='2px solid #7c3aed'; this.style.boxShadow='0 0 0 4px rgba(124,58,237,0.12)';
      });
    });
    var _minEl=document.getElementById('apex-reseed-min'), _maxEl=document.getElementById('apex-reseed-max');
    if(_minEl) _minEl.addEventListener('input', updateReseedPreview);
    if(_maxEl) _maxEl.addEventListener('input', updateReseedPreview);
    var _back=qs('apex-reseed-backdrop'), _close=qs('apex-reseed-close'), _cancel=qs('apex-reseed-cancel');
    if(_back) _back.addEventListener('click', closeReseedModal);
    if(_close) _close.addEventListener('click', closeReseedModal);
    if(_cancel) _cancel.addEventListener('click', closeReseedModal);
    var _apply=qs('apex-reseed-apply');
    if(_apply) _apply.addEventListener('click', function(){
      if(!_reseedTid) return;
      var mn=parseInt(qs('apex-reseed-min').value||0), mx=parseInt(qs('apex-reseed-max').value||0);
      if(mn && mx && mn>mx){ alert('کف بازه نباید از سقف بیشتر باشد'); return; }
      var payload={term_id:_reseedTid, taxonomy: qs('apex-artist-taxonomy')?.value||'', chunk_size: 15};
      if(mn) payload.range_min=mn;
      if(mx) payload.range_max=mx;
      var progressBox=qs('apex-reseed-progress'), bar=qs('apex-reseed-progress-bar'), txt=qs('apex-reseed-progress-text'), pctEl=qs('apex-reseed-progress-pct'), detail=qs('apex-reseed-progress-detail');
      var origBtn=document.querySelector('.apex-reseed-btn[data-tid="'+_reseedTid+'"]');
      _apply.disabled=true; _apply.textContent='در حال شروع…';
      if(progressBox) progressBox.style.display='block';
      if(bar) bar.style.width='0%';
      if(txt) txt.textContent='در حال آماده‌سازی...';
      if(pctEl) pctEl.textContent='0%';
      if(detail) detail.textContent='';
      apexPost('apex_start_reseed_job', payload).then(function(j){
        if(!j.success) throw new Error(j.data.message||'خطا در شروع کار');
        var exec=j.data.execution_id, total=j.data.total, chunk=j.data.chunk_size||15;
        if(txt) txt.textContent='0 از '+total+' آهنگ';
        if(pctEl) pctEl.textContent='0%';
        if(detail) detail.textContent='کار '+exec.slice(0,8)+' — '+total+' آهنگ در صف (تقسیم‌بندی برای جلوگیری از 503)';
        function processNext(){
          return apexPost('apex_process_reseed_chunk', {execution_id: exec, chunk_size: chunk}).then(function(r){
            if(!r.success) throw new Error(r.data.message||'خطا در پردازش');
            var d=r.data;
            var processed=d.processed||0, tot=d.total||total, percent=d.percent||0, remaining=d.remaining||0;
            if(bar) bar.style.width=percent+'%';
            if(txt) txt.textContent=processed+' از '+tot+' آهنگ';
            if(pctEl) pctEl.textContent=percent+'%';
            if(detail) detail.textContent='✅ '+processed+' اعمال شد — '+(d.applied_comments_in_chunk||0)+' کامنت این بسته — باقی: '+remaining+' — کل کامنت: '+(d.total_applied_comments||0);
            if(d.status==='done'){
              _apply.disabled=false; _apply.textContent='✅ اعمال تنوع';
              if(origBtn){ origBtn.disabled=false; }
              setTimeout(function(){ alert('✅ تنوع‌دهی تمام شد: '+processed+' از '+tot+' ('+percent+'%) — '+(d.total_applied_comments||0)+' کامنت هماهنگ — هرگز کم نشد'); closeReseedModal(); if(progressBox) progressBox.style.display='none'; if(bar) bar.style.width='0%'; }, 500);
              return;
            } else {
              setTimeout(processNext, 380);
            }
          });
        }
        return processNext();
      }).catch(function(e){
        alert('❌ '+e.message);
        _apply.disabled=false; _apply.textContent='✅ اعمال تنوع';
        if(origBtn) origBtn.disabled=false;
        if(progressBox) progressBox.style.display='none';
      });
    });

    // 🔥 همگام‌سازی کل دستهٔ ترند (چانک‌شده با درصد)
    var _trendBtn = qs('apex-trend-sync');
    if (_trendBtn) _trendBtn.addEventListener('click', function(){
      var btn = this, box = qs('apex-trend-progress'), bar = qs('apex-trend-progress-bar'),
          txt = qs('apex-trend-progress-text'), pct = qs('apex-trend-progress-pct'),
          det = qs('apex-trend-progress-detail'), res = qs('apex-trend-result');
      if (!confirm('همهٔ آهنگ‌های دستهٔ ترند به بازهٔ ۵۰۰٬۰۰۰ تا ۲٬۸۰۰٬۰۰۰ تنظیم شوند؟ (هرگز کم نمی‌شود)')) return;
      btn.disabled = true; btn.textContent = 'در حال شروع…';
      if (box) box.style.display = 'block';
      if (bar) bar.style.width = '0%';
      if (txt) txt.textContent = 'در حال آماده‌سازی…';
      if (res) res.textContent = '';
      apexPost('apex_start_trend_job', {chunk_size: 10}).then(function(j){
        if (!j.success) throw new Error(j.data.message || 'خطا');
        var exec = j.data.execution_id, total = j.data.total, chunk = j.data.chunk_size || 10;
        if (res) res.textContent = j.data.message || (total + ' آهنگ ترند در صف');
        function next(){
          return apexPost('apex_process_reseed_chunk', {execution_id: exec, chunk_size: chunk}).then(function(r){
            if (!r.success) throw new Error(r.data.message || 'خطا در پردازش');
            var d = r.data, processed = d.processed || 0, tot = d.total || total, percent = d.percent || 0;
            if (bar) bar.style.width = percent + '%';
            if (txt) txt.textContent = processed + ' از ' + tot + ' آهنگ';
            if (pct) pct.textContent = percent + '%';
            if (det) det.textContent = '✅ ' + processed + ' اعمال شد — ' + (d.applied_comments_in_chunk || 0) + ' کامنت ترند این بسته — باقی: ' + (d.remaining || 0) + ' — کل کامنت: ' + (d.total_applied_comments || 0);
            if (d.status === 'done') {
              btn.disabled = false; btn.textContent = '🔥 همگام‌سازی همهٔ آهنگ‌های ترند';
              if (res) res.textContent = '✅ تمام شد: ' + processed + ' از ' + tot + ' (' + percent + '%)';
              return;
            }
            setTimeout(next, 350);
          });
        }
        return next();
      }).catch(function(e){
        alert('❌ ' + e.message);
        btn.disabled = false; btn.textContent = '🔥 همگام‌سازی همهٔ آهنگ‌های ترند';
      });
    });

    document.querySelectorAll('.apex-reseed-btn').forEach(function(btn){ if(btn.dataset.vanilla) return; btn.dataset.vanilla='1'; btn.addEventListener('click', function(e){ e.preventDefault(); e.stopImmediatePropagation(); openReseedModal(this.dataset.tid, this.dataset.name, this.dataset.count); }); });

    document.querySelectorAll('.apex-artist-slider').forEach(function(sl){ if(sl.dataset.vanilla) return; sl.dataset.vanilla='1'; sl.addEventListener('input', function(){ var tid=this.dataset.tid; var inp=document.querySelector('.apex-artist-weight[data-tid=\"'+tid+'\"]'); if(inp) inp.value=this.value; }); });
    document.querySelectorAll('.apex-artist-weight').forEach(function(inp){ if(inp.dataset.vanilla) return; inp.dataset.vanilla='1'; inp.addEventListener('input', function(){ var tid=this.dataset.tid; var sl=document.querySelector('.apex-artist-slider[data-tid=\"'+tid+'\"]'); if(sl) sl.value=this.value; }); });
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',run); else run(); setTimeout(run,600);
})();
</script>
