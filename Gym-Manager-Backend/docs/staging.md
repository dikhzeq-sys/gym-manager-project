# تشغيل الباك إند في بيئة تجريبية

## تشغيل محلي

تحتاج Docker مع Compose v2 أو أحدث، Bash، وأداة gzip. شغّل الأوامر من مجلد الباك إند.

```bash
cp ops/staging/staging.env.example .env.staging
```

املأ قيم APP_KEY وDB_PASSWORD وDB_ROOT_PASSWORD في ملف البيئة بقيم خاصة بالبيئة. أنشئ APP_KEY مرة واحدة باستخدام `php artisan key:generate --show` من نسخة محلية مجهزة. احتفظ بالمفتاح عند إعادة النشر لحماية إمكانية قراءة البيانات المشفرة. ملف البيئة مستبعد من Git.

```bash
docker compose --env-file .env.staging -f ops/staging/compose.yml config --quiet
docker compose --env-file .env.staging -f ops/staging/compose.yml up -d --build
docker compose --env-file .env.staging -f ops/staging/compose.yml ps -a
```

ينتظر تشغيل الترحيلات جاهزية MySQL 8.4. يبدأ PHP-FPM والمجدول بعد نجاح الترحيلات. ينشر Caddy المنفذين 18080 و18443 على loopback افتراضيًا. سجلات Laravel في stderr، ويعمل فيه APP_DEBUG=false وتشفير الجلسات وملفات تعريف الارتباط الآمنة.

## التحقق والقياس

`GET /up` يقيس إتاحة التطبيق و`GET /ready` يقيس الوصول إلى قاعدة البيانات ووجود جدول الحسابات. يرجع readiness حالة 503 عامة عند تعذر الوصول أو نقص المخطط. استخدم شهادة الجذر المحلية الخاصة بحاوية Caddy في الاختبارات المحلية، دون إضافتها إلى مخزن ثقة النظام.

```bash
docker compose --env-file .env.staging -f ops/staging/compose.yml cp web:/data/caddy/pki/authorities/local/root.crt /tmp/gym-caddy-ca.crt
curl --cacert /tmp/gym-caddy-ca.crt https://localhost:18443/ready
NODE_EXTRA_CA_CERTS=/tmp/gym-caddy-ca.crt node ops/staging/load-check.cjs
```

يشغّل الفحص 50 طلبًا متزامنًا في كل جولة ويحسب p95 لاستجابة دليل الأندية. يوثّق هذا قياسًا للـAPI في البيئة المختبرة. اختبار AT-10 في بيئة النشر يحتاج بيانات ممثلة للحجم المتوقع، وقياس توافر موثق خلال التشغيل.

على Windows يمكن ضبط `NODE_EXTRA_CA_CERTS` لمسار الشهادة المحلية وتشغيل `node ops/staging/load-check.cjs`. راجع فحص قواعد البيانات والبريد وتنسيق الكود من [GitHub Actions](https://github.com/dikhzeq-sys/gym-manager/actions/workflows/backend.yml).

## النسخ والاسترجاع

شغّل النسخ كل يوم من مجدول الخادم بحساب تشغيل مخوّل، واحفظ الملفات على مساحة محمية خارج الحاوية. يكتب السكربت ملفًا مضغوطًا بصلاحيات مقيدة، ويتحقق من سلامة الأرشيف قبل نشره. جدولة المهمة ومراقبة نتيجتها وتحديد تخزين النسخة خارج الخادم تتبع بيئة الاستضافة.

مثال مدخل cron على خادم Linux بعد تحديد المسارات وحساب التشغيل:

```cron
0 2 * * * /usr/bin/bash /srv/gym-manager/Gym-Manager-Backend/ops/staging/backup.sh /srv/private/gym-staging.env /srv/private/gym-backups
```

```bash
bash ops/staging/backup.sh .env.staging /srv/private/gym-backups
bash ops/staging/restore-test.sh /srv/private/gym-backups/اسم-النسخة.sql.gz
```

الاستعادة التجريبية تنشئ حاوية MySQL مؤقتة معزولة عن الشبكة وتفحص الترحيلات وعدد سجلات المستخدمين. أعدها دوريًا وقارن النتائج مع سجل النسخة. هدف الـSRS هو استعادة خلال أربع ساعات وخسارة بيانات لا تتجاوز 24 ساعة.

## قبل تفعيل الوصول الخارجي

- للدومين الفعلي حدّد STAGING_HOST وAPP_URL، واضبط DNS ووجّه المنفذين 80 و443 لخادم Caddy. اربط الوصول وسياسة الجدار الناري بالبيئة التجريبية التي يعتمدها الفريق.
- للبريد حدّد CLIENT_URL واضبط MAIL_MAILER=smtp وإعدادات المرسل والمضيف والمنفذ وTLS والمصادقة، ثم افحص تسليم رسالتي الاستعادة والدعوة. قالب التطوير يستخدم ذاكرة Laravel.
- للدفع يحدد الفريق المزوّد والعملة وحساب التجربة. تُنفّذ وصلة Gateway المخصصة للمزوّد، ويُسجّل عنوان HTTPS لمسار /api/v1/payment-webhook ويُفحص مصدر الحدث والمبلغ والتكرار. مسار الدفع يرجع 503 قبل تهيئة المزوّد.
- راقب `/ready` وسجلات الأخطاء ونتائج النسخ والمجدول. يبدأ قياس التوافر الشهري عند توفير الاستضافة.
