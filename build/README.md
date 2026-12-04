# فایل‌های نصب APEX Ω

| نسخه | فایل | لینک دانلود مستقیم |
|---|---|---|
| **2.3.4** (آخرین) | `apex-omega-2.3.4.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.3.4.zip |
| 2.3.3 | `apex-omega-2.3.3.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.3.3.zip |
| 2.3.2 | `apex-omega-2.3.2.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.3.2.zip |
| 2.3.1 | `apex-omega-2.3.1.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.3.1.zip |
| 2.3.0 | `apex-omega-2.3.0.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.3.0.zip |
| 2.2.41 | `apex-omega-2.2.41.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.41.zip |
| 2.2.40 | `apex-omega-2.2.40.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.40.zip |
| 2.2.39 | `apex-omega-2.2.39.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.39.zip |
| 2.2.38 | `apex-omega-2.2.38.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.38.zip |
| 2.2.37 | `apex-omega-2.2.37.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.37.zip |
| 2.2.36 | `apex-omega-2.2.36.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.36.zip |
| 2.2.35 | `apex-omega-2.2.35.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.35.zip |
| 2.2.34 | `apex-omega-2.2.34.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.34.zip |
| 2.2.33 | `apex-omega-2.2.33.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.33.zip |
| 2.2.32 | `apex-omega-2.2.32.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.32.zip |
| 2.2.31 | `apex-omega-2.2.31.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.31.zip |
| 2.2.30 | `apex-omega-2.2.30.zip` | https://raw.githubusercontent.com/Masoumiofficial/AWPSCS/arena/41de3a96-awpscs/build/apex-omega-2.2.30.zip |

> نسخهٔ **۲.۲.۳۷** را نصب کن؛ شامل همهٔ اصلاحات ۲.۲.۲۸ تا ۲.۲.۳۲ است و Fatal حافظه (که در لاگ هاست ثبت شده بود) را هم می‌بندد.
>
> روش نصب: پیشخوان وردپرس → افزونه‌ها → افزودن → بارگذاری افزونه → همین فایل zip → نصب → «جایگزینی نسخهٔ فعلی».

## تغییرات ۲.۲.۳۷ (مهم‌ترین)
- با هر خطای حافظه، **حالت سبک خودکار روشن می‌شود** (کرون، صف، برنامه‌ها، AI و دستهٔ کامنت سبک می‌شوند)
- آستانهٔ توقف = ۷۵٪ سقف واقعی (قبلاً ۲۵۶MB ثابت بود و روی هاست ۵۱۲MB بی‌اثر)
- سقف دستهٔ کامنت: ۴۰ پست (سبک: ۱۵) به‌جای ۱۲۰
- هیستوگرام بازدید همیشه LIMIT دارد · رفع باگ رمزگشایی کلید API (enc2:)

## تغییرات ۲.۲.۳۶
- **حالت سبک** و **قفل عملیات سنگین** (۳۰ دقیقه‌ای) با نوتیس و دکمهٔ آزادسازی
- صفحهٔ «آثار منتخب» در حالت سبک ۲۰ ردیفی

## تغییرات ۲.۲.۳۵
- **ردیاب کوئری**: بعد از هر Fatal، ۶ کوئری آخر + بزرگ‌ترین کوئری + تعداد کل کوئری‌ها در `wp-content/apex-omega-error.log` نوشته می‌شود
- سقف ۵۱۲MB برای صفحه‌های سنگین پیشخوان (آنالیتیکس / آثار منتخب) هم فعال شد
- همین را نصب کن و اگر خطا داد، همان `apex-omega-error.log` را بفرست — این‌بار مقصر را نام می‌برد

## تغییرات ۲.۲.۳۴
- **لاگ داخلی افزونه** در `wp-content/apex-omega-error.log` + دکمهٔ «دانلود لاگ» در پنل (دیگر لازم نیست debug.log هاست را بفرستی)
- محافظ Fatal حالا خطاهای واقعی (حتی در `class-wpdb.php`) را ثبت می‌کند
- تاریخچه و اسنپ‌شات چانکی سبک شدند (۴۰ ردیف در هر INSERT؛ بدون آرایهٔ چند-هزارتایی)
- شمارش کامنت «آثار منتخب» با یک کوئری برای کل صفحه

## تغییرات ۲.۲.۳۳
- علت واقعی در لاگ هاست: `Allowed memory size … exhausted` در `class-wpdb.php` → افزونه حافظه را تا ۵۱۲MB بالا می‌برد و در ۸۰٪ سقف، عملیات را **قبل از مرگ** متوقف می‌کند
- چانک‌های تنوع‌دهی/همگام‌سازی وزن هم کنترل حافظه دارند؛ چانک بعدی خودکار ادامه می‌دهد
- بارگذاری متن‌های اخیر ۶۰۰ ردیف کوتاه‌شده (قبلاً ۱۰۰۰ متن کامل)
- کارت «ردیاب خطا» مصرف حافظه و سقف را هم نشان می‌دهد

## تغییرات ۲.۲.۳۲
- حذف بار سنگین دیتابیس در افزودن گروهی (شمارش/تاریخچه/آپشن برای هر کامنت) → دیگر Fatal/Timeout نمی‌دهد
- AI در افزودن گروهی پیش‌فرض خاموش + حداکثر ۳ درخواست در هر ریکوئست
- کارت «🩺 ردیاب خطا» در صفحهٔ اتوماسیون: متن دقیق خطا + فایل:خط (بدون نیاز به لاگ هاست)
- صفحات افزونه داخل try/catch → به‌جای صفحهٔ سفید، پیام خطا نمایش داده می‌شود
- ادامهٔ خودکار صف کامنت‌ها بدون از دست دادن پیشرفت

## تغییرات ۲.۲.۳۱
- محافظ Fatal + حالت ایمن خودکار (۳ خطا در ۱۰ دقیقه → ۳۰ دقیقه توقف، سایت سالم می‌ماند)
- تیک خودکارِ زمان ورود به پیشخوان که در `shutdown` اجرا می‌شد و می‌توانست صفحه را بشکند، پیش‌فرض خاموش شد
- افزودن کامنت: سقف ۱۵ پست در هر ریکوئست + بودجهٔ زمانی ۱۵ ثانیه، ادامهٔ خودکار در تیک بعدی
- رفع خطای mbstring (هاست‌های بدون mbstring)
