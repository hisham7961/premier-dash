<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Models\User;

/**
 * A tool invocation that was not carried out, and why — in words the model can act on.
 *
 * The reason goes back to the model as the tool's result rather than being hidden, because a
 * model told "that is not a tool" can correct itself, while a model told nothing invents an
 * answer. What it must never contain is anything the asker is not allowed to see: "you cannot
 * see company 4" already confirms company 4 exists, so a refusal names the permission, not the
 * record.
 */
final class ToolRefused extends \RuntimeException
{
    public const UNKNOWN_TOOL = 'unknown_tool';

    public const NOT_PERMITTED = 'not_permitted';

    public const BAD_ARGUMENTS = 'bad_arguments';

    public const NO_COMPANIES = 'no_companies';

    public const BUDGET_SPENT = 'tool_budget_spent';

    /** The tool broke rather than refused. A bug here, not a mistake in the arguments. */
    public const FAILED = 'tool_failed';

    /** A policy asks for a person before this may be read. */
    public const HELD = 'guardrail_held';

    /** A policy refuses it. */
    public const BLOCKED = 'guardrail_blocked';

    public const NOT_TURNED_ON = 'not_turned_on';

    /** The connectivity center is on for no company in view. */
    public const CENTER_OFF = 'enterprise_is_off';

    /** The question reaches several legal persons, and this reader may not have one answer for all of them. */
    public const SEVERAL_ENTITIES = 'several_legal_entities';

    public function __construct(
        public readonly string $reason,
        string $message,
        /** @var array{en: string, ar: string} */
        public readonly array $said = ['en' => '', 'ar' => ''],
    ) {
        parent::__construct($message);
    }

    public static function unknownTool(string $name): self
    {
        return new self(self::UNKNOWN_TOOL, 'There is no tool named '.$name.'.', [
            'en' => 'There is no such tool.',
            'ar' => 'لا توجد أداة بهذا الاسم.',
        ]);
    }

    /** One about tax is named the way it is where permissions are given, so that its reader knows what to ask for. */
    public static function notPermitted(string $permission, ?User $reader = null): self
    {
        return new self(self::NOT_PERMITTED, 'The signed-in user does not hold '.$permission.'.', Permissions::isAboutTax($permission)
            ? array_combine(['en', 'ar'], MissingPermission::said($permission, $reader))
            : [
                'en' => 'You do not have permission for that.',
                'ar' => 'لا تملك صلاحية لذلك.',
            ]);
    }

    /** What somebody may see was changed while their question was being answered. Nothing more is looked up by what they held when they asked. */
    public static function rightsMoved(): self
    {
        return new self(self::NOT_PERMITTED, 'What the signed-in user may see was changed since the question was asked.', [
            'en' => 'What you may see was changed while this was being answered, so nothing more was looked up. Ask again.',
            'ar' => 'تغيّر ما يُسمح لك بالاطلاع عليه أثناء الإجابة، لذلك لم يُبحث عن شيء آخر. أعد السؤال.',
        ]);
    }

    public static function badArguments(string $detail): self
    {
        return new self(self::BAD_ARGUMENTS, $detail, [
            'en' => 'The request to that tool was not valid: '.$detail,
            'ar' => 'الطلب إلى تلك الأداة غير صالح: '.$detail,
        ]);
    }

    public static function noCompanies(): self
    {
        return new self(self::NO_COMPANIES, 'No company is in scope for this user.', [
            'en' => 'No company is in scope, so there is nothing to read.',
            'ar' => 'لا شركة ضمن النطاق، فلا شيء يُقرأ.',
        ]);
    }

    /**
     * A tool that threw something other than a refusal.
     *
     * The orchestrator can act on this — report that the lookup failed, try a different one,
     * or stop — where an uncaught exception simply ends the turn. What it carries is the tool's
     * name and nothing else: whatever the exception said belongs in the log, not in a sentence
     * that is about to be handed to a language model and then to a reader.
     */
    public static function failed(string $name): self
    {
        return new self(self::FAILED, 'The tool '.$name.' failed while running.', [
            'en' => 'That lookup could not be completed.',
            'ar' => 'تعذّر إتمام عملية البحث تلك.',
        ]);
    }

    public static function held(): self
    {
        return new self(self::HELD, 'A compliance guardrail holds this lookup.', [
            'en' => 'A compliance guardrail holds this lookup until somebody with the authority releases it.',
            'ar' => 'تعلّق ضوابط الامتثال هذا البحث إلى أن يأذن به من يملك الصلاحية.',
        ]);
    }

    public static function blocked(): self
    {
        return new self(self::BLOCKED, 'A compliance guardrail refuses this lookup.', [
            'en' => 'A compliance guardrail refuses this lookup.',
            'ar' => 'ترفض ضوابط الامتثال هذا البحث.',
        ]);
    }

    /** The part of the compliance centre it reads for is turned off here. */
    public static function notTurnedOn(): self
    {
        return new self(self::NOT_TURNED_ON, 'That part of the compliance centre is not turned on here.', [
            'en' => 'That part of the compliance center is not turned on here.',
            'ar' => 'ذلك القسم من مركز الالتزام غير مفعَّل هنا.',
        ]);
    }

    /** Said to the reader as well: only they can choose which of them the question is about. */
    public static function severalEntities(?User $reader = null): self
    {
        [$needs, $needsAr] = MissingPermission::said(Permissions::REPORTS_VIEW_COMBINED, $reader);

        return new self(self::SEVERAL_ENTITIES, 'Several legal entities are in scope and the signed-in user may not combine them.', [
            'en' => 'This question reaches several legal entities, and one answer about all of them was not given. '.$needs
                .' Choose one entity in the legal assistant and ask there.',
            'ar' => 'يشمل هذا السؤال عدة كيانات قانونية، ولم يُعطَ عنها جواب واحد. '.$needsAr
                .' اختر كياناً واحداً في المساعد القانوني واسأل عنه هناك.',
        ]);
    }

    /** The tools of the strategic center read one company at a time, so that nothing of one is told as another's. */
    public static function nameOneCompany(): self
    {
        return new self(self::SEVERAL_ENTITIES, 'Several companies of the strategic center are in scope, and this is read for one at a time.', [
            'en' => 'Several companies are in view, and the strategic center is read for one at a time. Choose the company in the strategy workspace and ask there.',
            'ar' => 'عدة شركات ضمن النطاق، والمركز الاستراتيجي يُقرأ لشركة واحدة في كل مرة. اختر الشركة في مساحة عمل الاستراتيجية واسأل عنها هناك.',
        ]);
    }

    public static function noStrategicCenter(): self
    {
        return new self(self::NOT_TURNED_ON, 'The strategic center is on for no company in view that the signed-in user may ask about.', [
            'en' => 'None of the companies in view has the strategic center open to you for questions to the assistant.',
            'ar' => 'لا توجد ضمن النطاق شركة يمكنك سؤال المساعد عن مركزها الاستراتيجي.',
        ]);
    }

    public static function noConnectivityCenter(): self
    {
        return new self(self::CENTER_OFF, 'The connectivity center is on for no company in view.', [
            'en' => 'The connectivity center is not turned on for a company in view.',
            'ar' => 'مركز الربط المؤسسي غير مفعَّل لأي شركة ضمن النطاق.',
        ]);
    }

    public static function oneCompanyOfTheCenter(): self
    {
        return new self(self::SEVERAL_ENTITIES, 'Several companies are in view, and the connectivity center is read for one at a time.', [
            'en' => 'Several companies are in view, and the connectivity center is read for one at a time. Choose one and ask again.',
            'ar' => 'عدة شركات ضمن النطاق، ومركز الربط المؤسسي يُقرأ لشركة واحدة في كل مرة. اختر شركة واحدة ثم اسأل من جديد.',
        ]);
    }

    public static function budgetSpent(): self
    {
        return new self(self::BUDGET_SPENT, 'This conversation has used its tool-call allowance.', [
            'en' => 'This answer has already used its allowance of lookups.',
            'ar' => 'استنفد هذا الجواب حصّته من عمليات البحث.',
        ]);
    }
}
