<?php if (!defined('ABSPATH')) exit;
$tax = \ApexOmega\Core\ArtistManager::detect_artist_taxonomy();
$artists = $tax ? \ApexOmega\Core\ArtistManager::get_all_artists($tax, 200) : [];
$weights = get_option(\ApexOmega\Core\ArtistManager::OPTION_WEIGHTS, []);
$hit_ids = \ApexOmega\Core\ArtistManager::get_all_hit_ids();
$hit_map = array_flip($hit_ids);
// دسته منتخب — سبک با transient cache
$selected_ids = \ApexOmega\Core\ArtistManager::get_selected_works_ids(2000);
$selected_map = array_flip($selected_ids);
$filter_term = isset($_GET['artist_term']) ? (int)$_GET['artist_term'] : 0;
$search_q = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
$source = isset($_GET['source']) ? sanitize_text_field($_GET['source']) : 'all'; // all|manual|auto
$paged = isset($_GET['paged']) ? max(1, (int)$_GET['paged']) : 1;
$per_page = (function_exists('apex_omega_light_mode') && apex_omega_light_mode()) || (function_exists('apex_omega_heavy_allowed') && !apex_omega_heavy_allowed()) ? 20 : 60;
$args = [
    'post_type' => 'post',
    'post_status' => 'publish',
    'posts_per_page' => $per_page,
    'paged' => $paged,
    'orderby' => 'date',
    'order' => 'DESC',
    'no_found_rows' => false,
];
if ($filter_term && $tax) $args['tax_query'] = [[ 'taxonomy' => $tax, 'field' => 'term_id', 'terms' => $filter_term ]];
if ($search_q) $args['s'] = $search_q;
if ($source === 'manual') {
    $args['meta_query'] = [['key'=>'_apex_hit','compare'=>'EXISTS']];
} elseif ($source === 'auto') {
    // فقط دسته منتخب — via tax_query for selected-works
    $args['tax_query'] = isset($args['tax_query']) ? array_merge($args['tax_query'], [['taxonomy'=>'category','field'=>'slug','terms'=>\ApexOmega\Core\ArtistManager::SELECTED_WORKS_SLUG]]) : [['taxonomy'=>'category','field'=>'slug','terms'=>\ApexOmega\Core\ArtistManager::SELECTED_WORKS_SLUG]];
}
// 2.2.35: صفحه‌های سنگین پیشخوان هم سقف حافظه می‌گیرند
if (class_exists('\\ApexOmega\\Core\\Trace')) \ApexOmega\Core\Trace::raise_memory(512);
$q = new WP_Query($args);
$total_found = (int)$q->found_posts;
$total_pages = (int)$q->max_num_pages;
$manual_count = count($hit_ids);
$auto_count = count($selected_ids);
$both = count(array_intersect($hit_ids,$selected_ids));
$total_site = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish'");
$pct_manual = $total_site ? round($manual_count/$total_site*100,1):0;
$pct_auto = $total_site ? round($auto_count/$total_site*100,1):0;
$pct_found = $total_site ? round($total_found/max(1,$total_site)*100,1):0;
// آمار کامنت برای منتخب — مثل بازدید درصددار (با درصد و باکت)
$comment_map_selected = [];
$comment_stats_selected = ['total_comments'=>0,'avg'=>0,'zero'=>0,'with'=>0,'buckets'=>['0'=>0,'1-5'=>0,'6-15'=>0,'16-30'=>0,'30+'=>0],'pct_zero'=>0,'pct_with'=>0];
if (!empty($selected_ids)) {
    $in_sel = implode(',', array_map('intval', $selected_ids));
    $c_rows = $wpdb->get_results("SELECT comment_post_ID, COUNT(*) as c FROM {$wpdb->comments} WHERE comment_approved='1' AND comment_post_ID IN ($in_sel) GROUP BY comment_post_ID", ARRAY_A);
    $comment_map_selected = []; foreach (($c_rows ?: []) as $cr) $comment_map_selected[(int)$cr['comment_post_ID']] = (int)$cr['c'];
    $c_total = 0; $c_zero=0; $c_with=0; $c_buckets=['0'=>0,'1-5'=>0,'6-15'=>0,'16-30'=>0,'30+'=>0];
    foreach ($selected_ids as $sid) {
        $cc = $comment_map_selected[$sid] ?? 0;
        $c_total += $cc;
        if ($cc===0) { $c_buckets['0']++; $c_zero++; } elseif ($cc<=5) $c_buckets['1-5']++;
        elseif ($cc<=15) $c_buckets['6-15']++; elseif ($cc<=30) $c_buckets['16-30']++; else $c_buckets['30+']++;
        if ($cc>0) $c_with++;
    }
    $comment_stats_selected = ['total_comments'=>$c_total,'avg'=> $auto_count ? round($c_total/max(1,$auto_count),1):0,'zero'=>$c_zero,'with'=>$c_with,'buckets'=>$c_buckets,'pct_zero'=> $auto_count ? round($c_zero/max(1,$auto_count)*100,1):0,'pct_with'=> $auto_count ? round($c_with/max(1,$auto_count)*100,1):0];
}
$comment_total_site = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved='1'");

?>
<div class="wrap apex-glass-wrap" dir="rtl">
  <div class="apex-glass-header">
    <div>
      <h1>آثار منتخب — مدیریت هیت و دسته منتخب</h1>
      <p>دستی (تیک) یا خودکار (دسته <code>selected-works</code>). دستی ۹–۱۰M، خودکار ۹٫۵–۱۱٫۸M پرمیوم. سبک، صفحه‌ای، بدون لود سنگین.</p>
    </div>
    <div class="apex-glass-actions">
      <a class="apex-btn-ghost" href="https://ahangban.ir/selected-works/" target="_blank" rel="noopener">مشاهده دسته ←</a>
      <button type="button" class="apex-btn-primary" id="apex-save-hits">ذخیره هیت‌ها</button>
    </div>
  </div>
<?php if (!$tax): ?>
    <div class="apex-glass-card apex-danger"><strong>تاکسونومی هنرمند یافت نشد.</strong> از «هنرمندان» تاکسونومی را ذخیره کن.</div>
  <?php endif; ?>

  <div class="apex-glass-card">
    <h3><span class="dot"></span>خلاصه — چیا منتخب هستند؟</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-top:8px">
      <div style="background:#fef3c7;border:1px solid #fcd34d;border-radius:12px;padding:12px;text-align:center"><div style="font-size:22px;font-weight:900"><?php echo esc_html(number_format_i18n($manual_count)); ?> <span style="font-size:13px;color:#92400e">(<?php echo esc_html($pct_manual); ?>٪)</span></div><small style="color:#92400e">دستی (تیک هیت) — <?php echo esc_html($pct_manual); ?>٪ کل سایت (<?php echo esc_html(number_format_i18n($total_site)); ?>)</small></div>
      <div style="background:#ede9fe;border:1px solid #c4b5fd;border-radius:12px;padding:12px;text-align:center"><div style="font-size:22px;font-weight:900"><?php echo esc_html(number_format_i18n($auto_count)); ?> <span style="font-size:13px;color:#5b21b6">(<?php echo esc_html($pct_auto); ?>٪)</span></div><small style="color:#5b21b6">خودکار دسته selected-works — <?php echo esc_html($pct_auto); ?>٪ کل</small></div>
      <div style="background:#ecfdf5;border:1px solid #86efac;border-radius:12px;padding:12px;text-align:center"><div style="font-size:22px;font-weight:900"><?php echo esc_html(number_format_i18n($total_found)); ?> <span style="font-size:13px;color:#065f46">(<?php echo esc_html($pct_found); ?>٪)</span></div><small style="color:#065f46">نتایج فعلی فیلتر — <?php echo esc_html($pct_found); ?>٪ کل</small></div>
    </div>
    <p class="desc" style="margin-top:10px">هر نوشته در دسته با نامک <code>selected-works</code> خودکار پرمیوم است — بدون تیک. اگر هر دو باشد، پرمیوم لحاظ می‌شود. اشتراک: <?php echo esc_html($both); ?> مورد.</p>
  </div>

  <div class="apex-glass-card" style="border-top:3px solid #7c3aed;background:linear-gradient(135deg,#ede9fe 0%,#ecfdf5 100%)">
    <h3><span class="dot" style="background:#7c3aed"></span>✨ پرمیوم‌سازی دسته آثار منتخب — یک‌کلیک</h3>
    <p class="desc">تمام آهنگ‌های دسته <code>selected-works</code> — <strong><?php echo esc_html(number_format_i18n($auto_count)); ?> مورد</strong> (<?php echo esc_html($pct_auto); ?>٪ از <?php echo esc_html(number_format_i18n($total_site)); ?> کل) را همین الان به حالت پرمیومِ مدنظرت می‌برد: <strong>بازدید 8M–12M متنوع</strong>، امتیاز <strong>15.8K–24.5K متناسب</strong>، میانگین ۴٫۹–۵٫۰، با محافظ عدم‌کاهش. ویرایش دستی همچنان آزاد است.</p>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <button type="button" class="apex-btn-primary" id="apex-premium-apply" style="background:#7c3aed;border-color:#7c3aed">✨ اعمال پرمیوم به <?php echo esc_html(number_format_i18n($auto_count)); ?> آهنگ (<?php echo esc_html($pct_auto); ?>٪)</button>
      <label style="display:flex;align-items:center;gap:6px;font-size:13px"><input type="checkbox" id="apex-premium-with-comments"> همراه با کامنت پرمیوم</label>
      <span id="apex-premium-result" class="apex-pill" style="display:none"></span>
    </div>
    <div id="apex-premium-detail" style="margin-top:10px;display:none;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:10px;font-size:13px"></div>
    <div class="apex-help" style="margin-top:8px">اگر آهنگی قبلا پرمیوم بود، رد می‌شود (محافظ کاهش جلوی پایین آمدن را می‌گیرد — فقط <?php echo esc_html($auto_count && $total_site ? round($auto_count/max(1,$total_site)*100,1):0); ?>٪ کل سایت). تاریخچه و Snapshot برای Undo ثبت می‌شود.</div>
  </div>

  <div class="apex-glass-card" style="border-top:3px solid #06b6d4;background:linear-gradient(135deg,#f0fdfa 0%,#ecfdf5 100%)">
    <h3><span class="dot" style="background:#06b6d4"></span>💬 مدیریت کامنت‌های آثار منتخب — مثل بازدید، برای کامنت</h3>
    <p class="desc">به هر آهنگ دسته <code>selected-works</code> — <strong><?php echo esc_html(number_format_i18n($auto_count)); ?> مورد</strong> (<?php echo esc_html($pct_auto); ?>٪) — به اندازه دلخواه کامنت طبیعی اضافه کن. مثل بازه بازدید 8M-12M، اینجا بازه کامنت مثلاً 5 تا 12 تا برای هر آهنگ (تصادفی). محافظ سقف (<?php echo esc_html(get_option('apex_omega_commentor',[])['max_per_post'] ?? 60); ?>) جلوی اسپم را می‌گیرد.</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px;margin-top:8px;background:#fff;border:1px solid #ccfbf1;border-radius:12px;padding:10px">
      <div style="text-align:center"><div style="font-size:20px;font-weight:900;color:#0e7490"><?php echo esc_html(number_format_i18n($comment_stats_selected['total_comments'])); ?></div><small style="color:#0e7490">کل کامنت منتخب (<?php echo esc_html(number_format_i18n($comment_total_site)); ?> کل سایت)</small></div>
      <div style="text-align:center"><div style="font-size:20px;font-weight:900;color:#065f46"><?php echo esc_html($comment_stats_selected['avg']); ?></div><small style="color:#065f46">میانگین هر آهنگ</small></div>
      <div style="text-align:center"><div style="font-size:20px;font-weight:900;color:#dc2626"><?php echo esc_html(number_format_i18n($comment_stats_selected['zero'])); ?> <span style="font-size:12px">(<?php echo esc_html($comment_stats_selected['pct_zero']); ?>٪)</span></div><small style="color:#dc2626">بدون کامنت (0)</small></div>
      <div style="text-align:center"><div style="font-size:20px;font-weight:900;color:#059669"><?php echo esc_html(number_format_i18n($comment_stats_selected['with'])); ?> <span style="font-size:12px">(<?php echo esc_html($comment_stats_selected['pct_with']); ?>٪)</span></div><small style="color:#059669">با کامنت</small></div>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px;font-size:11px">
      <?php foreach ($comment_stats_selected['buckets'] as $bk=>$cnt): $pct = $auto_count ? round($cnt/max(1,$auto_count)*100,1):0; ?>
        <span class="apex-pill" style="background:<?php echo $bk==='0' ? '#fee2e2' : '#ecfdf5'; ?>;color:<?php echo $bk==='0' ? '#991b1b' : '#065f46'; ?>;border-color:<?php echo $bk==='0' ? '#fecaca' : '#a7f3d0'; ?>"><?php echo esc_html($bk); ?>: <?php echo esc_html(number_format_i18n($cnt)); ?> (<?php echo esc_html($pct); ?>٪)</span>
      <?php endforeach; ?>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-top:12px;background:#fff;border:1px solid #e0f2fe;border-radius:12px;padding:12px">
      <label class="apex-f" style="min-width:110px">حداقل هر پست
        <input id="apex-cmt-min" type="number" min="1" max="100" value="5" style="padding:8px;border-radius:10px;border:1px solid #e5e7eb;width:100%">
      </label>
      <label class="apex-f" style="min-width:110px">حداکثر هر پست
        <input id="apex-cmt-max" type="number" min="1" max="100" value="9" style="padding:8px;border-radius:10px;border:1px solid #e5e7eb;width:100%">
      </label>
      <label class="apex-f" style="min-width:140px">حالت
        <select id="apex-cmt-mode" style="padding:8px;border-radius:10px;border:1px solid #e5e7eb;background:#fff;width:100%">
          <option value="add">افزودن N جدید (مثل بازدید)</option>
          <option value="set">رساندن به حداقل N</option>
        </select>
      </label>
      <label style="display:flex;align-items:center;gap:6px;font-size:12px;background:#fefce8;border:1px solid #fde68a;border-radius:999px;padding:6px 10px"><input type="checkbox" id="apex-cmt-onlyzero"> فقط بدون‌کامنت‌ها (<?php echo esc_html(number_format_i18n($comment_stats_selected['zero'])); ?>)</label>
      <label style="display:flex;align-items:center;gap:6px;font-size:12px;background:#ede9fe;border:1px solid #ddd6fe;border-radius:999px;padding:6px 10px"><input type="checkbox" id="apex-cmt-premium" checked> کامنت پرمیوم (بدون انتقاد، ۳۵٪ بیشتر)</label>
      <button type="button" class="apex-btn-primary" id="apex-comments-apply" style="background:#0891b2;border-color:#0891b2">💬 افزودن کامنت به <?php echo esc_html(number_format_i18n($auto_count)); ?> آهنگ (<?php echo esc_html($pct_auto); ?>٪)</button>
      <span id="apex-comments-result" class="apex-pill" style="display:none"></span>
    </div>
    <div id="apex-comments-detail" style="margin-top:10px;display:none;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:10px;font-size:13px"></div>
    <div class="apex-help" style="margin-top:8px">مثل بازدید بازه‌ای: اگر حداقل 5 و حداکثر 9 بگذارید، هر آهنگ تصادفی 5 تا 9 کامنت می‌گیرد (نه همه یکسان). سقف هر پست <?php echo esc_html(get_option('apex_omega_commentor',[])['max_per_post'] ?? 60); ?> — تاریخچه ثبت می‌شود. برای آهنگ‌های 0 کامنت سریع پر می‌شود.</div>
    <div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap">
      <button type="button" class="apex-btn-ghost" id="apex-comments-stats-refresh" style="font-size:12px">🔄 بروزرسانی آمار کامنت</button>
      <span class="apex-help" style="flex:1">نکته: کامنت‌ها طبیعی مثل رزموزیک هستند — کوتاه، کشیده (عالییییی)، غلط ریز (اهنگ)، ایموجی ۲۲٪ — دیگر AI-like نیست.</span>
    </div>
  </div>

  <div class="apex-glass-card">
    <h3><span class="dot" style="background:#7c3aed"></span>فیلتر و جستجو — سبک</h3>
    <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
      <input type="hidden" name="page" value="apex-omega-hits">
      <label class="apex-f" style="min-width:180px">منبع
        <select name="source" style="padding:8px;border-radius:10px;border:1px solid #e5e7eb;background:#fff">
          <option value="all" <?php selected($source,'all'); ?>>همه</option>
          <option value="manual" <?php selected($source,'manual'); ?>>فقط دستی</option>
          <option value="auto" <?php selected($source,'auto'); ?>>فقط دسته منتخب</option>
        </select>
      </label>
      <label class="apex-f" style="min-width:180px">هنرمند
        <select name="artist_term" style="padding:8px;border-radius:10px;border:1px solid #e5e7eb;background:#fff">
          <option value="0">همه هنرمندان</option>
          <?php foreach ($artists as $a): ?>
            <option value="<?php echo esc_attr($a['term_id']); ?>" <?php selected($filter_term,$a['term_id']); ?>><?php echo esc_html($a['name']); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="apex-f">جستجو
        <input name="s" value="<?php echo esc_attr($search_q); ?>" placeholder="عنوان..." style="padding:8px;border-radius:10px;border:1px solid #e5e7eb">
      </label>
      <button type="submit" class="apex-btn-primary">اعمال</button>
      <a href="<?php echo esc_url(admin_url('admin.php?page=apex-omega-hits')); ?>" class="apex-btn-ghost">پاک</a>
      <span class="apex-pill"><?php echo esc_html($total_found); ?> آهنگ — صفحه <?php echo esc_html($paged); ?>/<?php echo esc_html($total_pages); ?></span>
    </form>
  </div>

  <?php
  // 2.2.34: شمارش کامنت برای همهٔ ردیف‌های همین صفحه در «یک» کوئری
  // (قبلاً برای هر ردیف یک COUNT جدا اجرا می‌شد — روی ۶۰ ردیف یعنی ۶۰ کوئری).
  $page_comment_map = [];
  if (!empty($q->posts)) {
      $page_ids = array_map(function ($p) { return (int) $p->ID; }, $q->posts);
      $in_page = implode(',', $page_ids);
      $pc_rows = $wpdb->get_results("SELECT comment_post_ID, COUNT(*) AS c FROM {$wpdb->comments} WHERE comment_approved='1' AND comment_post_ID IN ($in_page) GROUP BY comment_post_ID", ARRAY_A) ?: [];
      foreach ($pc_rows as $pcr) $page_comment_map[(int) $pcr['comment_post_ID']] = (int) $pcr['c'];
  }
  ?>
  <div class="apex-glass-card" style="padding:0;overflow:hidden">
    <div style="padding:12px 14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;border-bottom:1px solid #eef2f7;background:rgba(248,250,252,.6)">
      <strong style="font-size:13px">لیست آهنگ‌ها — تیک دستی</strong>
      <label style="display:flex;align-items:center;gap:6px;font-size:13px"><input type="checkbox" id="apex-check-all"> انتخاب همه صفحه</label>
      <span id="apex-hits-selected-count" class="apex-pill" style="background:#ede9fe;color:#5b21b6">۰ انتخاب</span>
    </div>
    <form id="apex-hits-form">
    <div style="max-height:520px;overflow:auto">
      <table class="apex-table">
        <thead><tr><th style="width:36px"><input type="checkbox" id="apex-check-all2" style="display:none"></th><th>عنوان</th><th>هنرمند</th><th>وزن</th><th>وضعیت</th><th>بازدید</th><th>کامنت 💬</th></tr></thead>
        <tbody>
          <?php if ($q->have_posts()): while($q->have_posts()): $q->the_post(); $pid=get_the_ID(); $title=get_the_title(); $artist_terms = $tax ? wp_get_post_terms($pid,$tax,['fields'=>'names']) : []; $artist_name = !empty($artist_terms) && !is_wp_error($artist_terms) ? $artist_terms[0] : '—'; $w=(int)\ApexOmega\Core\ArtistManager::get_weight_for_post($pid); $is_manual=isset($hit_map[$pid]); $is_auto=isset($selected_map[$pid]); $views=(int)get_post_meta($pid,'views',true);
            if ($is_manual && $is_auto) $badge='<span class="apex-badge" style="background:#ede9fe;color:#5b21b6;border-color:#c4b5fd">پرمیوم منتخب ✨ + دستی</span>';
            elseif ($is_auto) $badge='<span class="apex-badge-auto">منتخب خودکار ✨ ۱۱٫۸M</span>';
            elseif ($is_manual) $badge='<span class="apex-badge-hit">هیت دستی ⭐ ۱۰M</span>';
            else $badge='<span class="apex-badge-regular">معمولی</span>';
          ?>
          <tr>
            <td><input type="checkbox" class="apex-hit-check" value="<?php echo esc_attr($pid); ?>" <?php checked($is_manual,true); ?>></td>
            <td><?php echo esc_html($title); ?> <small style="color:#64748b">#<?php echo $pid; ?></small></td>
            <td><?php echo esc_html($artist_name); ?></td>
            <td><span class="apex-pill"><?php echo esc_html($w); ?></span></td>
            <td><?php echo $badge; ?></td>
            <td><?php echo $views ? esc_html(number_format_i18n($views)) : '—'; ?></td>
            <td><?php $ccount = $page_comment_map[$pid] ?? ($comment_map_selected[$pid] ?? 0); if ($ccount===0) echo '<span style="color:#dc2626;font-weight:800;background:#fee2e2;border:1px solid #fecaca;border-radius:999px;padding:2px 8px">0</span>'; elseif ($ccount<=5) echo '<span style="background:#fef3c7;border:1px solid #fde68a;border-radius:999px;padding:2px 8px">'.esc_html(number_format_i18n($ccount)).'</span>'; else echo '<span style="background:#dcfce7;border:1px solid #86efac;border-radius:999px;padding:2px 8px;font-weight:700">'.esc_html(number_format_i18n($ccount)).'</span>'; ?></td>
          </tr>
          <?php endwhile; wp_reset_postdata(); else: ?>
          <tr><td colspan="7" style="text-align:center;color:#64748b;padding:24px">موردی یافت نشد.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    </form>
    <div style="padding:10px 14px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;border-top:1px solid #eef2f7">
      <button type="button" class="apex-btn-primary" id="apex-save-hits2">ذخیره هیت‌های انتخاب‌شده</button>
      <label style="display:flex;align-items:center;gap:6px;font-size:12px"><input type="checkbox" id="apex-clear-before"> پاکِ قبلی قبل ذخیره</label>
      <button type="button" class="apex-btn-ghost" id="apex-clear-hits" style="color:#dc2626;border-color:#fecaca">پاک همه دستی</button>
      <span class="apex-help" style="flex:1">سرور-ساید، سبک — هر صفحه ۶۰ تا. دسته منتخب خودکار است، تیک نمی‌خواهد.</span>
    </div>
    <?php if ($total_pages>1): ?>
    <div style="padding:10px 14px;display:flex;gap:6px;flex-wrap:wrap;border-top:1px solid #eef2f7">
      <?php for($i=1;$i<=$total_pages && $i<=8;$i++): $url=add_query_arg(['artist_term'=>$filter_term?:null,'s'=>$search_q?:null,'source'=>$source!=='all'?$source:null,'paged'=>$i], admin_url('admin.php?page=apex-omega-hits')); ?>
        <a href="<?php echo esc_url($url); ?>" style="padding:6px 12px;border-radius:999px;border:1px solid <?php echo $i==$paged?'#5b5bd6':'#e5e7eb'; ?>;background:<?php echo $i==$paged?'#5b5bd6':'#fff'; ?>;color:<?php echo $i==$paged?'#fff':'#334155'; ?>;text-decoration:none;font-size:13px"><?php echo $i; ?></a>
      <?php endfor; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="apex-glass-card">
    <h3><span class="dot" style="background:#06b6d4"></span>پیشنهاد AI — ۵ هیت برتر هر هنرمند</h3>
    <p class="desc">رز موزیک استایل — بدون شلوغی.</p>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <select id="apex-ai-artist" style="min-width:180px;padding:8px;border-radius:10px;border:1px solid #e5e7eb;background:#fff">
        <option value="">همه هنرمندان (۳۰ اخیر)</option>
        <?php foreach ($artists as $a): ?><option value="<?php echo esc_attr($a['term_id']); ?>"><?php echo esc_html($a['name']); ?> (<?php echo esc_html($a['weight']); ?> · <?php echo esc_html($a['count']); ?>)</option><?php endforeach; ?>
      </select>
      <button type="button" class="apex-btn-primary" id="apex-ai-suggest">AI پیشنهاد ۵ هیت</button>
      <span id="apex-ai-result" class="apex-pill" style="display:none"></span>
    </div>
  </div>
</div>
<script>
(function(){
  function getNonce(){ return (window.ApexOmega&&ApexOmega.nonce)|| document.querySelector('input[name="_wpnonce"]')?.value || '';}
  function getAjax(){ return (window.ApexOmega&&ApexOmega.ajax_url)|| ajaxurl; }
  function upd(){ const n=document.querySelectorAll('.apex-hit-check:checked').length; const el=document.getElementById('apex-hits-selected-count'); if(el) el.textContent=n.toLocaleString('fa-IR')+' انتخاب'; }
  document.addEventListener('change',e=>{ if(e.target.matches('.apex-hit-check')) upd(); });
  document.getElementById('apex-check-all')?.addEventListener('change',function(){ document.querySelectorAll('.apex-hit-check').forEach(c=>c.checked=this.checked); upd(); });
  function saveHits(){
    const ids=[...document.querySelectorAll('.apex-hit-check:checked')].map(c=>parseInt(c.value));
    if(!ids.length){ alert('حداقل یک آهنگ تیک بزن'); return; }
    const clear=document.getElementById('apex-clear-before')?.checked?1:0;
    const nonce=getNonce(), ajax=getAjax();
    const btn=document.getElementById('apex-save-hits')||document.getElementById('apex-save-hits2');
    if(btn){ btn.disabled=true; const o=btn.textContent; btn.textContent='در حال ذخیره...';
      const fd=new FormData(); fd.append('action','apex_save_hits'); fd.append('_ajax_nonce',nonce); ids.forEach(id=>fd.append('post_ids[]',id)); fd.append('clear_first',clear);
      fetch(ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(j=>{ if(j.success){ alert('ذخیره شد: '+j.data.saved+' هیت'); location.reload(); } else alert(j.data.message||'خطا'); }).catch(e=>alert('خطا:'+e)).finally(()=>{btn.disabled=false; btn.textContent=o;});
    }
  }
  document.getElementById('apex-save-hits')?.addEventListener('click',saveHits);
  document.getElementById('apex-save-hits2')?.addEventListener('click',saveHits);
  document.getElementById('apex-clear-hits')?.addEventListener('click',function(){
    if(!confirm('همه هیت‌های دستی پاک شود؟')) return;
    const fd=new FormData(); fd.append('action','apex_clear_hits'); fd.append('_ajax_nonce',getNonce());
    fetch(getAjax(),{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(j=>{ alert(j.data.message||'پاک شد'); location.reload(); });
  });
  document.getElementById('apex-premium-apply')?.addEventListener('click',function(){
    if(!confirm('اعمال پرمیوم به کل دسته selected-works؟ بازدید/امتیاز به 9.5-11.8M ارتقا می‌یابد و هرگز کم نمی‌شود.')) return;
    const btn=this; btn.disabled=true; const o=btn.textContent; btn.textContent='در حال اعمال پرمیوم...';
    const with_comments=document.getElementById('apex-premium-with-comments')?.checked?1:0;
    const fd=new FormData(); fd.append('action','apex_apply_premium_selected'); fd.append('_ajax_nonce',getNonce()); fd.append('with_comments',with_comments);
    const resEl=document.getElementById('apex-premium-result');
    const detailEl=document.getElementById('apex-premium-detail');
    fetch(getAjax(),{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(j=>{
      if(resEl){ resEl.style.display='inline-flex'; resEl.textContent=j.success ? (j.data.message||'انجام شد: '+j.data.applied+'/'+j.data.total+' ('+(j.data.summary?j.data.summary.percent:0)+'٪) پرمیوم') : (j.data.message||'خطا'); resEl.style.background=j.success?'#dcfce7':'#fee2e2'; resEl.style.color=j.success?'#166534':'#991b1b'; }
      if(j.success && j.data.summary && detailEl){
        detailEl.style.display='block';
        let s=j.data.summary; let html='<div style="font-weight:800;margin-bottom:6px">📊 نتیجه — '+s.applied+' از '+s.total+' ('+s.percent+'٪) پرمیوم شد — میانگین '+Number(s.avg_views||0).toLocaleString('fa-IR')+' بازدید، '+Number(s.avg_casts||0).toLocaleString('fa-IR')+' رای</div>';
        if(s.buckets){ html+='<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:6px;margin-top:6px">'; for(let k in s.buckets){ let b=s.buckets[k]; html+='<div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:8px;text-align:center"><div style="font-weight:900">'+b.count+' <small>('+b.percent+'٪)</small></div><small>'+k+' بازدید</small></div>'; } html+='</div>'; html+='<div style="margin-top:6px;color:#64748b;font-size:11px">توزیع 8M-12M: هر باکت درصد از '+s.applied+' آهنگ پرمیوم‌شده — مجموع 100٪ — حداقل '+Number(s.min_views||0).toLocaleString('fa-IR')+' تا حداکثر '+Number(s.max_views||0).toLocaleString('fa-IR')+'</div>'; }
        html+='<div style="margin-top:8px;color:#065f46">✅ شناسه اجرا: '+(j.data.execution_id||'')+' — برای Undo به تاریخچه برو</div>';
        detailEl.innerHTML=html;
      }
      if(j.success) setTimeout(()=>location.reload(),2500);
    }).catch(e=>{ if(resEl){ resEl.style.display='inline-flex'; resEl.textContent='خطا: '+e; resEl.style.background='#fee2e2';}}).finally(()=>{btn.disabled=false; btn.textContent=o;});
  });
  document.getElementById('apex-ai-suggest')?.addEventListener('click',function(){
    const term=document.getElementById('apex-ai-artist')?.value||''; const btn=this; btn.disabled=true; const o=btn.textContent; btn.textContent='AI...';
    const fd=new FormData(); fd.append('action','apex_suggest_hits'); fd.append('_ajax_nonce',getNonce()); fd.append('term_id',term); fd.append('limit',20);
    const resEl=document.getElementById('apex-ai-result');
    fetch(getAjax(),{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(j=>{
      if(j.success){
        if(resEl){ resEl.style.display='inline-flex'; resEl.textContent='پیشنهاد: '+(j.data.suggested||[]).join(', '); resEl.style.background='#ecfdf5'; }
        (j.data.suggested||[]).forEach(id=>{ const cb=document.querySelector('.apex-hit-check[value="'+id+'"]'); if(cb) cb.checked=true; }); upd();
      } else alert(j.data.message||'خطا');
    }).finally(()=>{btn.disabled=false; btn.textContent=o;});
  });
  // 💬 کامنت‌ها — مثل بازدید
  document.getElementById('apex-comments-apply')?.addEventListener('click',function(){
    const btn=this; const minEl=document.getElementById('apex-cmt-min'); const maxEl=document.getElementById('apex-cmt-max');
    const min=parseInt(minEl?.value||5); const max=parseInt(maxEl?.value||min);
    if(min<1||min>500||max<1||max>500){ alert('بازه کامنت باید 1 تا 500 باشد'); return; }
    if(!confirm('افزودن '+min+' تا '+max+' کامنت به هر آهنگ منتخب؟ ('+min+'-'+max+' تصادفی هر پست — مثل بازدید)')) return;
    btn.disabled=true; const o=btn.textContent; btn.textContent='در حال افزودن کامنت...';
    const mode=document.getElementById('apex-cmt-mode')?.value||'add';
    const only_zero=document.getElementById('apex-cmt-onlyzero')?.checked?1:0;
    const is_premium=document.getElementById('apex-cmt-premium')?.checked?1:0;
    const fd=new FormData(); fd.append('action','apex_apply_comments_selected'); fd.append('_ajax_nonce',getNonce());
    fd.append('count_min',min); fd.append('count_max',max); fd.append('mode',mode); fd.append('only_zero',only_zero); fd.append('is_premium',is_premium);
    const resEl=document.getElementById('apex-comments-result'); const detailEl=document.getElementById('apex-comments-detail');
    fetch(getAjax(),{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(j=>{
      if(resEl){ resEl.style.display='inline-flex'; resEl.textContent=j.success ? (j.data.message||('✅ '+j.data.applied_comments+' کامنت به '+j.data.applied_posts+'/'+j.data.total+' ('+j.data.percent+'٪)')) : (j.data.message||'خطا'); resEl.style.background=j.success?'#dcfce7':'#fee2e2'; resEl.style.color=j.success?'#166534':'#991b1b'; }
      if(j.success && detailEl){
        detailEl.style.display='block';
        let d=j.data; let html='<div style="font-weight:800;margin-bottom:6px">💬 نتیجه کامنت — '+d.applied_comments+' کامنت به '+d.applied_posts+' از '+d.total+' ('+d.percent+'٪) — میانگین '+d.avg_before+' → '+d.avg_after+' — کل '+d.before_total.toLocaleString('fa-IR')+' → '+d.after_total.toLocaleString('fa-IR')+'</div>';
        if(d.buckets_before && d.buckets_after){
          html+='<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:6px">';
          html+='<div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:8px"><strong>قبل</strong><div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:4px">';
          for(let k in d.buckets_before){ html+='<span class="apex-pill" style="background:#fef3c7">'+k+': '+d.buckets_before[k]+'</span>'; }
          html+='</div></div>';
          html+='<div style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:8px"><strong>بعد</strong><div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:4px">';
          for(let k in d.buckets_after){ html+='<span class="apex-pill" style="background:#dcfce7">'+k+': '+d.buckets_after[k]+'</span>'; }
          html+='</div></div>';
          html+='</div>';
        }
        if(d.details && d.details.length){ html+='<div style="margin-top:6px;color:#64748b;font-size:11px">نمونه 5 اول: '+d.details.slice(0,5).map(x=> '#'+x.post_id+' '+x.before+'→'+x.after+' (+'+x.added+')').join(' | ')+'</div>'; }
        html+='<div style="margin-top:8px;color:#065f46">✅ شناسه: '+(d.execution_id||'')+' — کامنت‌ها طبیعی (عالییییی، اهنگ، ❤️) و ضدتکرار</div>';
        detailEl.innerHTML=html;
      }
      if(!j.success){
        // پیام خطای واقعی از سرور را نشان بده (نه reload کورکورانه)
        if(detailEl){ detailEl.style.display='block'; detailEl.innerHTML='<pre style="white-space:pre-wrap;color:#991b1b;font-size:12px">'+(j.data&&(j.data.message||j.data.msg)||JSON.stringify(j.data||j).slice(0,600))+'</pre>'; }
      } else if((j.data.applied_comments||0) > 0){
        setTimeout(()=>location.reload(),2800);
      }
    }).catch(e=>{ if(resEl){ resEl.style.display='inline-flex'; resEl.textContent='خطا: '+e; resEl.style.background='#fee2e2'; }}).finally(()=>{btn.disabled=false; btn.textContent=o;});
  });
  document.getElementById('apex-comments-stats-refresh')?.addEventListener('click',function(){
    const btn=this; btn.disabled=true; const o=btn.textContent; btn.textContent='...';
    const fd=new FormData(); fd.append('action','apex_comment_stats_selected'); fd.append('_ajax_nonce',getNonce());
    fetch(getAjax(),{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(j=>{
      if(j.success){ alert('آمار بروز: '+j.data.comments_selected+' کامنت در '+j.data.auto_count+' آهنگ (میانگین '+j.data.avg+') — بدون‌کامنت: '+j.data.zero+' ('+j.data.pct_zero+'٪)'); location.reload(); }
      else alert(j.data.message||'خطا');
    }).finally(()=>{btn.disabled=false; btn.textContent=o;});
  });
  upd();
})();
</script>
