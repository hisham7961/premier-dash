/*
 * What the pages outside the shell say, each phrase in both languages.
 *
 * They have words of their own so that somebody who was only sent a link is not sent the dictionary
 * of the whole center, which is a megabyte and names everything in it. A phrase with a count in it
 * has a form for each case its language tells apart.
 */
export default {
    frame: {
        languages: { en: 'Language', ar: 'اللغة' },
        waiting: { en: 'One moment', ar: 'لحظة من فضلك' },
        retry: { en: 'Try again', ar: 'إعادة المحاولة' },
        unreached: {
            en: 'The page could not reach the server. Check your connection and try again.',
            ar: 'لم تصل الصفحة إلى الخادم. تحقق من اتصالك ثم أعد المحاولة.',
        },
        failed: {
            en: 'Something went wrong here, and not with your link. Try again in a moment.',
            ar: 'حدث خلل هنا، ورابطك سليم. أعد المحاولة بعد قليل.',
        },
        tooOften: {
            en: 'This was tried too often in a short time. Wait a minute, then try again.',
            ar: 'تكررت المحاولة كثيراً في وقت قصير. انتظر دقيقة ثم أعد المحاولة.',
        },
        halfALink: {
            en: 'Only the first part of the link arrived here. Open it again from the message it came in, or copy the whole of it.',
            ar: 'لم يصل إلى هنا إلا أول الرابط. افتحه من جديد من الرسالة التي جاء فيها، أو انسخه كاملاً.',
        },
    },

    invitation: {
        title: { en: 'Your invitation', ar: 'دعوتك' },
        lead: {
            en: '{name}, choose the password you will sign in with. Nobody can use this account before that.',
            ar: '{name}، اختر كلمة المرور التي ستدخل بها. لا يستطيع أحد استخدام هذا الحساب قبل ذلك.',
        },
        signsInAs: { en: 'You sign in as', ar: 'اسم الدخول' },
        until: { en: 'The link works once, until {when}.', ar: 'يعمل الرابط مرة واحدة، وحتى {when}.' },
        password: { en: 'New password', ar: 'كلمة المرور الجديدة' },
        again: { en: 'The same password again', ar: 'كلمة المرور نفسها مرة أخرى' },
        show: { en: 'Show what I type', ar: 'إظهار ما أكتب' },
        atLeast: {
            en: { one: 'At least 1 character', other: 'At least {n} characters' },
            ar: {
                one: 'حرف واحد على الأقل', two: 'حرفان على الأقل', few: '{n} أحرف على الأقل',
                many: '{n} حرفاً على الأقل', other: '{n} حرف على الأقل',
            },
        },
        with: { en: '{length}, and among them {parts}', ar: '{length}، ومنها {parts}' },
        require_letters: { en: 'a letter', ar: 'حرف هجائي' },
        require_mixed_case: { en: 'a capital and a small letter', ar: 'حرف لاتيني كبير وآخر صغير' },
        require_numbers: { en: 'a digit', ar: 'رقم' },
        require_symbols: { en: 'a symbol', ar: 'رمز' },
        different: { en: 'This is not the same as the first one. Type it again.', ar: 'هذه تختلف عن الأولى. اكتبها من جديد.' },
        send: { en: 'Set the password', ar: 'تعيين كلمة المرور' },
        signIn: { en: 'Go to sign-in', ar: 'إلى صفحة الدخول' },
    },

    room: {
        title: { en: 'Shared documents', ar: 'مستندات مشتركة' },
        sharedBy: { en: 'Shared by', ar: 'الجهة المُشارِكة' },
        sharedWith: { en: 'Shared with', ar: 'الجهة المستلمة' },
        holder: { en: 'This link is for', ar: 'صاحب الرابط' },
        purpose: { en: 'What for', ar: 'الغرض' },
        closes: { en: 'Open until', ar: 'مفتوحة حتى' },
        before: { en: 'Before you open anything', ar: 'قبل أن تفتح شيئاً' },
        papers: { en: 'Documents', ar: 'المستندات' },
        empty: { en: 'There is no document in this room yet.', ar: 'لا يوجد مستند في هذه الغرفة بعد.' },
        version: { en: 'Version {version}', ar: 'الإصدار {version}' },
        dated: { en: 'Dated {date}', ar: 'بتاريخ {date}' },
        left: {
            en: { one: '1 copy left to save', other: '{n} copies left to save' },
            ar: {
                zero: 'لم تبقَ نسخ للحفظ', one: 'بقيت نسخة واحدة للحفظ', two: 'بقيت نسختان للحفظ', few: 'بقيت {n} نسخ للحفظ',
                many: 'بقيت {n} نسخة للحفظ', other: 'بقيت {n} نسخة للحفظ',
            },
        },
        noneLeft: { en: 'No copies left to save', ar: 'لم تبقَ نسخ للحفظ' },
        shut: { en: 'Cannot be opened now', ar: 'لا يمكن فتحه الآن' },
        read: { en: 'Read', ar: 'قراءة' },
        save: { en: 'Save a copy', ar: 'حفظ نسخة' },
        about: { en: '{act}: {title}', ar: '{act}: {title}' },
        stamping: { en: 'Your name is being put on this copy', ar: 'يوضع اسمك على هذه النسخة' },
        saved: { en: 'Saved as {name}', ar: 'حُفظ باسم {name}' },
        back: { en: 'Back to the documents', ar: 'العودة إلى المستندات' },
        print: { en: 'Print', ar: 'طباعة' },
        apart: { en: 'Open in a tab of its own', ar: 'فتح في نافذة مستقلة' },
        firstPageOnly: {
            en: 'Some phones draw only the first page here. The whole document opens in a tab of its own.',
            ar: 'تعرض بعض الهواتف هنا الصفحة الأولى وحدها. يُفتح المستند كاملاً في نافذة مستقلة.',
        },
        noViewer: {
            en: 'This browser cannot show a PDF inside a page. Open your link in a browser on a computer to read the document.',
            ar: 'لا يستطيع هذا المتصفح عرض ملف PDF داخل الصفحة. افتح رابطك في متصفح على حاسوب لقراءة المستند.',
        },
        noViewerApart: {
            en: 'This browser cannot show a PDF inside a page. Open it in a tab of its own.',
            ar: 'لا يستطيع هذا المتصفح عرض ملف PDF داخل الصفحة. افتحه في نافذة مستقلة.',
        },
        printApart: {
            en: 'This browser does not let the page print it. Open it in a tab of its own and print it there.',
            ar: 'لا يتيح هذا المتصفح للصفحة أن تطبعه. افتحه في نافذة مستقلة واطبعه منها.',
        },
    },
};
