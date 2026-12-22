/// What several forms of the center ask for, each as one question: whose record it is, where, which
/// paper shows it, and which text of the law it was read in. The web's `composables/useChoices.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/legal_choices.dart';
import '../../../data/repositories.dart' show LegalRepository;
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import 'act_sheet.dart';
import 'choosing.dart';

/// Today where the business is, as a form begins with it.
String get today => isoDay(Formats.toBusiness(DateTime.now()));

/// The entities of the companies being looked at, as the center last listed them for these or as the
/// server does now.
Future<List<Json>> entitiesInView(AuthController auth, FiltersController filters) async {
  final companies = {...filters.companyIds};
  final known = filters.legal.directoryFor(companies);
  if (known != null) return rowsOf(known['data']);

  final directory = await LegalRepository(auth.api).entities();
  filters.legal.remember(companies, directory);

  return rowsOf(directory['data']);
}

/// Whose record it is, taken apart into what a request says: the entity, and its company.
Json heldBy(Json body) {
  final [entity, company] = '${body['holder']}'.split(':');

  return {
    'legal_entity_id': int.parse(entity),
    'company_id': int.parse(company),
    for (final MapEntry(key: name, :value) in body.entries)
      if (name != 'holder') name: value,
  };
}

class Asking {
  Asking(BuildContext context, AuthController auth)
    : strings = Strings.of(context),
      formats = formatsOf(context),
      choices = LegalChoices(auth.api);

  final Strings strings;
  final Formats formats;
  final LegalChoices choices;

  /// One of a closed list the server names in code, each word under [said].
  List<Choice> named(Iterable<String> codes, String said) => [
    for (final code in codes) (code, strings('$said.$code'), null),
  ];

  /// Every entity with each company it is verified to run.
  Future<List<Choice>> holders() async => holdersOf(strings, await choices.entities());

  FormAsk holder(List<Choice> holders) =>
      pickAsk('holder', strings('legal.shared.entity'), choices: holders, required: true);

  /// Nothing to choose where there is only one.
  static Json onlyHolder(List<Choice> holders) =>
      holders.length == 1 ? {'holder': holders.single} : const {};

  /// Countries and the parts of them, as the center has them on record.
  Future<List<Choice>> places() async => [
    for (final place in await choices.places()) ('${place['id']}', placeName(strings, place), null),
  ]..sort((a, b) => a.$2.compareTo(b.$2));

  FormAsk country(String name, {String? label, bool required = false, String? hint}) => pickAsk(
    name,
    label ?? strings('legal.shared.country'),
    choices: [
      for (final MapEntry(key: code, value: said) in countriesOf(strings).entries)
        (code, said, null),
    ],
    required: required,
    hint: hint,
  );

  /// A country already known, as [country] holds it.
  Choice? countryHeld(Object? code) =>
      code == null ? null : ('$code', countryName(strings, code)!, null);

  FormAsk language(String name, String label) => pickAsk(
    name,
    label,
    choices: [
      for (final MapEntry(key: code, value: said) in languagesOf(strings).entries)
        (code, said, null),
    ],
    required: true,
  );

  Choice languageHeld(String code) => (code, languageName(strings, code)!, null);

  Future<FormAsk> authority(int place) async => pickAsk(
    'authority_id',
    strings('legal.shared.authority'),
    hint: strings('legal.shared.authorityHint'),
    choices: [
      for (final row in await choices.authorities(place))
        ('${row['id']}', nameOf(strings, row) ?? '', null),
    ],
  );

  /// A copy kept in this entity's archive.
  FormAsk paper(
    int entity, {
    String name = 'legal_document_id',
    String? label,
    String? hint,
    bool required = false,
  }) => pickAsk(
    name,
    label ?? strings('legal.shared.paper'),
    required: required,
    hint: hint ?? (required ? null : strings('legal.shared.paperHint')),
    search: (words) async => words.length < 2
        ? const []
        : [
            for (final row in (await choices.papers(entity, words)).take(20))
              if (row['withheld'] != true && titleOf(strings, row) != null)
                (
                  '${row['id']}',
                  titleOf(strings, row)!,
                  row['issued_on'] == null ? null : formats.date('${row['issued_on']}'),
                ),
          ],
  );

  /// A paper already named, as [paper] holds it.
  Choice? paperHeld(Object? raw) => switch (mapOrNull(raw)) {
    final row? => ('${row['id']}', titleOf(strings, row) ?? strings('legal.shared.withheld'), null),
    null => null,
  };

  /// A version of the law somebody has read and accepted.
  FormAsk acceptedText(String name, {String? label}) => pickAsk(
    name,
    label ?? strings('legal.shared.acceptedText'),
    hint: strings('legal.shared.acceptedTextHint'),
    search: (words) async => [
      for (final row in await choices.acceptedTexts(words))
        ('${row['id']}', nameOf(strings, row) ?? '', row['version_label'] as String?),
    ],
  );
}

List<Choice> holdersOf(Strings strings, List<Json> entities) {
  List<Json> companies(Json entity) => [
    for (final link in rowsOf(entity['company_links']))
      if (link['link_state'] == 'verified') link,
  ];

  return [
    for (final entity in entities)
      for (final link in companies(entity))
        (
          '${entity['id']}:${link['company_id']}',
          legalEntityName(strings, entity),
          companies(entity).length == 1 ? null : '${link['company_name']}',
        ),
  ];
}

/// "Dubai (United Arab Emirates)" where a place is part of another.
String placeName(Strings strings, Json place) {
  final name = nameOf(strings, place) ?? '';
  final within =
      nameOf(strings, place['parent']) ?? inLanguage(strings, place['within'], place['within_ar']);

  return within == null ? name : '$name ($within)';
}
