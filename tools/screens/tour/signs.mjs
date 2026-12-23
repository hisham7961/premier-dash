/*
 * How a text shows that something is wrong with it, whatever it says and whichever client drew it.
 */

/** The kind of fault, the sign of it, and what is said about it. The first that fits is told. */
export const SIGNS = [
    ['nothing', /\b(undefined|NaN|Infinity|Invalid Date)\b|\[object |(^|\s)null(\s|$)/, 'says'],
    ['code', /[{[]\s*"[\w-]+"\s*:/, 'a record as a machine writes it'],
    ['dictionary', /(^|\s)[a-z][A-Za-z0-9]*(\.[a-z][A-Za-z0-9_]*){1,6}(\s|$)/, 'a word that is in no dictionary'],
    ['code', /(^|[\s("'])[a-z][a-z0-9]*(_[a-z0-9]+)+($|[\s.,:;)"'])/, 'a code where a person reads'],
    ['code', /(^|\s)[A-Z][A-Z0-9]*(_[A-Z0-9]+)+($|[\s.,:;)])/, 'a code where a person reads'],
    ['blank', /\{\w+\}|(^|\s):[a-z][a-z_]{2,}\b/, 'a place that nothing was written into'],
    ['markup', /&(amp|nbsp|lt|gt|quot|#\d+);|<\/?[a-z][a-z0-9]*>/, 'markup'],
    ['time', /\b\d{4}-\d{2}-\d{2}T\d|\b\d{4}-\d{2}-\d{2} \d{2}:\d{2}/, 'a time as a machine writes it'],
    ['time', /(^|[\s(])(19|20)\d{2}-\d{2}-\d{2}($|[\s,.)])/, 'a day as a machine writes it'],
    ['digits', /[\u0660-\u0669\u06f0-\u06f9]/, 'digits that are not the Western ones'],
    ['style', /[\u2190-\u2194\u21d0-\u21d4\u2794\u279c]/, 'an arrow typed as a letter'],
    ['style', / \u00b7 | \u2022 /, 'a dot between two parts of a line'],
    ['style', /\u00a7|\bV[345]\b(?!\.)/, 'a word about how this was built'],
    ['style', /\b(NOT|NEVER|ONLY|ALWAYS|MUST|CANNOT)\b/, 'capitals for emphasis'],
    ['plural', /(^|\s)(?:[3-9]|10) (?:يوم|شهر|سنة|ساعة|دقيقة|سجل|مستند|قاعدة|دولة|واجب|موعد|فترة|كيان|شركة|سطر|ملف|مهمة|طلب|عقد|بند|سؤال|مرة)(?:\s|$|[.،)])/, 'a number and a noun that do not agree'],
    ['plural', /(^|\s)[1-9][1-9] (?:أيام|أشهر|شهور|سنوات|ساعات|دقائق|سجلات|مستندات|قواعد|دول|واجبات|مواعيد|فترات|كيانات|شركات|سطور|أسطر|ملفات|مهام|طلبات|عقود|بنود|أسئلة|مرات)(?:\s|$|[.،)])/, 'a number and a noun that do not agree'],
    ['plural', /(^|\s)1 (?:\w+ )?(?:accounts|advisers|agreements|amounts|answers|approvals|articles|assumptions|cases|changes|checks|clauses|comments|companies|contracts|copies|countries|customers|days|deadlines|decisions|documents|drafts|duties|engagements|entities|figures|files|filings|findings|fines|hours|invoices|items|letters|licences|lines|markets|matters|meetings|minutes|months|notices|obligations|orders|others|owners|pages|papers|parties|passages|payments|people|periods|places|products|purchases|questions|reasons|records|registrations|reminders|reports|requests|returns|reviews|risks|rooms|rows|rules|scenarios|shares|sites|sources|steps|studies|suppliers|tasks|texts|topics|transactions|versions|warnings|weeks|years)\b/, 'one of something, said as many'],
];

/** Addresses, files, machines and the number of a rule are written with dots and underscores, and are neither keys nor codes. */
export const A_NAME = /[a-z_]\.[a-z_]+ \d{4}\.\d+\.\d+\b|\.(com|org|net|gov|test|example|invalid|kw|ae|sa|io|pdf|xml|xsd|json|xlsx?|csv|tsv|txt|md|ods|docx?|png|jpe?g)\b|:\/\/|@/i;

/** What is written in each language, and a run of words in the other one. */
export const LETTERS = {
    ar: {
        mine: /[\u0621-\u064a]/,
        foreign: /[A-Za-z][A-Za-z'’-]*(?:[\s,.:;()&/%-]+(?:[A-Za-z][A-Za-z'’-]*|\d[\d,./-]*))*[.!?]?/g,
    },
    en: {
        mine: /[A-Za-z]/,
        foreign: /[\u0621-\u0652\u0670-\u06d3]+(?:[\s\u060c\u061b.:()/-]+(?:[\u0621-\u0652\u0670-\u06d3]+|\d[\d,./-]*))*[.\u061f!]?/g,
    },
};
