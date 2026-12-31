# عقد HTTP للخادم

تعمل المسارات تحت `/api/v1`. يرسل العميل `Accept: application/json`. التطبيق يُستخدم من نفس الأصل. للحصول على ملفات الجلسة وCSRF يُطلب `GET /csrf` أولًا، ثم تُرسل قيمة `XSRF-TOKEN` في `X-XSRF-TOKEN` مع ملفات الارتباط عند الطلبات التي تغيّر البيانات. ويُقرأ الرمز المحدّث من ملف الارتباط بعد الدخول أو الخروج.

| الدور | المسارات |
| --- | --- |
| عام | GET clubs, clubs/{club}, clubs/{club}/plans, clubs/{club}/slots. قائمة النوادي تقبل q وcity وdistrict، أو latitude وlongitude للترتيب حسب القرب. استخدام المدينة يغطي رفض إذن الموقع. |
| حساب | POST register, login, logout, forgot-password, reset-password. GET/PATCH me. تعديل البريد يتطلب كلمة المرور الحالية. يعرض الملف صلاحيات الأندية بحقل club_roles. |
| عضو | GET/POST bookings، POST bookings/{booking}/cancel. الإنشاء يتوقع slot_id. تعارض السعة 409 مع alternatives. |
| اشتراك | GET/POST subscriptions، POST subscriptions/{subscription}/checkout، GET subscriptions/{subscription}/payment-status، POST subscriptions/{subscription}/payment-reconcile. الإنشاء يطلب plan_id وترويسة Idempotency-Key. GET payments, payments/{payment}/receipt. |
| حضور وتنبيهات | POST subscriptions/{subscription}/attendance-token، GET attendance وnotifications، PATCH notifications/{notification}/read. |
| مالك النادي | POST owner/club-requests. GET owner/clubs. تحت owner/clubs/{club} تتوفر بيانات النادي وإدارته وslots وbookings وplans وpayments وsubscriptions وmembers وtrainers وtrainer-invitations وassignments وattendance. التفاصيل الدقيقة في عرض المسارات عبر Artisan. |
| مدرّب | POST trainer/invitations/accept برمز الدعوة، GET trainer/assignments وtrainer/sessions ضمن الإسناد الفعّال. |
| مشرف | GET admin/clubs وadmin/users وadmin/metrics، PATCH admin/clubs/{club} وadmin/users/{user}. |
| أدوات | POST tools/calories بالقيم age وweight وheight وsex وactivity وgoal. GET tools/assistant/questions، POST tools/assistant بقيمة question. |
| بوابة دفع | POST payment-webhook يصل من مزوّد الدفع. يقبل الحدث بعد تحقق المهايئ من مصدره، ويطابق المرجع والعملة والمبلغ قبل أي تفعيل. |

تُقرأ الأوقات بصيغة ISO 8601. قيم التاريخ الصادرة من قوائم قاعدة البيانات دون إزاحة هي UTC. حين تُرسل مواعيد النادي بدون إزاحة، يعاملها الخادم كتوقيت النادي ثم يحفظها UTC. تعرض الردود الحالات الآلية مثل `pending_payment` و`active` و`scheduled`، وعلى الواجهة ربطها بالتسميات العربية الموجودة في Figma.

المبالغ المالية أعداد صحيحة من الوحدة الفرعية للعملة `amount_minor`. الحالة 422 تعيد أخطاء الحقول، 401 تدل على الحاجة للجلسة، 403 على غياب الصلاحية، و409 على تعارض حالة العملية. يعيد الخادم القوائم بصفحات مع كائنات في `data`.

يعرض `payment-status` حالة الاشتراك وآخر محاولة دفع، أو المحاولة التي أصدرت الإيصال بعد التأكيد. تكون `payment` فارغة قبل إنشاء المحاولة. عند انقطاع المزوّد يرجع checkout حالة 503 مع `gateway_unavailable` ويعيد استخدام مرجع المحاولة المعلقة عند التكرار. عند تعطل SMTP ترجع دعوة المدرّب 503 مع `mail_unavailable`. يرجع طلب الاستعادة 202 بصيغة موحدة.

يطلب العضو صاحب الاشتراك `payment-reconcile` بعد الرجوع من صفحة الدفع أو عند بقاء المحاولة معلّقة. يستعلم الخادم من Lahza بالمرجع المسجل محليًا ويطابق المبلغ والعملة قبل تحديث الحالة وفق نتيجة المزوّد. الرد بنفس بنية `payment-status`.

تعرض قائمة أعضاء النادي حالة حساب المنصة في `status` وحالة العضو في النادي في `club_status`. يُحدّث مسار إدارة العضو حالة النادي، ويقبل العضو المسجّل في النادي أو الذي له اشتراك مدفوع فيه.

رمز الحضور قيمة معتمة يعرضها تطبيق العميل كـQR لمدة 60 ثانية. لا يعرض API قيمة الرمز في سجلات المسح. صلاحية دعوة المدرب 72 ساعة، وهي قيمة تنفيذية اعتمدت للبيئة المحلية. يقبل رمز الدعوة حسابًا مسجلًا بالبريد المرسل إليه.
