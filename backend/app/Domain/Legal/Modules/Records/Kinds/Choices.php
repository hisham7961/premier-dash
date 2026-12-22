<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records\Kinds;

use App\Domain\Legal\Risk\RiskVocabulary;

/**
 * The lists more than one kind of record chooses from, with their words in both languages.
 */
final class Choices
{
    /** What a set of data is about. Categories, never the data. */
    public const DATA_CATEGORIES = [
        'identity' => ['Identity', 'بيانات الهوية'],
        'contact' => ['Contact details', 'بيانات الاتصال'],
        'financial' => ['Payment and financial', 'بيانات مالية ودفع'],
        'purchases' => ['Purchase history', 'سجل المشتريات'],
        'location' => ['Location', 'الموقع الجغرافي'],
        'device' => ['Device and usage', 'بيانات الجهاز والاستخدام'],
        'credentials' => ['Sign-in credentials', 'بيانات الدخول'],
        'employment' => ['Employment', 'بيانات وظيفية'],
        'health' => ['Health', 'بيانات صحية'],
        'biometric' => ['Biometric', 'بيانات حيوية'],
        'children' => ['Children', 'بيانات أطفال'],
        'other' => ['Other', 'أخرى'],
    ];

    public const SUBJECT_CATEGORIES = [
        'customers' => ['Customers', 'العملاء'],
        'visitors' => ['Website or app visitors', 'زوار الموقع أو التطبيق'],
        'employees' => ['Employees', 'الموظفون'],
        'applicants' => ['Job applicants', 'المتقدمون للوظائف'],
        'suppliers' => ['Supplier contacts', 'جهات الاتصال لدى الموردين'],
        'children' => ['Children', 'الأطفال'],
        'other' => ['Other', 'أخرى'],
    ];

    /**
     * How sensitive a set of data is: the same four steps the assistant's outbound policy uses,
     * so one register never calls internal what the other calls confidential.
     */
    public const SENSITIVITY = [
        'public' => ['Public', 'عامة'],
        'internal' => ['Internal', 'داخلية'],
        'confidential' => ['Confidential', 'سرية'],
        'restricted' => ['Restricted: about a person', 'مقيّدة: تخص أشخاصاً'],
    ];

    public const PROCESSING_ROLES = [
        'controller' => ['Controller', 'متحكّم في البيانات'],
        'joint_controller' => ['Joint controller', 'متحكّم مشترك'],
        'processor' => ['Processor', 'معالج'],
        'subprocessor' => ['Subprocessor', 'معالج فرعي'],
        'not_determined' => ['Not determined yet', 'لم يُحدَّد بعد'],
    ];

    public const PLATFORMS = [
        'apple' => ['Apple', 'آبل'],
        'google' => ['Google', 'جوجل'],
        'meta' => ['Meta', 'ميتا'],
        'other' => ['Another platform', 'منصة أخرى'],
    ];

    /** @return array<string, array{0: string, 1: string}> The risk register's own five grades. */
    public static function severities(): array
    {
        $words = [
            RiskVocabulary::CRITICAL => ['Critical', 'حرجة'],
            RiskVocabulary::HIGH => ['High', 'مرتفعة'],
            RiskVocabulary::MEDIUM => ['Medium', 'متوسطة'],
            RiskVocabulary::LOW => ['Low', 'منخفضة'],
            RiskVocabulary::NONE => ['No impact found', 'لم يُعثر على أثر'],
        ];

        return [...$words, 'not_assessed' => ['Not assessed yet', 'لم تُقيَّم بعد']];
    }
}
