<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\ProblemSentences;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalTaxonomy;

/**
 * What each refusal in the filing register says to a person, in both languages.
 *
 * A code is `reason` or `reason{of}`. Whatever the engine names after the colon is put into the
 * sentence, so a reader is told which field and not only that there is one.
 */
final class FilingWords
{
    /** For a code nobody has written for. A test looks for those. */
    private const OTHERWISE = ['This could not be done as it was asked.', 'تعذّر تنفيذ هذا بالصورة المطلوبة.'];

    /** @var array<string, array{0: string, 1: string}> */
    private const SENTENCES = [
        // Opening one.
        'unknown:obligation' => ['There is no such obligation.', 'لا يوجد التزام بهذا المعرّف.'],
        'unknown:company' => ['There is no such company, or it is not yours to file for.', 'لا توجد شركة بهذا المعرّف، أو لا يحق لك التقديم عنها.'],
        'company_not_chosen' => ['These books belong to a company that is not among the ones you are looking at. Choose it first.', 'تعود هذه الدفاتر إلى شركة ليست ضمن الشركات المعروضة الآن. اخترها أولاً.'],
        'unknown:authority' => ['Choose one of the authorities of the country this duty comes from.', 'اختر إحدى جهات الدولة التي يأتي منها هذا الواجب.'],
        'unknown:form' => ['There is no such form.', 'لا يوجد نموذج بهذا المعرّف.'],
        'unknown:taxonomy' => ['There is no such taxonomy.', 'لا يوجد تصنيف بهذا المعرّف.'],
        'unknown:layout' => ['There is no such layout.', 'لا يوجد تنسيق بهذا المعرّف.'],
        'unknown:filing' => ['There is no such filing.', 'لا يوجد إقرار بهذا المعرّف.'],
        'unknown:subject' => ['What this request was about is no longer on record.', 'لم يعد ما يتعلق به هذا الطلب مسجَّلاً.'],
        'unknown:document' => ['There is no such document on this entity\'s file.', 'لا يوجد مستند بهذا المعرّف في ملف هذا الكيان.'],
        'entity_is_planned' => ['This entity is only planned. Nothing can be filed for a business that has not been registered.', 'هذا الكيان مخطط له فقط. ولا يُقدَّم إقرار عن منشأة لم تُسجَّل بعد.'],
        'name_the_books' => ['This entity keeps more than one set of books. Say which one the filing is for.', 'لهذا الكيان أكثر من دفتر. حدّد الدفتر الذي يخصه الإقرار.'],
        'obligation_does_not_apply' => ['This duty was found not to apply to the entity.', 'تبيّن أن هذا الواجب لا ينطبق على الكيان.'],
        'period_not_stated' => ['Say which period the filing is for.', 'حدّد الفترة التي يخصها الإقرار.'],
        'period_not_the_obligations' => ['The duty is for another period.', 'الواجب يخص فترة أخرى.'],
        'already_open' => ['There is already a filing for this duty, these books and this period.', 'يوجد إقرار لهذا الواجب ولهذه الدفاتر ولهذه الفترة.'],

        // Forms and taxonomies.
        'form_not_approved' => ['This version of the form has not been approved for use here.', 'هذا الإصدار من النموذج غير معتمد للاستخدام هنا.'],
        'form_retired' => ['This version of the form has been withdrawn from use.', 'سُحب هذا الإصدار من النموذج من الاستخدام.'],
        'form_not_for_this_period' => ['This version of the form is not for a period that ends on that day.', 'هذا الإصدار من النموذج ليس لفترة تنتهي في ذلك اليوم.'],
        'form_of_another_authority' => ['This form belongs to another authority.', 'هذا النموذج يخص جهة أخرى.'],
        'taxonomy_not_approved' => ['This version of the taxonomy has not been approved for use here.', 'هذا الإصدار من التصنيف غير معتمد للاستخدام هنا.'],
        'taxonomy_retired' => ['This version of the taxonomy has been withdrawn from use.', 'سُحب هذا الإصدار من التصنيف من الاستخدام.'],
        'taxonomy_not_for_this_period' => ['This version of the taxonomy is not for a period that ends on that day.', 'هذا الإصدار من التصنيف ليس لفترة تنتهي في ذلك اليوم.'],
        'taxonomy_of_another_authority' => ['This taxonomy belongs to another authority.', 'هذا التصنيف يخص جهة أخرى.'],
        'taxonomy_not_named' => ['Say which version of which taxonomy the document is to be written in.', 'حدّد التصنيف وإصداره اللذين يُكتب بهما المستند.'],
        'figure_not_mapped' => ['The taxonomy has no concept chosen for: {of}.', 'لم يُحدَّد في التصنيف مفهوم لهذا الرقم: {of}.'],
        'nothing_to_report' => ['None of what this filing says has a concept in the taxonomy.', 'لا شيء مما في هذا الإقرار مرتبط بمفهوم في التصنيف.'],
        'identifier_not_on_record' => ['The number that identifies the entity in this taxonomy is not on its record.', 'الرقم الذي يعرّف الكيان في هذا التصنيف غير مسجَّل في ملفه.'],
        'approved_does_not_change' => ['An approved version no longer changes. Describe another version beside it.', 'الإصدار المعتمد لا يتغيّر. أضف إصداراً آخر إلى جانبه.'],
        'waiting_for_a_decision' => ['This version is waiting for a decision. Take the request back first.', 'هذا الإصدار بانتظار قرار. اسحب الطلب أولاً.'],
        'version_exists' => ['This version is already on record.', 'هذا الإصدار مسجَّل من قبل.'],
        'runs_backwards' => ['The last day is before the first one.', 'اليوم الأخير يسبق اليوم الأول.'],
        'no_fields' => ['Describe at least one field.', 'صِف خانة واحدة على الأقل.'],
        'no_mappings' => ['No figure has a concept yet.', 'لم يُربط أي رقم بمفهوم بعد.'],
        'no_schema' => ['The schema this taxonomy starts from has not been uploaded.', 'لم يُرفع مخطط التصنيف الذي يبدأ منه.'],
        'field_key_not_readable' => ['The key "{of}" may hold only letters, digits, dots, hyphens and underscores.', 'المفتاح "{of}" لا يقبل سوى الأحرف اللاتينية والأرقام والنقطة والشرطة والشرطة السفلية.'],
        'field_named_twice' => ['Two fields have the key "{of}".', 'خانتان بالمفتاح "{of}".'],
        'field_not_named_in_both_languages' => ['Name the field "{of}" in Arabic and in English.', 'سمِّ الخانة "{of}" بالعربية والإنجليزية.'],
        'field_type_unknown' => ['The field "{of}" is of no known type.', 'نوع الخانة "{of}" غير معروف.'],
        'field_figure_unknown' => ['The field "{of}" asks for a figure that is not worked out here.', 'تطلب الخانة "{of}" رقماً لا يُحتسب هنا.'],
        'field_fact_unknown' => ['The field "{of}" asks for something that is not kept about an entity.', 'تطلب الخانة "{of}" معلومة لا تُحفظ عن الكيان.'],
        'field_source_unknown' => ['The field "{of}" does not say where it is filled from.', 'لا تبيّن الخانة "{of}" مصدر تعبئتها.'],
        'field_figure_is_an_amount' => ['The field "{of}" takes a figure, so it has to be an amount.', 'الخانة "{of}" تأخذ رقماً مالياً، فيجب أن يكون نوعها مبلغاً.'],

        'file_path_not_readable' => ['Give the file the path it was published under, in Latin letters.', 'اكتب مسار الملف كما نُشر، بأحرف لاتينية.'],
        'file_not_xml' => ['This is not an XML file that can be read safely.', 'هذا ليس ملف XML يمكن قراءته بأمان.'],
        'file_not_of_a_taxonomy' => ['This file is neither a schema nor a linkbase.', 'هذا الملف ليس مخططاً ولا ملف روابط.'],
        'taxonomy_too_large' => ['The files of one taxonomy may not come to more than 24 MB.', 'لا يجوز أن تتجاوز ملفات التصنيف الواحد 24 ميغابايت.'],
        'figure_unknown' => ['"{of}" is not worked out or kept here.', '"{of}" لا يُحتسب ولا يُحفظ هنا.'],
        'concept_unknown' => ['The taxonomy\'s files declare no concept called "{of}" that fits.', 'لا تعرّف ملفات التصنيف مفهوماً مناسباً بالاسم "{of}".'],
        'concept_is_a_heading' => ['"{of}" is only a heading in the taxonomy. Nothing is reported under it.', '"{of}" مجرد عنوان في التصنيف، ولا يُبلَّغ تحته بشيء.'],
        'concept_of_another_kind' => ['"{of}" does not take a value of this kind.', '"{of}" لا يقبل قيمة من هذا النوع.'],
        'concept_for_a_day' => ['"{of}" is reported for a single day, and this figure is for a whole period.', '"{of}" يُبلَّغ عنه في يوم واحد، وهذا الرقم عن فترة كاملة.'],
        'concept_for_a_period' => ['"{of}" is reported for a period, and this figure is what stands on a single day.', '"{of}" يُبلَّغ عنه عن فترة، وهذا الرقم هو ما كان قائماً في يوم واحد.'],
        'field_of_another_kind' => ['What the taxonomy calls "{of}" is not of the kind this field holds.', 'المفهوم المحدد في التصنيف للخانة "{of}" لا يقبل قيمة من نوعها.'],
        'axis_unknown' => ['The taxonomy has no breakdown called "{of}".', 'لا يوجد في التصنيف محور تفصيل بالاسم "{of}".'],
        'axis_named_twice' => ['"{of}" is named twice. A figure is reported for one member of it.', 'ذُكر "{of}" مرتين، والرقم يُبلَّغ عنه لعضو واحد منه.'],
        'axis_takes_a_value' => ['"{of}" is broken down by a value that is typed in, not by members. That is not written here.', '"{of}" يُفصَّل بقيمة تُكتب لا بأعضاء، وهذا لا يُكتب هنا.'],
        'axis_missing' => ['The taxonomy asks for a member of "{of}" here.', 'يطلب التصنيف هنا عضواً من "{of}".'],
        'axis_of_another_concept' => ['The taxonomy does not break this concept down by "{of}".', 'لا يفصّل التصنيف هذا المفهوم بحسب "{of}".'],
        'concept_not_broken_down' => ['The taxonomy does not break "{of}" down.', 'لا يفصّل التصنيف "{of}".'],
        'member_unknown' => ['"{of}" is not a member the taxonomy has for this breakdown.', '"{of}" ليس من الأعضاء الذين يذكرهم التصنيف لهذا التفصيل.'],
        'member_is_the_default' => ['"{of}" is what is meant where nothing is said, so it is left out.', '"{of}" هو المقصود إن لم يُذكر شيء، فلا يُكتب.'],
        'member_out_of_place' => ['"{of}" stands in the wrong place of the context.', '"{of}" في غير موضعه من السياق.'],
        'members_excluded' => ['The taxonomy rules this combination out for "{of}".', 'يستبعد التصنيف هذا الجمع للمفهوم "{of}".'],
        'decimals_not_stated' => ['Say how many decimal places the figure is exact to, or INF.', 'حدّد عدد المنازل العشرية التي يصحّ الرقم إليها، أو INF.'],
        'identifier_unknown' => ['Say which of the entity\'s numbers identifies it in this taxonomy.', 'حدّد أيّ أرقام الكيان يعرّفه في هذا التصنيف.'],
        'scheme_not_an_address' => ['The identifier scheme is written as an address.', 'يُكتب نظام المعرّفات على هيئة عنوان.'],
        'state_moved' => ['It has changed since this was asked.', 'تغيّر منذ أن قُدِّم هذا الطلب.'],

        // An authority's own layout, as it is described.
        'layout_not_approved' => ['This version of the layout has not been approved for use here.', 'هذا الإصدار من التنسيق غير معتمد للاستخدام هنا.'],
        'layout_retired' => ['This version of the layout has been withdrawn from use.', 'سُحب هذا الإصدار من التنسيق من الاستخدام.'],
        'layout_not_for_this_period' => ['This version of the layout is not for a period that ends on that day.', 'هذا الإصدار من التنسيق ليس لفترة تنتهي في ذلك اليوم.'],
        'layout_of_another_authority' => ['This layout belongs to another authority.', 'هذا التنسيق يخص جهة أخرى.'],
        'layout_of_another_form' => ['This layout belongs to another form, or to another version of this one.', 'هذا التنسيق يخص نموذجاً آخر، أو إصداراً آخر من هذا النموذج.'],
        'layout_and_taxonomy' => ['A document is written in a taxonomy or in the authority\'s own layout. Name one of the two.', 'يُكتب المستند بتصنيف أو بتنسيق الجهة، فاختر أحدهما.'],
        'no_places' => ['Describe at least one place in the file.', 'صِف موضعاً واحداً في الملف على الأقل.'],
        'place_not_named' => ['Every place in the file needs the name the authority gives it.', 'لكل موضع في الملف اسم تعطيه له الجهة، فاكتبه.'],
        'place_key_not_readable' => ['The key "{of}" may hold only letters, digits, dots, hyphens and underscores.', 'المفتاح "{of}" لا يقبل سوى الأحرف اللاتينية والأرقام والنقطة والشرطة والشرطة السفلية.'],
        'place_named_twice' => ['Two places have the key "{of}".', 'موضعان بالمفتاح "{of}".'],
        'place_source_unknown' => ['"{of}" does not say what goes into it.', 'لا يبيّن "{of}" ما يُكتب فيه.'],
        'place_field_unknown' => ['"{of}" is filled from a field the form does not have.', 'يُملأ "{of}" من خانة ليست في النموذج.'],
        'place_fact_unknown' => ['"{of}" asks for something that is not kept about an entity.', 'يطلب "{of}" معلومة لا تُحفظ عن الكيان.'],
        'place_text_not_given' => ['"{of}" is always the same text. Write that text.', '"{of}" نص ثابت، فاكتب هذا النص.'],
        'place_sign_of_no_amount' => ['"{of}" is to say the sign of a field that holds no amount.', 'يُراد من "{of}" أن يبيّن إشارة خانة لا تحمل مبلغاً.'],
        'place_signs_not_given' => ['Say what "{of}" holds for an amount above nought and for one below it.', 'حدّد ما يُكتب في "{of}" للمبلغ الموجب وللمبلغ السالب.'],
        'place_sign_is_nowhere' => ['"{of}" is written without its sign, and no other place says the sign.', 'يُكتب "{of}" بلا إشارة، ولا يبيّنها موضع آخر.'],
        'place_counts_nothing' => ['Say what "{of}" counts. It has to be something that is repeated.', 'حدّد ما يعدّه "{of}"، ولا يُعدّ إلا ما يتكرر.'],
        'place_is_not_repeated' => ['"{of}" says something about each time it is written, and it stands where nothing is repeated.', 'يصف "{of}" كل مرة يُكتب فيها، وهو في موضع لا يتكرر.'],
        'place_decimals_not_stated' => ['"{of}" is written without a mark for its decimals, so say how many there are.', 'يُكتب "{of}" بلا فاصلة عشرية، فحدّد عدد المنازل.'],
        'place_is_never_cut' => ['Only words can be cut to fit "{of}". An amount, a day or a number that is cut is another one.', 'لا يُقتطع في "{of}" سوى الكلمات، فالمبلغ أو التاريخ أو الرقم إذا اقتُطع صار غيره.'],
        'place_cannot_be_left_out' => ['"{of}" cannot be left out, because everything after it would move. Leave it blank instead.', 'لا يُحذف "{of}" لأن ما بعده ينزاح عن موضعه. اتركه فارغاً بدلاً من ذلك.'],
        'place_has_another_character' => ['"{of}" uses a character the file cannot hold.', 'في "{of}" حرف لا يتسع له ترميز الملف.'],
        'place_name_not_for_xml' => ['"{of}" cannot be the name of an element or an attribute.', 'لا يصلح "{of}" اسماً لعنصر أو سمة.'],
        'place_prefix_unknown' => ['The prefix of "{of}" is not among the namespaces of the file.', 'بادئة "{of}" ليست ضمن مساحات الأسماء في الملف.'],
        'place_attribute_of_nothing' => ['Say which element "{of}" is an attribute of.', 'حدّد العنصر الذي تعود إليه السمة "{of}".'],
        'place_attribute_twice' => ['An element has the attribute "{of}" once.', 'لا تتكرر السمة "{of}" في العنصر الواحد.'],
        'place_is_a_second_root' => ['An XML file has one element everything else stands in. Say what "{of}" stands in.', 'لملف XML عنصر واحد يضم كل ما عداه. حدّد العنصر الذي يقع فيه "{of}".'],
        'place_root_is_repeated' => ['"{of}" holds the whole file and cannot be repeated.', 'يضم "{of}" الملف كله، فلا يتكرر.'],
        'place_parent_unknown' => ['"{of}" stands in an element that is not described.', 'يقع "{of}" في عنصر غير موصوف.'],
        'place_inside_itself' => ['"{of}" stands inside itself.', 'يقع "{of}" داخل نفسه.'],
        'place_holds_two_things' => ['"{of}" holds other elements, so it cannot hold a value as well.', 'يضم "{of}" عناصر أخرى، فلا يحمل قيمة معها.'],
        'place_repeated_twice' => ['"{of}" is repeated inside something that is repeated already.', 'يتكرر "{of}" داخل ما يتكرر أصلاً.'],
        'place_record_unknown' => ['Say which record "{of}" stands in.', 'حدّد السطر الذي يقع فيه "{of}".'],
        'place_has_no_position' => ['Say at which character "{of}" begins and how many it takes.', 'حدّد الحرف الذي يبدأ عنده "{of}" وعدد الأحرف التي يشغلها.'],
        'place_overlaps' => ['"{of}" begins before the place in front of it ends.', 'يبدأ "{of}" قبل أن ينتهي الموضع الذي يسبقه.'],
        'place_past_the_end' => ['"{of}" goes past the end of its record.', 'يتجاوز "{of}" نهاية السطر.'],
        'place_filled_with_one_character' => ['"{of}" is filled up with one character, not with several.', 'يُملأ الباقي من "{of}" بحرف واحد لا بأكثر.'],
        'place_filling_changes_the_number' => ['What fills the rest of "{of}" would be read as part of the number. Put the number on the right with noughts before it, or fill the rest with spaces.', 'ما يملأ الباقي من "{of}" سيُقرأ جزءاً من الرقم. اجعل الرقم في اليمين تسبقه الأصفار، أو املأ الباقي بمسافات.'],
        'namespace_prefix_not_readable' => ['"{of}" cannot be the prefix of a namespace.', 'لا يصلح "{of}" بادئةً لمساحة أسماء.'],
        'namespace_named_twice' => ['The prefix "{of}" stands for two namespaces.', 'تدل البادئة "{of}" على مساحتي أسماء.'],
        'namespace_without_an_address' => ['Write the address of the namespace with the prefix "{of}", without spaces.', 'اكتب عنوان مساحة الأسماء ذات البادئة "{of}" بلا مسافات.'],
        'no_records' => ['Say which records the file is made of.', 'حدّد الأسطر التي يتألف منها الملف.'],
        'record_key_not_readable' => ['The key "{of}" may hold only letters, digits, dots, hyphens and underscores.', 'المفتاح "{of}" لا يقبل سوى الأحرف اللاتينية والأرقام والنقطة والشرطة والشرطة السفلية.'],
        'record_named_twice' => ['The record "{of}" is described twice.', 'السطر "{of}" موصوف مرتين.'],
        'record_has_another_character' => ['The type of the record "{of}" uses a character the file cannot hold.', 'في نوع السطر "{of}" حرف لا يتسع له ترميز الملف.'],
        'record_is_empty' => ['Nothing is described in the record "{of}".', 'لم يوصف شيء في السطر "{of}".'],
        'record_has_a_gap' => ['Not every character of the record "{of}" is described. What is always blank is described as well.', 'لم توصف كل أحرف السطر "{of}". ويوصف كذلك ما يبقى فارغاً دائماً.'],
        'record_ends_too_soon' => ['What is described of the record "{of}" ends before the record does.', 'ينتهي الموصوف من السطر "{of}" قبل نهاية السطر.'],
        'record_type_is_nowhere' => ['The record "{of}" has a type, and no place in it holds that type.', 'للسطر "{of}" نوع، ولا يحمله أي موضع فيه.'],
        'sheet_name_not_usable' => ['A spreadsheet does not take this as the name of a sheet.', 'لا يصلح هذا اسماً لورقة في جدول بيانات.'],
        'rows_run_together' => ['The rows of a sheet need something that ends them.', 'تحتاج صفوف الجدول إلى ما ينهيها.'],
        'schema_is_for_xml' => ['Only a layout for an XML file is held against a schema.', 'لا يُقارن بمخطط إلا تنسيق لملف XML.'],
        'file_not_a_schema' => ['This file is not an XML schema.', 'هذا الملف ليس مخطط XML.'],
        'schema_too_large' => ['The files of one schema may not come to more than 8 MB.', 'لا يجوز أن تتجاوز ملفات المخطط الواحد 8 ميغابايت.'],
        'schema_without_the_root' => ['No file of the schema declares the element "{of}" in the namespace the layout gives it.', 'لا يعرّف أي ملف من ملفات المخطط العنصر "{of}" في مساحة الأسماء المحددة له في التنسيق.'],
        'schema_file_missing' => ['The schema also needs the file "{of}". Upload it too.', 'يحتاج المخطط كذلك إلى الملف "{of}"، فارفعه أيضاً.'],
        'schema_not_usable' => ['The schema cannot be read as it is, so nothing can be held against it.', 'لا يمكن قراءة المخطط كما هو، فلا يُقارن به شيء.'],

        // A filing put into such a layout.
        'layout_needs' => ['The layout asks for "{of}", and there is nothing to write there.', 'يطلب التنسيق "{of}"، ولا يوجد ما يُكتب فيه.'],
        'layout_has_no_room' => ['What belongs in "{of}" is longer than the layout allows.', 'ما يخص "{of}" أطول مما يسمح به التنسيق.'],
        'layout_filling_changes_the_number' => ['The layout fills the rest of "{of}" in a way that would change the number. A new version of the layout has to put this right.', 'يملأ التنسيق الباقي من "{of}" بما يغيّر الرقم. يلزم إصدار جديد من التنسيق يصحّح ذلك.'],
        'layout_would_round' => ['The amount for "{of}" has more decimals than the layout writes, and the layout does not say how to round it.', 'في مبلغ "{of}" منازل عشرية أكثر مما يكتبه التنسيق، ولا يبيّن التنسيق طريقة تقريبه.'],
        'layout_takes_no_minus' => ['The amount for "{of}" is below nought, and the layout takes none there.', 'مبلغ "{of}" سالب، والتنسيق لا يقبل ذلك في هذا الموضع.'],
        'layout_lacks_a_character' => ['What belongs in "{of}" has a character the file cannot hold.', 'فيما يخص "{of}" حرف لا يتسع له ترميز الملف.'],
        'layout_would_be_a_formula' => ['A spreadsheet would take what belongs in "{of}" for a formula.', 'سيعدّ جدول البيانات ما يخص "{of}" معادلة.'],
        'written_by_you' => ['You wrote in this one, so somebody who did not has to approve it.', 'شاركتَ في كتابته، فيعتمده شخص لم يشارك فيها.'],
        'nobody_else_to_approve' => [
            'Nobody here could approve it. That takes somebody with the permission to activate reviewed rules who neither wrote it nor asks for it.',
            'لا يوجد هنا من يستطيع اعتماده، فاعتماده لمن يملك صلاحية تفعيل القواعد المراجَعة ولم يكتبه ولم يطلبه.',
        ],

        // The document and its stages.
        'already_filed' => ['This filing has been handed in and no longer changes. Amend it instead.', 'قُدِّم هذا الإقرار ولم يعد يتغيّر. عدّله بإقرار معدَّل.'],
        'not_filed_yet' => ['Only a filing that has been handed in is amended. This one can still be changed.', 'لا يُعدَّل إلا إقرار قُدِّم. وهذا ما زال قابلاً للتغيير.'],
        'already_amended' => ['A later version already replaces this one.', 'يحل محلّ هذا الإقرار إصدار لاحق.'],
        'reason_not_given' => ['Say why.', 'اذكر السبب.'],
        'answer_unknown' => ['The form has no field to type into called "{of}".', 'لا توجد في النموذج خانة تُكتب بالاسم "{of}".'],
        'not_typed_here' => ['"{of}" is not typed by hand. It follows from the books, from the other lines or from an approved rule.', 'لا يُكتب "{of}" يدوياً، فهو يُستخرج من الدفاتر أو من البنود الأخرى أو من قاعدة معتمدة.'],
        'currency_not_said' => ['Nothing says which currency this company keeps its books in. Record it on the company\'s page, then type the amount.', 'لا شيء يبيّن العملة التي تمسك بها هذه الشركة دفاترها. سجّلها في صفحة الشركة ثم اكتب المبلغ.'],
        'answer_not_readable' => ['"{of}" does not hold a value of its kind.', 'القيمة المكتوبة في "{of}" ليست من نوعها.'],
        'format_unknown' => ['This cannot be made in that format.', 'لا يمكن إعداده بهذه الصيغة.'],
        'held_by_fields' => ['Some fields are not filled.', 'بعض الخانات غير معبّأة.'],
        'held_by_document' => ['There is no document that holds the figures as they are now.', 'لا يوجد مستند يحمل الأرقام كما هي الآن.'],
        'held_by_validation' => ['The document has not passed its checks.', 'لم يجتز المستند فحوصه.'],
        'held_by_closes' => ['The books of this period are not all closed.', 'لم تُقفل دفاتر هذه الفترة كلها.'],
        'review_not_standing' => ['Nobody has reviewed this document as it is.', 'لم يراجع أحد هذا المستند كما هو.'],
        'not_in_review' => ['Ask for a review first.', 'اطلب المراجعة أولاً.'],
        'already_approved' => ['This filing is already approved.', 'هذا الإقرار معتمد من قبل.'],
        'already_waiting' => ['Somebody has already been asked, and has not answered yet.', 'سبق الطلب ولم يُبتّ فيه بعد.'],
        'nothing_waiting' => ['Nothing is waiting for a decision.', 'لا شيء بانتظار قرار.'],
        'figures_not_shown_to_you' => [
            'Your role does not include the figures in this filing, so you cannot approve it. Its page names the permission.',
            'دورك لا يشمل أرقام هذا الإقرار، فلا يمكنك اعتماده. وصفحته تذكر الصلاحية اللازمة.',
        ],
        'document_changed' => ['The file is not the one this request was made for.', 'الملف ليس هو الذي قُدِّم الطلب من أجله.'],

        // Handing it in.
        'not_approved' => ['No document of this filing has been approved.', 'لم يُعتمد أي مستند لهذا الإقرار.'],
        'approval_not_standing' => ['The approval was given to another document.', 'أُعطي الاعتماد لمستند آخر.'],
        'file_not_as_approved' => ['The file kept here is not the one that was approved.', 'الملف المحفوظ هنا ليس هو الذي اعتُمد.'],
        'submitted_in_the_future' => ['It cannot have been handed in at a time that has not come yet.', 'لا يمكن أن يكون قد قُدِّم في وقت لم يأتِ بعد.'],
        'nothing_to_show_for_it' => ['Give the authority\'s number for it or its receipt. If you have neither, say so.', 'اذكر رقم الجهة أو أرفق إيصالها. وإن لم يكن لديك أيٌّ منهما فصرّح بذلك.'],
        'outcome_in_the_future' => ['The answer cannot be dated on a day that has not come yet.', 'لا يمكن أن يكون تاريخ الرد في يوم لم يأتِ بعد.'],
        'outcome_before_submission' => ['The answer cannot be dated before the filing was handed in.', 'لا يمكن أن يسبق تاريخ الرد تاريخ التقديم.'],
        'receipt_already_recorded' => ['A receipt for this is already on record.', 'إيصال هذا التقديم مسجَّل من قبل.'],
        'outcome_already_recorded' => ['The authority\'s answer to this is already on record.', 'رد الجهة على هذا مسجَّل من قبل.'],
        'rejection_without_a_reason' => ['Write down the reason the authority gave.', 'اكتب السبب الذي ذكرته الجهة.'],
        'evidence_not_named' => ['An answer recorded from the authority\'s own document names that document.', 'الرد المأخوذ من مستند الجهة يذكر ذلك المستند.'],
        'its_system_said_otherwise' => ['The authority\'s system answered the opposite. If it has decided otherwise since, name the document that says so.', 'ردّ نظام الجهة بعكس ذلك. إن كانت الجهة قد غيّرت قرارها فاذكر المستند الذي يثبت ذلك.'],

        // Sending it from here.
        'sending_is_off' => ['Sending filings from this platform is switched off.', 'إرسال الإقرارات من هذه المنصة متوقف.'],
        'no_endpoint' => ['No address of this authority is on record.', 'لا يوجد عنوان مسجَّل لهذه الجهة.'],
        'unknown:endpoint' => ['There is no such address.', 'لا يوجد عنوان بهذا المعرّف.'],
        'verification_without_a_source' => ['Say where you saw that this is the authority\'s own address.', 'اذكر أين رأيت أن هذا هو عنوان الجهة.'],
        'endpoint_not_verified' => ['Nobody has confirmed that the address on record is the authority\'s own.', 'لم يؤكد أحد أن العنوان المسجَّل هو عنوان الجهة.'],
        'host_not_approved' => ['Nobody has allowed this platform to talk to that address.', 'لم يسمح أحد لهذه المنصة بالاتصال بذلك العنوان.'],
        'address_not_public' => ['The address on record is not one a public authority would use.', 'العنوان المسجَّل ليس مما تستخدمه جهة عامة.'],
        'no_connector' => ['This platform has no connection to that authority.', 'لا يوجد في هذه المنصة ربط بتلك الجهة.'],
        'no_answer' => ['The authority\'s system did not answer, so nobody knows whether it arrived. Ask the authority before trying again.', 'لم يردّ نظام الجهة، فلا يُعرف إن كان الإقرار قد وصل. اسأل الجهة قبل المحاولة من جديد.'],
        'earlier_sending_unanswered' => ['It was sent once before and no answer came. Find out from the authority whether it arrived and close that task. After that sending it again can be asked for.', 'أُرسل من قبل ولم يصل رد. اسأل الجهة هل وصل وأغلق تلك المهمة، وبعدها يمكن طلب إرساله من جديد.'],
        'not_sent_from_here' => ['It was not sent from this platform, so there is no system to ask about it.', 'لم يُرسل من هذه المنصة، فلا يوجد نظام يُسأل عنه.'],
        'no_reference_to_ask_about' => ['The authority gave no number to ask about it by.', 'لم تعطِ الجهة رقماً يُستفسر به عنه.'],
        'asked_and_not_answered' => ['The authority\'s system did not answer. What became of the filing is still not known.', 'لم يردّ نظام الجهة، ولا يزال مصير الإقرار غير معروف.'],
        'answer_not_understood' => [
            'The authority\'s system answered something this platform cannot take for a decision. It is kept as it came, and no decision is recorded.',
            'ردّ نظام الجهة بما لا يمكن لهذه المنصة أن تعدّه قراراً. حُفظ الرد كما ورد ولم يُسجَّل قرار.',
        ],
        'sending_not_approved' => ['No approval to send this document stands.', 'لا يوجد اعتماد قائم لإرسال هذا المستند.'],
        'invented_is_not_sent' => ['It is written on a form or in a taxonomy that was invented for trying the software. Nothing of that kind is sent to an authority.', 'أُعدّ على نموذج أو تصنيف مخترع لتجربة البرنامج، ولا يُرسل شيء من ذلك إلى جهة.'],
    ];

    /**
     * @param  list<string>  $problems
     * @param  array<string, array{en: string, ar: string}>  $named  what to call something the code names by its key
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $problems, array $named = []): array
    {
        $words = [];

        foreach ($problems as $problem) {
            // A key is quoted as somebody wrote it, unless there is a name for it.
            $key = explode(':', $problem, 2)[1] ?? '';
            $words[$key] = isset($named[$key]) ? [$named[$key]['en'], $named[$key]['ar']] : [$key, $key];
        }

        return ProblemSentences::explain(self::sentences(), self::OTHERWISE, array_values(array_unique($problems)), $words);
    }

    /**
     * The same, under the names a reason in a list of checks is given by.
     *
     * @param  list<string>  $problems
     * @param  array<string, array{en: string, ar: string}>  $named
     * @return list<array{code: string, message: string, message_ar: string}>
     */
    public static function say(array $problems, array $named = []): array
    {
        return array_map(
            static fn (array $said): array => ['code' => $said['code'], 'message' => $said['en'], 'message_ar' => $said['ar']],
            self::explain($problems, $named),
        );
    }

    public static function has(string $problem): bool
    {
        return isset(self::sentences()[$problem]) || isset(self::sentences()[explode(':', $problem, 2)[0]]);
    }

    /** @return array<string, array{0: string, 1: string}> the gate's own and a filing's */
    private static function sentences(): array
    {
        return [...ApprovalWords::SENTENCES, ...self::SENTENCES];
    }

    /** Why this version is not the one to use for a period that ends on this day. @return list<string> */
    public static function whyNotUsable(LegalFormDefinition|LegalFormLayout|LegalTaxonomy $published, int $authorityId, string $periodEnd): array
    {
        $kind = match ($published::class) {
            LegalTaxonomy::class => 'taxonomy',
            LegalFormLayout::class => 'layout',
            default => 'form',
        };

        return array_values(array_filter([
            (int) $published->authority_id !== $authorityId ? $kind.'_of_another_authority' : null,
            match (true) {
                $published->isApproved() => null,
                $published->status === LegalFormDefinition::RETIRED => $kind.'_retired',
                default => $kind.'_not_approved',
            },
            $published->isFor($periodEnd) ? null : $kind.'_not_for_this_period',
        ]));
    }
}
