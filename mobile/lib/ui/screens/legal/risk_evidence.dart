/// What shows that a risk is so: each piece of evidence with the paper it is, where it comes from, the
/// fingerprint of its file and the figures it bears on.
///
/// Papers somebody linked to the risk from their own page stand beneath. They are evidence once
/// somebody takes them as such and says what they show. The rules are the web's (`RiskEvidence.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords;
import 'choosing.dart';
import 'common_asks.dart' show Asking;
import 'duty_pieces.dart' show linkerOf;
import 'paper_pieces.dart';
import 'risk_acts.dart' show risksOf;
import 'risk_words.dart';
import 'tax_pieces.dart' show settled;

class RiskEvidence extends StatelessWidget {
  const RiskEvidence({super.key, required this.desk, required this.risk, this.isAlways = true});

  final Desk desk;
  final Json risk;

  /// It stands without a piece as well. False where the page asks for the first one already.
  final bool isAlways;

  /// A paper by its title, or that it is there where its reader may not open it.
  static String _titled(Strings strings, Json paper) =>
      titleOf(strings, paper) ?? strings('legal.risk.evidence.paperOutOfSight');

  bool get _mayAdd => desk.mayOblige && risk['is_closed'] != true;

  /// Puts one more piece on record. With a [paper] that is linked to the risk already, that one is offered.
  RecordAct adds(BuildContext context, [Json? paper]) {
    final strings = Strings.of(context);

    return RecordAct.asking(
      strings('legal.risk.evidence.${paper == null ? 'add' : 'take'}'),
      () => ReadySheet<Json>(
        load: risksOf(desk).vocabulary,
        builder: (context, words) => _sheet(context, strings, words, paper),
      ),
      quiet: paper != null,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final evidence = rowsOf(risk['evidence']);
    final tied = rowsOf(risk['tied_papers']);
    final link = linkerOf(context, desk);
    Future<void> done(Object answer) => settled(context, answer);
    // What all of them agree on is said once under them.
    String? agreed(String Function(Json item) says) {
      final words = {for (final item in evidence) says(item)};

      return words.length == 1 ? words.single : null;
    }

    final shared = [
      for (final says in [_source, _print, _filed]) ?agreed((item) => says(context, item)),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (evidence.isNotEmpty || isAlways)
          RowPanel(
            title: strings('legal.risk.evidence.title'),
            about: evidence.isEmpty ? strings('legal.risk.evidence.none') : null,
            foot: _mayAdd ? ActRow([adds(context)], done: done) : null,
            children: [
              for (final item in evidence) _row(context, strings, item, shared),
              if (shared.isNotEmpty) SmallWords(shared),
            ],
          ),
        if (tied.isNotEmpty)
          RowPanel(
            title: strings('legal.risk.evidence.tied'),
            about: strings('legal.risk.evidence.tiedNote'),
            children: [
              for (final paper in tied)
                EntryRow(
                  name: named(_titled(strings, paper)),
                  goesOn: paper['to'] != null,
                  onTap: paper['to'] == null ? null : link('${paper['to']}'),
                  beneath: _mayAdd && paper['to'] != null
                      ? ActRow([adds(context, paper)], done: done)
                      : null,
                ),
            ],
          ),
      ],
    );
  }

  static String _source(BuildContext context, Json item) =>
      Strings.of(context).or('legal.risk.source.${item['provenance']}', '${item['provenance']}');

  static String _print(BuildContext context, Json item) {
    final strings = Strings.of(context);
    final digest = item['content_digest'];
    final print = digest == null
        ? strings('legal.risk.evidence.noFingerprint')
        : isolated('$digest'.substring(0, '$digest'.length.clamp(0, 12)));

    return '${strings('legal.risk.evidence.fingerprint')}: $print';
  }

  static String _filed(BuildContext context, Json item) => together(Strings.of(context), [
    isolated(formatsOf(context).date('${item['recorded_at'] ?? ''}')),
    if (item['recorded_by'] case final who?) named(who),
  ]);

  AskSheet _sheet(BuildContext context, Strings strings, Json words, Json? paper) {
    final asking = Asking(context, desk.auth);
    String word(String key) => strings('legal.risk.evidence.$key');

    return AskSheet(
      title: word('add'),
      about: riskTitle(strings, risk),
      action: word('attach'),
      held: {
        'kept': 'filed',
        'legal_document_id': ?asking.paperHeld(paper),
        'kind': 'document',
        'provenance': 'observed',
      },
      asks: (answers) => [
        FormAsk.choice(
          'kept',
          word('where'),
          asking.named(const ['filed', 'elsewhere'], 'legal.risk.evidence.kept'),
          required: true,
        ),
        if (answers['kept'] == 'elsewhere')
          FormAsk.words('reference', word('reference'), hint: word('referenceHint'), required: true)
        else
          asking.paper(desk.entityId, hint: word('paperHint'), required: true),
        FormAsk.choice(
          'kind',
          word('kind'),
          asking.named(evidenceKinds, 'legal.risk.evidenceKind'),
          required: true,
        ),
        FormAsk.choice(
          'provenance',
          word('source'),
          asking.named(evidenceSources, 'legal.risk.source'),
          required: true,
        ),
        FormAsk.words('description', word('says'), lines: 3),
        severalAsk('affects', word('affects'), [
          for (final figure in rowsOf(words['affected_figures']))
            (
              '${figure['code']}',
              inLanguage(strings, figure['label'], figure['label_ar']) ?? '${figure['code']}',
              null,
            ),
        ], hint: word('affectsHint')),
      ],
      send: (body) async {
        await risksOf(desk).addEvidence(idOf(risk['id']), body..remove('kept'));

        return word('added');
      },
    );
  }

  /// A paper goes by its title, and anything else by what it was called when it was put on record.
  Widget _row(BuildContext context, Strings strings, Json item, List<String> shared) {
    final paper = mapOrNull(item['document']);
    final to = paper?['to'];
    final affects = [
      for (final figure in rowsOf(item['affects']))
        ?inLanguage(strings, figure['label'], figure['label_ar']),
    ];

    return EntryRow(
      name: named(
        paper == null
            ? item['reference'] ?? strings('legal.risk.withheld')
            : _titled(strings, paper),
      ),
      about: [
        strings('legal.risk.evidenceKind.${item['kind']}'),
        if (item['description'] != null) written('${item['description']}'),
        if (affects.isNotEmpty)
          strings('legal.risk.evidence.bearsOn', {'figures': formatsOf(context).list(affects)}),
        for (final says in [_filed, _source, _print])
          if (says(context, item) case final words when !shared.contains(words)) words,
      ].join('\n'),
      goesOn: to != null,
      onTap: to == null ? null : linkerOf(context, desk)('$to'),
    );
  }
}
