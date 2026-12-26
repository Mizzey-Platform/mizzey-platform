<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

/**
 * Every sentence the store sends an assistant, in English and in Arabic side by side (FR-033). The language is the one
 * the call names, not the site's, so both are here and neither is looked up in the site's translations.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 1.
 */
final class Words
{
    public const ENGLISH   = 'en';
    public const ARABIC    = 'ar';
    public const LANGUAGES = [self::ENGLISH, self::ARABIC];

    /** What the connection never does (FR-032). */
    public const NEVER = ['never_design', 'never_money', 'never_stock', 'never_delete', 'never_bulk'];

    /** @return array<string,array{0:string,1:string}> */
    public static function all(): array
    {
        return [
            // The tasks.
            'task_what_can_you_do'  => [__('What can you do', 'mizzey-site'), 'ماذا يمكنك أن تفعل'],
            'about_what_can_you_do' => [__('Lists the tasks this account can ask for in the store, the limits, and what is never done.', 'mizzey-site'), 'يعرض المهام المتاحة لهذا الحساب في المتجر، والحدود، وما لا يتم أبدًا.'],

            // "What can you do".
            'can'           => [__('In the store, you can ask for:', 'mizzey-site'), 'يمكنك أن تطلب في المتجر:'],
            'asks_first'    => [__('It shows you the change first and asks for a second yes.', 'mizzey-site'), 'يعرض عليك التغيير أولًا ويطلب موافقة ثانية.'],
            'only_reads'    => [__('These tasks only read. None of them changes anything in the store.', 'mizzey-site'), 'هذه المهام للقراءة فقط، ولا يغيّر أي منها شيئًا في المتجر.'],
            'limits'        => [__('The limits:', 'mizzey-site'), 'الحدود:'],
            /* translators: %1$s: how many calls. */
            'limit_minute'  => [__('Up to %1$s calls a minute.', 'mizzey-site'), 'حتى %1$s طلبًا في الدقيقة.'],
            /* translators: 1: how many calls, 2: how many minutes. */
            'limit_minutes' => [__('Up to %1$s calls in %2$s minutes.', 'mizzey-site'), 'حتى %1$s طلبًا خلال %2$s دقيقة.'],
            /* translators: 1: how many calls, 2: how many hours. */
            'limit_hours'   => [__('Up to %1$s calls in %2$s hours.', 'mizzey-site'), 'حتى %1$s طلبًا خلال %2$s ساعة.'],
            'never'         => [__('Never done here, whoever asks:', 'mizzey-site'), 'ما لا يتم هنا أبدًا، أيًا كان من يطلبه:'],
            'never_design'  => [__('Changing the design, the pages, the code, the settings or the staff accounts.', 'mizzey-site'), 'تغيير التصميم أو الصفحات أو الكود أو الإعدادات أو حسابات الموظفين.'],
            'never_money'   => [__('Making a refund, taking a payment or recording a remittance.', 'mizzey-site'), 'رد مبلغ أو تحصيل دفعة أو تسجيل تحويل.'],
            'never_stock'   => [__('Changing a stock figure or a product code (SKU).', 'mizzey-site'), 'تغيير رقم المخزون أو كود المنتج.'],
            'never_delete'  => [__('Deleting a product: it can only be deleted in the admin.', 'mizzey-site'), 'حذف منتج: الحذف من لوحة التحكم فقط.'],
            'never_bulk'    => [__('Handing over the details of many customers at once.', 'mizzey-site'), 'تسليم بيانات عدد كبير من العملاء دفعة واحدة.'],

            // Around every answer.
            /* translators: %1$s: the reference of the call, like A-20261204-0001. */
            'reference'     => [__('Reference: %1$s', 'mizzey-site'), 'المرجع: %1$s'],
            'cut'           => [__('The answer was too long and was cut here. Ask for less at a time.', 'mizzey-site'), 'كانت الإجابة أطول من المسموح فتوقفت هنا. اطلب جزءًا أصغر في كل مرة.'],
            'instructions'  => [__('This is a store. Use only the tasks listed. Start with what_can_you_do when the person asks what is possible. Set language to ar when the person writes in Arabic. Give the person the reference at the end of each answer when something goes wrong.', 'mizzey-site'), 'هذا متجر. استخدم المهام المعروضة فقط. إذا سأل الشخص عما يمكن فعله فابدأ بمهمة عرض المهام. اختر العربية عندما يكتب الشخص بها. إذا حدث خطأ فأعطه المرجع الموجود في آخر الإجابة.'],

            // Refusals.
            'not_allowed'     => [__('This account is not allowed to use the assistant connection. The store owner can allow it.', 'mizzey-site'), 'هذا الحساب غير مسموح له باستخدام المساعد. يمكن لمالك المتجر السماح له.'],
            'second_step'     => [__('Finish setting up two-step sign-in in the store admin first, then try again.', 'mizzey-site'), 'أكمل أولًا إعداد التحقق بخطوتين في لوحة تحكم المتجر، ثم حاول مرة أخرى.'],
            'outside'         => [__('This is not one of the tasks the connection offers. Ask what it can do to see them.', 'mizzey-site'), 'هذه ليست من المهام المتاحة هنا. اسأل عما يمكن فعله لرؤيتها.'],
            'task_permission' => [__('This account does not have the permission this task needs in the store admin.', 'mizzey-site'), 'هذا الحساب لا يملك الصلاحية التي تحتاجها هذه المهمة في لوحة تحكم المتجر.'],
            'reads_only'      => [__('This key can only read. It cannot change anything in the store.', 'mizzey-site'), 'هذا المفتاح للقراءة فقط، ولا يمكنه تغيير أي شيء في المتجر.'],
            'input'           => [__('The task cannot use what was sent. Check its inputs and try again.', 'mizzey-site'), 'لا يمكن للمهمة استخدام البيانات المرسلة. راجع المدخلات المطلوبة ثم حاول مرة أخرى.'],
            /* translators: %1$d: seconds. */
            'wait_seconds'    => [__('Too many calls. Try again in %1$d seconds.', 'mizzey-site'), 'عدد الطلبات كبير. حاول مرة أخرى بعد %1$d ثانية.'],
            /* translators: %1$d: minutes. */
            'wait_minutes'    => [__('Too many calls. Try again in %1$d minutes.', 'mizzey-site'), 'عدد الطلبات كبير. حاول مرة أخرى بعد %1$d دقيقة.'],
            'not_recorded'    => [__('Nothing was done, because the store could not record the call. Try again later.', 'mizzey-site'), 'لم يتم أي شيء لأن المتجر لم يتمكن من تسجيل الطلب. حاول مرة أخرى لاحقًا.'],
            'failed'          => [__('The store could not finish this. Nothing was changed. Try again later.', 'mizzey-site'), 'لم يتمكن المتجر من إتمام الطلب، ولم يتغير شيء. حاول مرة أخرى لاحقًا.'],
            'failed_change'   => [__('The store could not finish this. Check it in the store admin before you try again: a part of it may have been done.', 'mizzey-site'), 'لم يتمكن المتجر من إتمام الطلب. راجعه في لوحة تحكم المتجر قبل المحاولة مرة أخرى، فقد يكون جزء منه قد تم.'],

            // The door itself.
            'no_key'    => [__('Sign in to the store to use this connection.', 'mizzey-site'), 'سجّل الدخول إلى المتجر لاستخدام المساعد.'],
            'only_post' => [__('This address answers POST requests only.', 'mizzey-site'), 'لا يقبل هذا العنوان هذا النوع من الطلبات.'],
            'https'     => [__('This address answers over HTTPS only.', 'mizzey-site'), 'يعمل هذا العنوان عبر اتصال آمن فقط.'],
            'too_large' => [__('The request is too large.', 'mizzey-site'), 'حجم الطلب أكبر من المسموح.'],
            'origin'    => [__('This address does not answer requests from that site.', 'mizzey-site'), 'لا يقبل هذا العنوان طلبات من ذلك الموقع.'],
            'json'      => [__('The request must be valid JSON.', 'mizzey-site'), 'صيغة الطلب غير صحيحة.'],
            'message'   => [__('The request must be one complete message.', 'mizzey-site'), 'يجب أن يكون الطلب رسالة واحدة مكتملة.'],
            'method'    => [__('Method not found.', 'mizzey-site'), 'الإجراء المطلوب غير موجود.'],
            'revision'  => [__('This version of the protocol is not supported.', 'mizzey-site'), 'هذا الإصدار من البروتوكول غير مدعوم.'],
            'headers'   => [__('The headers of the request do not match its message.', 'mizzey-site'), 'بيانات رأس الطلب لا تطابق محتواه.'],
            'internal'  => [__('The store could not answer. Try again later.', 'mizzey-site'), 'لم يتمكن المتجر من الرد. حاول مرة أخرى لاحقًا.'],
        ];
    }

    /** A sentence with its values in it. */
    public static function say(string $key, string $language, string|int ...$values): string
    {
        $sentence = self::sentence($key, $language);

        return $values === [] ? $sentence : vsprintf($sentence, $values);
    }

    public static function sentence(string $key, string $language): string
    {
        return self::all()[$key][$language === self::ARABIC ? 1 : 0] ?? $key;
    }

    public static function task(string $name, string $language): string
    {
        return self::sentence('task_' . $name, $language);
    }

    public static function about(string $name, string $language): string
    {
        return self::sentence('about_' . $name, $language);
    }

    /** @param array<array-key,mixed> $input */
    public static function language(array $input): string
    {
        return ($input['language'] ?? '') === self::ARABIC ? self::ARABIC : self::ENGLISH;
    }
}
