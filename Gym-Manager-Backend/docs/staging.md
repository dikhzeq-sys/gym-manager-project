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

على Windows يمكن ضبط `NODE_EXTRA_CA_CERTS` لمسار الشهادة المحلية وتشغيل `node ops/staging/load-check.cjs`. راجع فحص قواعد البيانات والبريد وتنسيق الكود من [GitHub Actions](https://github.com/dikhzeq-sys/gym-manager-project/actions/workflows/backend.yml).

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

## الدفع التجريبي

استخدم [حساب Lahza](https://dashboard.lahza.io/register) في وضع الاختبار، واحفظ مفتاح `sk_test_` في `LAHZA_TEST_SECRET_KEY` داخل ملف البيئة الخاص. جهّز باقة تجريبية بعملة `ILS` ومبلغ بالأغورات. في لوحة Lahza سجّل عنوان HTTPS المنتهي بـ `/api/v1/payment-webhook` ضمن إعدادات الاختبار. يمكن تحديد `LAHZA_TEST_CALLBACK_URL` بعنوان صفحة نتيجة الدفع في الواجهة عند توفرها.

نفّذ طلب اشتراك ببيانات اصطناعية ثم استخدم [بطاقات Lahza الاختبارية](https://docs.lahza.io/payments/test-payments). تحقّق من نجاح محاولة وإصدار إيصال واحد، ومن بقاء الاشتراك دون تفعيل عند رفض محاولة. يستعلم `payment-reconcile` عن محاولة العضو عند الرجوع من صفحة الدفع أو عند بقاء الحالة معلّقة. احتفظ بإثبات وصول الإشعار إلى الخادم ونتيجة الاختبار دون تخزين مفاتيح أو بيانات بطاقات.

## البريد التجريبي

يتطلب [SMTP2GO Free](https://www.smtp2go.com/pricing/) حسابًا مفعلًا ومُرسلًا موثّقًا. أضف بريد المشروع ضمن [Single Sender Emails](https://support.smtp2go.com/hc/en-gb/articles/9150216032537-Verified-Senders-Sender-Domain-vs-Single-Sender-Emails)، وولّد بيانات اعتماد مخصصة من SMTP Users. اضبط القيم التالية في ملف البيئة الخاص.

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=mail.smtp2go.com
MAIL_PORT=2525
MAIL_REQUIRE_TLS=true
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
```

حدّد `CLIENT_URL` لنطاق الواجهة المعتمد عند فحص الروابط. تحقّق من وصول رسالتي الاستعادة والدعوة إلى بريد اختبار مخوّل ومن صحة الروابط. افحص سجل النشاط إذا رفض مزوّد البريد الرسالة.

## النشر الخارجي

خيار البيئة الأكاديمية هو [Azure for Students](https://azure.microsoft.com/en-us/free/students/)، بعد التحقق من أهلية البريد الجامعي. يمكن تشغيل حاويات Laravel وMySQL والمجدول على VM بنظام Linux. تقيّد موارد البيئة بعرض الطلاب وحصصه مع إبقاء حد الإنفاق مفعّلًا. عرض الحوسبة المجاني محدود المدة والحصص. تحقّق من تكلفة القرص وعنوان IP والتخزين والمراقبة في لوحة التسعير قبل التخصيص.

- للدومين الفعلي حدّد STAGING_HOST وAPP_URL، واضبط DNS ووجّه المنفذين 80 و443 لخادم Caddy. أبق MySQL على شبكة الحاويات الداخلية وقيّد SSH.
- فعّل جدولة النسخ اليومية كما في قسم النسخ والاسترجاع، واحفظ نسخة إضافية في مساحة خاصة منفصلة ضمن حصة التخزين المجانية. شغّل تجربة الاسترجاع بعد أول نسخة.
- راقب `/ready` من خارج الخادم ودوّن وقت بدء الرصد. احسب التوافر الشهري وقارنه بهدف الـSRS البالغ 99.5%. افحص سجلات الأخطاء والنسخ والمجدول بعد النشر.
