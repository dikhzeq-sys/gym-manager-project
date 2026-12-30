# Gym Manager

منصة ويب عربية لإدارة عدة نوادٍ رياضية. يشمل المستودع خادم Laravel، ويحتفظ بمتطلبات المشروع ومواد التصميم ونموذج الواجهات لربطها بالخادم.

| المجلد | المحتوى |
| --- | --- |
| [Gym-Manager-Backend](Gym-Manager-Backend/README.md) | تطبيق Laravel وواجهات JSON وترحيلات قاعدة البيانات والاختبارات |
| [Gym-Manager](Gym-Manager/README.md) | الخطة المعمارية، مصفوفة تتبع المتطلبات، وقواعد العمل مع الوكيل البرمجي |
| [outputs](outputs/) | التقرير الكامل وملخص الـSRS والنموذج المحلي |
| [design](design/) | نسخ قابلة للاستيراد في Figma من مجموعات الشاشات المكمّلة |

## تشغيل الباك إند

من مجلد `Gym-Manager-Backend`، ثبّت اعتماديات Composer، انسخ `.env.example` إلى `.env` لمرة واحدة، واملأ بيانات قاعدة MySQL المحلية. استخدم PHP 8.3 مع امتداد PDO MySQL.

```shell
composer install
php artisan key:generate
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8017
php vendor/bin/phpunit
```

## الحالة الحالية

- اختبارات الباك إند اجتازت 15 حالة و209 تحققات على SQLite وMariaDB. التفاصيل في [نتائج التحقق](Gym-Manager-Backend/docs/verification.md) و[عقد API](Gym-Manager-Backend/docs/api.md).
- [النموذج المحلي](outputs/Gym_Manager_Local/index.html) يعمل ببيانات عرض. شاشات الإنتاج تحتاج الربط بالخادم، وتكامل الدفع والبريد يحتاج إعداد مزوّدين.
- [التقرير النهائي](outputs/Gym_Manager_التقرير_الكامل_المحدّث.pdf) و[ملف Figma](https://www.figma.com/design/RBW38LFtMZeN2558FjhMvv/Gym-Manager?node-id=107-161) هما مرجع المتطلبات والتصميم.
