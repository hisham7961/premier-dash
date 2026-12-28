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
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart' show Asking;
import 'duty_pieces.dart' show linkerOf;
import 'paper_pieces.dart';
import 'risk_acts.dart' show risksOf;
import 'risk_words.dart';
import 'tax_pieces.dart' show settled;

class RiskEvidence extends StatelessWidget {
  const RiskEvidence({super.key, required this.desk, required this.risk});

  final Desk desk;
  final Json risk;

  /// A paper by its title, or that it is there where its reader may not open it.
  static String _titled(Strings strings, Json paper) =>
      titleOf(strings, paper) ?? strings('legal.risk.evidence.paperOutOfSight');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final evidence = rowsOf(risk['evidence']);
    final tied = rowsOf(risk['tied_papers']);
    final mayAdd = desk.mayOblige && risk['is_closed'] != true;
    final link = linkerOf(context, desk);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Panel(
          title: strings('legal.risk.evidence.title'),
          note: evidence.isEmpty ? strings('legal.risk.evidence.none') : null,
          rows: [for (final item in evidence) _row(context, strings, item)],
          foot: mayAdd ? _acts(context, strings, 'add') : null,
        ),
        if (tied.isNotEmpty)
          Panel(
            title: strings('legal.risk.evidence.tied'),
            note: strings('legal.risk.evidence.tiedNote'),
            rows: [
              for (final paper in tied)
                PanelRow(
                  children: [
                    if (paper['to'] == null)
                      Text(named(_titled(strings, paper)), style: theme.textTheme.bodyLarge)
                    else ...[
                      LinkText(named(_titled(strings, paper)), onTap: link('${paper['to']}')),
                      if (mayAdd) _acts(context, strings, 'take', paper),
                    ],
                  ],
                ),
            ],
          ),
      ],
    );
  }

  /// With a [paper] that is linked to the risk already, that one is offered.
  Widget _acts(BuildContext context, Strings strings, String key, [Json? paper]) => ActRow([
    RecordAct.asking(
      strings('legal.risk.evidence.$key'),
      () => ReadySheet<Json>(
        load: risksOf(desk).vocabulary,
        builder: (context, words) => _sheet(context, strings, words, paper),
      ),
      quiet: paper != null,
    ),
  ], done: (answer) => settled(context, answer));

  AskSheet _sheet(BuildContext context, Strings strings, Json words, Json? paper) {
    final asking = Asking(context, desk.auth);
    String word(String key) => strings('legal.risk.evidence.$key');

    return AskSheet(
      title: word('add'),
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
  Widget _row(BuildContext context, Strings strings, Json item) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final formats = formatsOf(context);
    final paper = mapOrNull(item['document']);
    final digest = item['content_digest'];
    final affects = [
      for (final figure in rowsOf(item['affects']))
        ?inLanguage(strings, figure['label'], figure['label_ar']),
    ];
    final name = named(
      paper == null ? item['reference'] ?? strings('legal.risk.withheld') : _titled(strings, paper),
    );

    return PanelRow(
      children: [
        if (paper?['to'] case final to?)
          LinkText(name, onTap: linkerOf(context, desk)('$to'))
        else
          Text(name, style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500)),
        if (item['description'] != null)
          Text(written('${item['description']}'), style: theme.textTheme.bodyMedium),
        if (affects.isNotEmpty)
          ProseText(
            strings('legal.risk.evidence.bearsOn', {'figures': formats.list(affects)}),
            style: theme.textTheme.bodyMedium,
          ),
        Text(
          together(strings, [
            strings('legal.risk.evidenceKind.${item['kind']}'),
            isolated(formats.date('${item['recorded_at'] ?? ''}')),
            if (item['recorded_by'] case final who?) named(who),
          ]),
          style: small,
        ),
        Text(
          strings.or('legal.risk.source.${item['provenance']}', '${item['provenance']}'),
          style: small,
        ),
        Text(
          '${strings('legal.risk.evidence.fingerprint')}: '
          '${digest == null ? strings('legal.risk.evidence.noFingerprint') : isolated('$digest'.substring(0, '$digest'.length.clamp(0, 12)))}',
          style: small,
        ),
      ],
    );
  }
}
