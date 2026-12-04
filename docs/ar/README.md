# Stepwise

اعرف كل مستخدم واقف فين في رحلة موقعك، ورجّع اللي وقف في النص.

النسخة الإنجليزية: [README.md](../../README.md)

مواقع كتير مش مجرد صفحات، لكنها **رحلة**: المستخدم ينشئ حساب، يكمّل بروفايله، يعمل أول طلب — خطوات محددة ورا بعضها. رحلة بيسجّل مكان كل مستخدم، وبيديك جدول واحد بيرد على ثلاث أسئلة:

1. أنهي خطوات المستخدم **خلّصها**؟
2. أنهي خطوات **بدأها وماكملهاش**؟
3. أنهي خطوات **مابدأهاش أصلاً**؟

وفوق الجدول ده فيه تدفق لإعادة التواصل: زرار واتساب جنب كل مستخدم بيفتح نافذة فيها الاسم والرقم والرسالة، وبقالب جاهز مختار تلقائياً حسب مكان المستخدم — «شجّعه يكمّل» لو عنده خطوة بدأها، و«شجّعه يبدأ» لأول خطوة مابدأهاش. لما تأكد، بيفتح شات واتساب والرسالة جاهزة للإرسال.

واختيارياً، Stepwise تقدر كمان تبعت التذكيرات تلقائياً (مقفول افتراضياً): قواعد زي «بدأ خطوة ومخلصهاش من يومين»، وموافقة ومعالجة STOP، وساعات هدوء وفترات انتظار، وتجربة بدون إرسال، وتاب في البانل، ومزوّدين: Meta WhatsApp Cloud API أو HTTP عام أو log. شوف قسم الإرسال التلقائي تحت.

> **الحالة: v0.6.0 قبل 1.0.** عليها اختبارات آلية (Pest وPHPStan مستوى 8 وPint، وCI على PHP 8.2 لـ8.4 مع Laravel 11 و12). طبقة الإرسال التلقائي متجربة على ردود ميتا/HTTP مزيّفة بس، فجرّبها برقمك وبمزوّد `log` الأول (شوف قايمة المراجعة تحت). الإصدارات الصغيرة قبل 1.0 ممكن تغيّر السلوك؛ شوف [CHANGELOG](../../CHANGELOG.md).

## المتطلبات

- PHP 8.2 أو أحدث
- Laravel 11 أو 12

## التثبيت

```bash
composer require elbanbydev/stepwise
php artisan stepwise:install
```

الأمر `stepwise:install` بينشر `config/stepwise.php` (لو مش موجود) وبيعمل جداول Stepwise. تقدر تشغله تاني في أي وقت، بيطبق بس اللي لسه ماتطبقش.

Stepwise بيسجّل الـ migrations بتاعته بنفسه، فمفيش `vendor:publish` ليهم: أمر النشر العادي `php artisan migrate` بياخدهم برضه. Composer مبيقدرش يشغّل migrations وقت `composer require` (باكيدجات لارافل ملهاش install hook، وتشغيل تغييرات داتابيز من سكريبت Composer مش آمن)، فلازم واحد من الأمرين يتشغل مرة واحدة. لو الجداول ناقصة، اللوحة بترد برسالة واضحة، والـ middleware بتاع التتبع بيسكت بدل ما يوقّع موقعك.

## عرّف الرحلة بتاعتك

في `config/stepwise.php`:

```php
'journeys' => [
    'default' => [
        'label' => 'الرحلة الأساسية',
        'steps' => [
            'account'     => 'إنشاء الحساب',
            'profile'     => 'إكمال الملف الشخصي',
            'first-order' => 'أول طلب',
        ],
    ],
],
```

الخطوات مترتبة. «لم يبدأها» بتتحسب من الترتيب ده: أي خطوة مفيش ليها سجل للمستخدم. تقدر تعرّف أكتر من رحلة (مشتري، بائع، ...) واللوحة بتعرض تاب لكل رحلة.

## تتبّع التقدم

```php
use Stepwise\Facades\Stepwise;

Stepwise::start($user, 'profile');       // المستخدم بدأ الخطوة
Stepwise::complete($user, 'profile');    // المستخدم خلّصها
Stepwise::reset($user, step: 'profile'); // انسَ خطوة واحدة
Stepwise::reset($user);                   // انسَ الرحلة كلها

$summary = Stepwise::progress($user);
$summary->completedSteps;   // ['account']
$summary->startedSteps;     // ['profile']
$summary->notStartedSteps;  // ['first-order']
```

كل التحولات idempotent: بدء خطوة مبدوءة (أو إكمال مكتملة) مبيغيرش حاجة ومبيطلعش حدث. إكمال خطوة مابدأتش بيسجّل التاريخين. الحدثان `Stepwise\Events\StepStarted` و`Stepwise\Events\StepCompleted` بيطلعوا عند التحول الحقيقي بس.

## تتبّع آخر زيارة

فلتر «عدد أيام الغياب» محتاج يعرف آخر مرة كل مستخدم اتشاف فيها. ضيف الـ middleware لمجموعة `web` (و/أو `api`) في `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->appendToGroup('web', [\Stepwise\Http\Middleware\RecordActivity::class]);
})
```

أو بالاسم المختصر `stepwise.activity`. أي طلب من مستخدم مسجّل بيحدّث `last_seen_at`، مع خنق (throttle) من `stepwise.activity.throttle_seconds` (افتراضياً 300) عشان الجلسة النشيطة متكلفش أكتر من كتابة واحدة في الفترة. الزوار غير المسجلين مبيتتبعوش.

## افتح اللوحة

اللوحة مقفولة لحد ما تسمّي صلاحية Gate في `stepwise.panel.gate` (الافتراضي `viewStepwise`) وتعرّفها:

```php
Gate::define('viewStepwise', fn (User $user) => $user->isAdmin());
```

وبعدين افتح `/stepwise` (المسار قابل للتغيير). الجدول بيعرض لكل مستخدم: الاسم، وأعمدة تانية تختارها (`stepwise.user_columns` زي الإيميل والدور)، والأعمدة الثلاثة بتاعة الرحلة كشارات ملونة. الفلتر فوق الجدول معناه «لم يزر الموقع منذ N يوم»:

- **صفر** بيعرض الكل، حتى لواحد سجّل من ثواني.
- **N** بيعرض بس اللي مفيش ليهم زيارة مسجلة في آخر N يوم. اللي ماعملوش أي زيارة بيتحسب من تاريخ التسجيل.

## إعادة التواصل عبر واتساب

كل صف ليه رقم بياخد زرار واتساب. النافذة بتعرض اسم المستخدم، الرقم (بيتحوّل لصيغة wa.me: الرقم المحلي `0107…` بيبقى `20107…` عن طريق `stepwise.whatsapp.default_country_code`)، وقائمة القوالب، ونص الرسالة. التأكيد بيفتح `https://wa.me/<الرقم>?text=<الرسالة>` في تاب جديد — مفيش رسالة بتتبعت غير لما إنسان يدوس إرسال جوه واتساب نفسه.

القوالب بتتدار من `/stepwise/templates`: عنوان + محتوى، وربط اختياري بخطوة معينة في رحلة معينة، وواحد من نوعين:

- **تشجيع على إكمال الخطوة** — بيتختار تلقائياً لما يكون المستخدم بدأ الخطوة دي وماكملهاش.
- **تشجيع على بدء الخطوة** — بيتختار لأول خطوة مابدأهاش، لما المستخدم ماعندوش خطوة في النص.

النافذة بتختار بالقاعدة دي (أحدث قالب مطابق بيكسب) والأدمن يقدر يختار قالب تاني أو يعدّل النص قبل ما يفتح واتساب. القوالب العامة (غير المرتبطة بخطوة) مبتتختارش تلقائياً أبداً.

ظبط `stepwise.phone_attribute` (افتراضياً `phone`) و`stepwise.name_attribute` (افتراضياً `name`) على موديل المستخدم بتاعك. ولو كتبت `{name}` جوه نص القالب، بتتبدل باسم المستخدم لما النافذة تملأ الرسالة.

## تتبّع المتابعة

لما يكون أكتر من واحد معاهم صلاحية المتابعة، محدش المفروض يبعت لنفس المستخدم مرتين. عشان كده رحلة بيسجّل كل متابعة لحظة ما الأدمن يأكد نافذة الواتساب: مين بعت، إمتى، نص الرسالة بالظبط، والموضوع (عنوان القالب بيتسجّل كـ snapshot، فالسجل بيفضل سليم حتى لو القالب اتعدّل أو اتمسح).

عمود **آخر متابعة** جنب **آخر زيارة** في الجدول، وزرار **(i)** في كل صف بيفتح نافذة سجل كامل: كل رسالة اتبعتت للمستخدم ده، الأحدث الأول. التسجيل بيحصل على أساس best-effort ولا يمنع فتح واتساب أبداً. ظبط `stepwise.follow_up.confirm_sent` على `false` لو عاوز تتخطى خطوة التأكيد: فتح واتساب وقتها بيسجّل المتابعة «اتبعتت» على طول.

فتح واتساب مش معناه إن الرسالة اتبعتت. السجل بيبدأ "غير مؤكد"، ولما الأدمن يرجع النافذة بتسأله "بعتّها فعلاً؟" (وممكن يصحح النص). المتابعات المؤكدة بس هي اللي بتتحسب "آخر متابعة" وبتطلّع تحذير "اتابع قريب". المسودات اللي اتساب بتفضل في السجل بعلامة "ماتبعتتش".

## تنضيف البيانات

لما التطبيق يمسح مستخدم، امسح بيانات رحلته كمان:

```php
Stepwise::forget($user);   // بيمسح سجلات التقدم وآخر زيارة
```

## تقرير Artisan

```bash
php artisan stepwise:report            # كل الرحلات
php artisan stepwise:report onboarding # رحلة واحدة
```

بيطبع لكل خطوة: كام مستخدم خلّصها، وكام بدأها وماكملهاش، وكام مابدأهاش أصلاً.

## الاختبارات

```bash
composer check   # pint --test, phpstan level 8, pest
```

## الترقية من Rehla

Stepwise كان اسمه Rehla لحد v0.5.0. لو كنت منزّل `elbanbydev/rehla`، شوف جدول تغيير الأسماء في [CHANGELOG](../../CHANGELOG.md#v060---2026-12-04). باختصار: `composer remove elbanbydev/rehla && composer require elbanbydev/stepwise`، وغيّر اسم `config/rehla.php` لـ `config/stepwise.php`، وبدّل `Rehla\` بـ `Stepwise\` و`REHLA_*` بـ `STEPWISE_*` والـ Gate من `viewRehla` لـ `viewStepwise`، وحدّث رابط الـ webhook في ميتا، وبعدين `php artisan migrate` (الجداول بتتغيّر أسماؤها والبيانات بتفضل).

## الترخيص

MIT. شوف [LICENSE.md](../../LICENSE.md).


## الإرسال التلقائي على واتساب (اختياري)

المتابعة اليدوية زي ما هي. الإرسال التلقائي طبقة منفصلة واختيارية و**مقفولة افتراضياً**. كل إعداد موجود في `config/stepwise.php` والـ env الأول، وإظهار أي حاجة منها في البانل قرارك أنت.

```env
STEPWISE_AUTOMATION_ENABLED=true
STEPWISE_AUTOMATION_PROVIDER=log      # log (تجريبي), meta, http, أو بتاعك
STEPWISE_META_PHONE_NUMBER_ID=...
STEPWISE_META_ACCESS_TOKEN=...
STEPWISE_META_VERIFY_TOKEN=...        # للـ webhook
STEPWISE_META_APP_SECRET=...
```

مقدّمو الخدمة (`stepwise.automation.providers`):
- `log`: تجربة. بيسجّل الرسالة في اللوج ومبيبعتش حاجة. سجلاته بتتعلّم "تجريبي" ومبتتحسبش متابعة حقيقية. ابدأ بيه.
- `meta`: واجهة WhatsApp Business Cloud. برّه نافذة الـ24 ساعة ميتا بتقبل قوالب معتمدة بس، فالرسائل التلقائية محتاجة اسم قالب. النص الحر بيشتغل جوه النافذة بس. ميتا بتحاسب على كل رسالة حسب الفئة، وأنت بتدفع لميتا مش لـ Stepwise.
- `http`: أي خدمة بتقبل طلب HTTP. الـ body مصفوفة في الكونفيج فيها `{phone}` و`{message}` و`{template}` و`{language}` و`{idempotency_key}`. HTTPS بس، والعناوين الخاصة والـ loopback مرفوضة إلا لو قفلت ده للتطوير.
- بتاعك: `app(Stepwise\Automation\ProviderManager::class)->extend('acme', fn (array $config) => new AcmeProvider(...))` وبعدين `'driver' => 'acme'` في الكونفيج.

الإرسال بيشتغل على الـ queue بتاعك (`stepwise.automation.queue`)، فلازم يكون عندك queue worker شغال. الأعطال المؤقتة (timeout أو 429 أو 5xx) بتتعاد بالمهل في `stepwise.automation.retry.backoff_seconds` (بالثواني: 60 = دقيقة، 3600 = ساعة)، والدائمة بتتعلّم فاشلة مع سبب المزوّد. كل إرسال تلقائي بيتسجّل في نفس سجل المتابعات زي اليدوي وعليه علامة "تلقائي".

الموافقة الأول. افتراضياً Stepwise بتبعت للمستخدمين اللي وافقوا بس (`stepwise.consent.required`). وميتا كمان بتشترط الموافقة: https://developers.facebook.com/docs/whatsapp/overview/getting-opt-in/

```php
Stepwise::consent()->optIn($user, 'signup_form', 'ticked the box');
Stepwise::consent()->optOut($user);        // وكمان بيلغي الرسائل التلقائية الواقفة في الطابور
```

مصدر الموافقة (`stepwise.consent.source`): `table` (النداءات اللي فوق، آخر قرار هو المعتمد والتاريخ محفوظ)، أو `attribute` (عمود أو accessor قيمته صحيحة، اسمه في `attribute`)، أو `resolver` (كلاس بيطبّق `Stepwise\Contracts\ConsentResolver`). أي إيقاف متسجّل عن طريق Stepwise بيمنع الإرسال مهما كان المصدر. خلّي `required` بـ `false` بس لو بتجمع الموافقة من مكان تاني. و`Stepwise::forget($user)` بيمسح تاريخ الموافقة كمان.

الـ webhook (حالة التسليم وردود STOP). بيتسجّل بس لما الـ meta يكون عنده `STEPWISE_META_VERIFY_TOKEN` و`STEPWISE_META_APP_SECRET`. وجّه ميتا على `https://your-app/stepwise/webhooks/meta` (`stepwise.webhooks.path` و`stepwise.webhooks.middleware`). أي طلب من غير `X-Hub-Signature-256` صحيح بيترفض. حالات التسليم بتتحرك لقدّام بس (sent ثم delivered ثم read)، والفشل بيتسجّل مع سبب ميتا. المستخدم اللي يرد بكلمة إيقاف (`stepwise.webhooks.stop_keywords`، عربي وإنجليزي افتراضياً، لازم الرسالة كلها تطابق، وأشكال الهمزة متساوية) بيتعمله إيقاف. و`start_keywords` و`stop_reply` / `start_reply` اختيارية وكلها في الكونفيج. مطابقة الرقم بمستخدم محتاجة `stepwise.phone_attribute` يكون عمود حقيقي. مرجع ميتا: https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/messages/

في البانل المستخدمين اللي عملوا إيقاف عليهم علامة "أوقف الرسائل"، والمودال بيطلب تأكيد صريح قبل رسالة يدوية ليهم.


### القواعد والمحرّك

القواعد بتحدد مين ياخد أنهي رسالة وإمتى. عرّفها في `stepwise.automation.rules` (في الكود، متاحة دايماً) أو في جدول `stepwise_automation_rules` (بتتدار من تاب الأتمتة في البانل). الاتنين بيشتغلوا مع بعض.

```php
'rules' => [
    'stuck-profile' => [
        'journey' => 'default',
        'step' => 'profile',                          // اختياري؛ من غيره = الخطوة المستحقة عليه
        'condition' => 'step_started_not_finished_for',
        'after_days' => 2,                            // أو after_hours / after_weeks
        'message' => 'أهلاً {name}، كمّل "{step}" في {journey}',   // أو 'template_id' => 3
        'max_sends_per_user' => 1,
        // ميتا: اسم القالب المعتمد؛ params أسماء المتغيرات اللي بتملا {{1}} و{{2}}
        // 'provider_template' => ['name' => 'nudge_v1', 'language' => 'ar', 'params' => ['name', 'step']],
    ],
],
```

الشروط: `inactive_for` (مدخلش المدة دي)، و`step_not_started_for` (الخطوة المستحقة عليه لسه مبدأهاش، من آخر خطوة خلصها أو من التسجيل)، و`step_started_not_finished_for`. المتغيرات: `{name}` و`{step}` و`{journey}` و`{days_inactive}`.

شغّله من الـscheduler (كل 5 لـ15 دقيقة) وابدأ بتجربة:

```php
Schedule::command('stepwise:automate')->everyTenMinutes();
```
```bash
php artisan stepwise:automate --dry-run     # مين هيتبعتله ومين اتخطّى وليه
php artisan stepwise:automate --rule=stuck-profile
```

الحمايات بالترتيب، وكل تخطّي بيتعدّ بسببه: رقم صالح، الموافقة (ومفيش إيقاف)، ساعات الهدوء، فترة الانتظار، قفل اليدوي، مستني في الطابور، أقصى عدد رسائل للمستخدم، وبعدين الحدود العامة. كلها في `stepwise.automation`: `quiet_hours` (الافتراضي 21:00 لـ09:00 بتوقيت التطبيق، وعمود توقيت لكل مستخدم اختياري)، و`cooldown_hours` (72، أو لكل قاعدة)، و`manual_lock_hours` (2: مسودة واتساب مفتوحة عند أدمن بتوقّف الأتمتة)، و`limits` (`per_hour` و`per_day` و`per_run`؛ 0 بيقفل الحد). قبل الإرسال مباشرة، الـjob بيلغي الرسالة لو أدمن بعت للمستخدم يدوي في الوقت ده.

في البانل تاب **الأتمتة**: قواعد من الداتابيز (إضافة وتعديل وتشغيل وإيقاف وحذف)، وقواعد الكونفيج (للقراءة بس)، ومعاينة تجريبية لكل قاعدة (مين هيتبعتله دلوقتي ومين اتخطّى وليه)، وآخر 50 رسالة تلقائية مع حالة التسليم. اختياري: خلّي `stepwise.panel.automation_tab` بـ `false` عشان تخفيه وتقفل مساراته. وكل اللي بيعمله ممكن من الكونفيج و`stepwise:automate`.

### قبل المستخدمين الحقيقيين (قايمة مراجعة)

1. ابدأ بـ `STEPWISE_AUTOMATION_PROVIDER=log` و`php artisan stepwise:automate --dry-run`، واقرا المعاينة في تاب الأتمتة.
2. اجمع الموافقة (`Stepwise::consent()->optIn($user)` لما المستخدم يوافق)، وسيب `stepwise.consent.required` شغّال.
3. اعمل قوالب ميتا واعتمدها من Meta Business Manager، واربطها بـ `provider_template`.
4. فعّل الـ webhook (verify token وapp secret) عشان ردود STOP وحالة التسليم تشتغل، وجرّبه برقم بتاعك.
5. شغّل queue worker والـ scheduler (`stepwise:automate` كل 5 لـ15 دقيقة).
6. ابعت لرقمك الأول بقاعدة محدودة بـ `limits.per_run`.
7. اختياري: `stepwise.automation.retention_days` مع `Schedule::command('stepwise:prune')->daily()` لمسح الصفوف التلقائية القديمة. والرسائل الواقفة في الطابور ومشتغلتش بتتلغي بعد `stale_queued_hours` (24).
