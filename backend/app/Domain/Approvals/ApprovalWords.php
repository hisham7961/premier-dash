<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

/**
 * What the gate's own refusals say to the person who was refused.
 *
 * Kept with the gate, so the same refusal reads the same wherever somebody meets it. Whatever is
 * being approved adds the sentences for its own.
 */
final class ApprovalWords
{
    /** @var array<string, array{0: string, 1: string}> code => [English, Arabic] */
    public const SENTENCES = [
        'unknown:approval' => ['There is no such request.', 'لا يوجد طلب بهذا المعرّف.'],
        'unknown:operation' => ['That is not something this platform asks approval for.', 'هذا ليس مما يُطلب له اعتماد في هذه المنصة.'],
        'unknown:legal_entity' => ['There is no such legal entity, or it is not yours to act for.', 'لا يوجد كيان قانوني بهذا المعرّف، أو لا يحق لك التصرف باسمه.'],
        'unknown:consolidation_group' => ['There is no such group, or not every company in it is yours to act for.', 'لا توجد مجموعة بهذا المعرّف، أو ليست كل شركاتها ضمن صلاحياتك.'],
        'unknown:office' => ['There is no such office, or not every company in it is yours to act for.', 'لا يوجد مكتب بهذا المعرّف، أو ليست كل شركاته ضمن صلاحياتك.'],
        'unknown:jurisdiction' => ['There is no such jurisdiction on record.', 'لا توجد جهة اختصاص مسجّلة بهذا المعرّف.'],
        'scope_mismatch' => ['The request does not say whose it is.', 'لا يبيّن الطلب الجهة التي يخصّها.'],
        'idempotency_key_holds_another_payload' => ['This was already asked, about something that has changed since. Wait for that answer or take the request back.', 'سبق هذا الطلب عن أمر تغيّر بعده. انتظر الرد عليه أو اسحبه.'],
        'not_permitted' => ['Your role does not include this.', 'لا يتضمن دورك هذا الإجراء.'],
        'not_pending' => ['This request has already been decided.', 'بُتّ في هذا الطلب من قبل.'],
        'digest_mismatch' => ['What you were shown has changed since. Read it again before deciding.', 'تغيّر ما عُرض عليك. اقرأه من جديد قبل أن تقرّر.'],
        'needs_a_stated_qualification' => ['State in what capacity you are deciding.', 'اذكر الصفة التي تقرّر بها.'],
        'needs_a_second_person' => ['Somebody other than whoever asked has to decide this.', 'يجب أن يبتّ في هذا شخص غير الذي طلبه.'],
        'you_prepared_it' => ['You prepared this, so somebody else has to decide it.', 'أنت من أعدّ هذا، فيبتّ فيه شخص غيرك.'],
        'they_made_your_account' => ['Your account was made by somebody who asked for this or prepared it. Somebody else has to decide it.', 'أنشأ حسابك شخص طلب هذا أو أعدّه، فيبتّ فيه شخص غيرك.'],
        'you_made_their_account' => ['You made the account of somebody who asked for this or prepared it. Somebody else has to decide it.', 'أنت من أنشأ حساب من طلب هذا أو أعدّه، فيبتّ فيه شخص غيرك.'],
        'they_set_your_password' => ['You sign in with a password that somebody who asked for this or prepared it gave you. Choose one of your own in the settings, then decide.', 'تسجّل الدخول بكلمة مرور أعطاك إياها من طلب هذا أو أعدّه. اختر كلمة مرور خاصة بك من الإعدادات، ثم قرّر.'],
        'you_set_their_password' => ['Somebody who asked for this or prepared it signs in with a password you gave them. Once they have chosen one of their own you can decide, or somebody else decides.', 'يسجّل الدخول من طلب هذا أو أعدّه بكلمة مرور أعطيته إياها. تستطيع أن تقرّر بعد أن يختار كلمة مرور خاصة به، أو يقرّر شخص غيرك.'],
        'not_approved' => ['This has not been approved.', 'لم يُعتمد هذا الأمر.'],
        'already_consumed' => ['This approval has already been used.', 'استُخدم هذا الاعتماد من قبل.'],
        // Kept on its history only. Whoever tried is told that there is no such request.
        'given_for_something_else' => ['It was tried for something it was not given for.', 'حاول أحدهم استخدامه في غير ما مُنح له.'],
        'expired' => ['This approval has run out.', 'انتهت مدة هذا الاعتماد.'],
        'taken_back' => ['This approval was taken back.', 'سُحب هذا الاعتماد بعد منحه.'],
        'approver_may_not_any_more' => ['Whoever approved this may not approve it any more. Ask for the approval again.', 'من منح هذا الاعتماد لم يعد مخوّلاً بمنحه. اطلب الاعتماد من جديد.'],
        'already_taken_back' => ['This was taken back already.', 'سبق سحب هذا الاعتماد.'],
        'not_yours_to_take_back' => ['Only whoever gave this, or an owner, can take it back.', 'لا يسحب هذا إلا من منحه أو مالك المنشأة.'],
        'stays_as_it_was_given' => ['An approval of this kind is not taken back. What was done on it is corrected by a new act.', 'لا يُسحب اعتماد من هذا النوع، ويُصحَّح ما جرى بناءً عليه بإجراء جديد.'],
        'missing:reason' => ['Say why.', 'اذكر السبب.'],
        'unknown:company' => ['There is no such company, or it is not yours to act for.', 'لا توجد شركة بهذا المعرّف، أو لا يحق لك التصرف باسمها.'],
    ];
}
