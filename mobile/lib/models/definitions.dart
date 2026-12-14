/// How each figure is produced.
///
/// A dashboard that cannot explain its own numbers is a dashboard nobody should act on, so
/// every figure the app shows has an entry here: where it is read from, how it is worked
/// out, which date it is counted against, what happens to the currency, when it cannot be
/// produced at all, and what to read with care.
///
/// The server filters the list to what the caller may see, so the explanations never
/// describe a figure the reader's role hides.
library;

/// One figure's explanation, in both languages.
///
/// Every field is carried twice. Where a translation is missing the English is shown rather
/// than a blank: a missing explanation is worse than a foreign one, and silence here reads
/// as "nobody knows where this number comes from".
class KpiDefinition {
  const KpiDefinition({
    required this.key,
    required this.name,
    this.nameAr,
    this.source,
    this.sourceAr,
    this.formula,
    this.formulaAr,
    this.dateBasis,
    this.dateBasisAr,
    this.currency,
    this.currencyAr,
    this.unavailableWhen,
    this.unavailableWhenAr,
    this.caution,
    this.cautionAr,
  });

  final String key;
  final String name;
  final String? nameAr;
  final String? source;
  final String? sourceAr;
  final String? formula;
  final String? formulaAr;
  final String? dateBasis;
  final String? dateBasisAr;
  final String? currency;
  final String? currencyAr;
  final String? unavailableWhen;
  final String? unavailableWhenAr;
  final String? caution;
  final String? cautionAr;

  String titleIn(String locale) =>
      locale == 'ar' ? ((nameAr?.isNotEmpty ?? false) ? nameAr! : name) : name;

  /// The field named by [field], in the reader's language, falling back to English.
  ///
  /// Fields: `source`, `formula`, `date_basis`, `currency`, `unavailable_when`, `caution`.
  String? say(String field, String locale) {
    final (en, ar) = switch (field) {
      'source' => (source, sourceAr),
      'formula' => (formula, formulaAr),
      'date_basis' => (dateBasis, dateBasisAr),
      'currency' => (currency, currencyAr),
      'unavailable_when' => (unavailableWhen, unavailableWhenAr),
      'caution' => (caution, cautionAr),
      _ => (null, null),
    };

    final preferred = locale == 'ar' ? ar : en;
    final text = (preferred?.isNotEmpty ?? false) ? preferred : en;

    return (text?.isNotEmpty ?? false) ? text : null;
  }

  /// True when [needle] appears anywhere a reader might look for it — either language's
  /// name, the identifier, the source or the formula.
  bool matches(String needle) {
    final term = needle.trim().toLowerCase();
    if (term.isEmpty) return true;

    return [
      name,
      nameAr,
      key,
      source,
      sourceAr,
      formula,
      formulaAr,
    ].whereType<String>().any((text) => text.toLowerCase().contains(term));
  }

  factory KpiDefinition.from(String key, Map<String, dynamic> map) => KpiDefinition(
    key: key,
    name: '${map['name'] ?? key}',
    nameAr: map['name_ar'] as String?,
    source: map['source'] as String?,
    sourceAr: map['source_ar'] as String?,
    formula: map['formula'] as String?,
    formulaAr: map['formula_ar'] as String?,
    dateBasis: map['date_basis'] as String?,
    dateBasisAr: map['date_basis_ar'] as String?,
    currency: map['currency'] as String?,
    currencyAr: map['currency_ar'] as String?,
    unavailableWhen: map['unavailable_when'] as String?,
    unavailableWhenAr: map['unavailable_when_ar'] as String?,
    caution: map['caution'] as String?,
    cautionAr: map['caution_ar'] as String?,
  );
}

/// The catalogue, with the server's own note about where the figures come from.
class DefinitionsAnswer {
  const DefinitionsAnswer({
    required this.definitions,
    this.reportingCurrency,
    this.timezone,
    this.note,
    this.noteAr,
  });

  final List<KpiDefinition> definitions;
  final String? reportingCurrency;
  final String? timezone;
  final String? note;
  final String? noteAr;

  String? noteIn(String locale) => locale == 'ar' ? (noteAr ?? note) : note;

  static DefinitionsAnswer from(Map<String, dynamic> body) {
    final meta = (body['meta'] as Map?)?.cast<String, dynamic>() ?? const {};
    final data = body['data'];

    // The server keys the catalogue by identifier, which JSON gives back as an object. An
    // empty catalogue encodes as `[]` rather than `{}`, so both shapes are read.
    final entries = <KpiDefinition>[];

    if (data is Map) {
      for (final entry in data.entries) {
        final value = entry.value;
        if (value is Map) {
          entries.add(KpiDefinition.from('${entry.key}', value.cast<String, dynamic>()));
        }
      }
    } else if (data is List) {
      for (final row in data.whereType<Map>()) {
        final map = row.cast<String, dynamic>();
        entries.add(KpiDefinition.from('${map['key'] ?? ''}', map));
      }
    }

    return DefinitionsAnswer(
      definitions: entries,
      reportingCurrency: meta['reporting_currency'] as String?,
      timezone: meta['timezone'] as String?,
      note: meta['note'] as String?,
      noteAr: meta['note_ar'] as String?,
    );
  }
}
