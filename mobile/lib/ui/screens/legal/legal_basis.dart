/// What a legal answer stands on, as the application recorded it while the answer was being made: how
/// far it is settled, whose figures it holds, and what every reading discloses about itself.
///
/// None of it is the model's. What nothing could establish is said to be not established, because a
/// line left out would read as if there were nothing to say.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'compliance_pieces.dart' show StateChip;
import 'legal_links.dart';
import 'paper_pieces.dart';

/// What a record an answer names is called. Where the answer is about several legal entities it says
/// whose the record is: two of them can hold a document of the same name.
String citedFrom(Strings strings, Json? legal, Object? label, Object? entity) {
  final entities = rowsOf(legal?['entities']);
  final whose = entities.length < 2
      ? null
      : nameOf(strings, entities.where((one) => one['id'] == entity).firstOrNull);

  return whose == null
      ? '$label'
      : strings('assistant.basis.ofEntity', {'what': named(label), 'entity': named(whose)});
}

class LegalBasis extends StatelessWidget {
  const LegalBasis(this.legal, {super.key, required this.auth, required this.filters});

  /// The `legal` part of an answer.
  final Json legal;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final readings = rowsOf(legal['readings']);
    final left = idOf(legal['readings_left_out'] ?? 0);
    final about = [
      for (final one in rowsOf(legal['entities'])) isolated(nameOf(strings, one) ?? ''),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Divider(height: 1),
        const SizedBox(height: Space.three),
        Wrap(
          spacing: 10,
          runSpacing: Space.one,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            _Standing(legal['standing']),
            if (legal['draft'] == true) StateChip(strings('assistant.basis.draft'), Signal.none),
            if (about.isNotEmpty)
              Text(
                formatsOf(context).list(about),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
          ],
        ),
        if (readings.isNotEmpty)
          FoldRow(
            name: strings('assistant.basis.title'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (index, reading) in readings.indexed) ...[
                  if (index > 0)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: Space.three),
                      child: Divider(height: 1),
                    ),
                  _Reading(
                    reading,
                    legal: legal,
                    alone: readings.length == 1,
                    auth: auth,
                    filters: filters,
                  ),
                ],
                if (left > 0)
                  Padding(
                    padding: const EdgeInsets.only(top: Space.three),
                    child: ProseText(
                      strings.plural('assistant.basis.leftOut', left),
                      style: context.type.bodySmall,
                    ),
                  ),
              ],
            ),
          ),
      ],
    );
  }
}

class _Standing extends StatelessWidget {
  const _Standing(this.standing);

  final Object? standing;

  @override
  Widget build(BuildContext context) =>
      StateChip(Strings.of(context)('assistant.basis.standing.$standing'), switch (standing) {
        'grounded' => Signal.positive,
        'uncertain' => Signal.warning,
        _ => Signal.none,
      });
}

typedef _Line = ({String text, VoidCallback? open, String? note});

/// What one tool read, field by field in the order the web says them.
class _Reading extends StatelessWidget {
  const _Reading(
    this.reading, {
    required this.legal,
    required this.alone,
    required this.auth,
    required this.filters,
  });

  final Json reading;
  final Json legal;

  /// The only one of the answer, which then stands as the answer does.
  final bool alone;
  final AuthController auth;
  final FiltersController filters;

  /// Each with its lines, or with what it means that there are none.
  List<(String, List<_Line>, String)> _fields(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Json? values]) => strings('assistant.basis.$key', values);
    String day(Object? date) => named(formats.date('$date'));
    VoidCallback? opens(Object? href) =>
        legalLink(context, href as String?, auth: auth, filters: filters);
    List<_Line> plain(Iterable<String?> texts) => [
      for (final text in texts.nonNulls) (text: text, open: null, note: null),
    ];

    final told = mapOf(reading['disclosure']);
    final evidence = rowsOf(told['evidence']);
    final more = idOf(reading['evidence_total'] ?? 0) - evidence.length;
    final version = mapOrNull(told['source_version']);
    final fresh = mapOf(told['freshness']);

    return [
      (
        'evidence',
        [
          for (final record in evidence)
            (
              text: isolated(citedFrom(strings, legal, record['label'], record['legal_entity_id'])),
              open: opens(record['href']),
              note: null,
            ),
          if (more > 0) ...plain([strings.plural('assistant.basis.evidenceMore', more)]),
        ],
        word('noEvidence'),
      ),
      (
        'version',
        [
          if (version != null)
            for (final one in [version, ...rowsOf(version['also'])])
              (
                text: word('versionLine', {
                  'rule': named(inLanguage(strings, one['title'], one['title_ar']) ?? one['rule']),
                  'version': named(one['version_label']),
                }),
                open: opens(one['href']),
                note: switch (one) {
                  {'status': != 'in_force'} => word('notInForce'),
                  {'in_force_from': final from, 'in_force_to': final String to} => word('between', {
                    'from': day(from),
                    'to': day(to),
                  }),
                  {'in_force_from': final String from} => word('since', {'from': day(from)}),
                  _ => null,
                },
              ),
        ],
        word('notKnown'),
      ),
      (
        'assumptions',
        plain([for (final one in listOf(told['assumptions'])) saidOf(strings, one)]),
        word('noAssumptions'),
      ),
      ('applies', plain([saidOf(strings, told['applicability_basis'])]), word('notKnown')),
      (
        'freshness',
        plain([
          if (fresh['law_as_of'] case final String date) word('law', {'date': day(date)}),
          if (fresh['data_as_of'] case final String date) word('data', {'date': day(date)}),
        ]),
        word('notKnown'),
      ),
      ('uncertainty', plain([saidOf(strings, told['uncertainty'])]), word('notKnown')),
      ('missing', plain([saidOf(strings, told['missing_prerequisite'])]), word('noMissing')),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Wrap(
          spacing: 10,
          runSpacing: 6,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(saidOf(strings, reading['title']) ?? '', style: text.titleSmall),
            if (!alone) _Standing(mapOf(reading['grounding'])['state']),
          ],
        ),
        for (final (field, lines, none) in _fields(context))
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(strings('assistant.basis.$field'), style: text.bodySmall),
                if (lines.isEmpty)
                  Text(
                    none,
                    style: text.bodyMedium?.copyWith(color: PremierColors.of(context).muted),
                  ),
                for (final line in lines) ...[
                  if (line.open == null)
                    ProseText(line.text, style: text.bodyMedium)
                  else
                    LinkText(line.text, onTap: line.open),
                  if (line.note case final note?) ProseText(note, style: text.bodySmall),
                ],
              ],
            ),
          ),
      ],
    );
  }
}
