# Gym Manager Backend

خادم JSON لمنصة إدارة أندية رياضية، مبني باستخدام Laravel 13 وPHP 8.3. قاعدة التطبيق حسب الـSRS هي MySQL، واختبارات التكامل على الجهاز تستخدم MariaDB من XAMPP عبر اتصال Laravel `mysql`. تتوفر اختبارات سريعة بقاعدة SQLite مؤقتة.

- [وثيقة الـSRS المحدّثة](../outputs/Gym_Manager_التقرير_الكامل_المحدّث.pdf)
- [الواجهات المكمّلة في Figma](https://www.figma.com/design/RBW38LFtMZeN2558FjhMvv/Gym-Manager?node-id=107-161) و[الحالات والإجراءات](https://www.figma.com/design/RBW38LFtMZeN2558FjhMvv/Gym-Manager?node-id=111-161)
- [خطة التنفيذ](docs/backend-plan.md) و[عقد HTTP](docs/api.md) و[نتائج التحقق](docs/verification.md)

## تشغيل الخادم محليًا

شغّل خدمة MySQL المناسبة في بيئتك، وأنشئ قاعدة فارغة وحسابًا مخصصًا للتطبيق. املأ إعدادات `DB_*` في `.env`.

```powershell
composer install
Copy-Item .env.example .env # لمجلد عمل جديد فقط
php artisan key:generate
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8017
```

فحص الصحة من `GET /up`. لتعيين أول مشرف، يُنشأ الحساب أولًا ثم يعطى الدور من طرفية الخادم بـ `php artisan gym:grant-admin EMAIL`. تُسجّل العملية في سجل التدقيق. لتشغيل التذكيرات أثناء التطوير استخدم `php artisan schedule:work`، وللتشغيل المباشر استخدم `php artisan gym:send-expiry-reminders`.

## تشغيل الاختبارات

```powershell
php vendor/bin/phpunit
php vendor/bin/pint --test
```

يشغّل PHPUnit اختبارات الذاكرة افتراضيًا. لإعادة الاختبار باستخدام قاعدة عزل مخصصة لبيئة التطوير:

```powershell
$env:DB_CONNECTION = 'mysql'
$env:DB_DATABASE = 'gym_manager_test'
php vendor/bin/phpunit
Remove-Item Env:DB_CONNECTION,Env:DB_DATABASE
```

اختبارات التكامل تعيد إنشاء الجداول في قاعدة الاختبار. مثال الجهاز يستخدم `gym_manager_test`، وهي منفصلة عن بيانات `gym_manager`.

## تكاملات النشر

- [دليل التشغيل التجريبي](docs/staging.md) يشرح تشغيل MySQL وHTTPS والمجدول، وفحص الجاهزية، والنسخ والاسترجاع.
- ربط الدفع التجريبي يدعم صفحة Lahza المستضافة بالشيكل `ILS`. مسار الدفع يرجع 503 حتى تهيئة مفتاح الاختبار. يشرح [دليل التشغيل التجريبي](docs/staging.md) إعداد الإشعارات وخطوات الفحص الخارجي.
- تُرسل استعادة كلمة المرور ودعوة المدرّب من الخادم. يحدد `CLIENT_URL` عنوان الواجهة في البريد. يستخدم Laravel مرسل الذاكرة افتراضيًا. يوضح دليل التشغيل إعداد SMTP2GO مع الاتصال المشفر والتحقق من المرسل.
- يلزم إعداد HTTPS وملفات تعريف الارتباط الآمنة ومجدول الخادم، ثم قياس الأداء والتوافر وتجربة استعادة النسخ الاحتياطية في بيئة مخصصة.
