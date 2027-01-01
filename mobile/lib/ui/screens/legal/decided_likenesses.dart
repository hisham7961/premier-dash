/// What somebody decided about each name that looked like one on a sanctions list.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'compliance_pieces.dart';
import 'legal_links.dart';
import 'paper_pieces.dart' show QuoteText;

/// Who was compared with whom, what was decided, by whom, when and why.
///
/// A party confirmed to be the listed one stands first and stays marked until somebody takes the
/// mark off and says why. Its risk is opened and closed on the register of risks. A name set aside
/// is said to be somebody else, and never to be clear.
class DecidedLikenesses extends StatelessWidget {
  const DecidedLikenesses(this.desk, this.decisions, this.words, {super.key, this.counted});

  /// How many parties are confirmed to be on a list, in words.
  final String? counted;

  final ComplianceDesk desk;

  /// `meta.decisions` and `meta.words` of the comparisons.
  final List<Json> decisions;
  final Json words;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    // What still asks something of somebody, before what was set aside.
    bool stands(Json one) => one['marked'] == true || one['adjudication'] == 'inconclusive';
    final settled = [
      for (final one in decisions)
        if (!stands(one)) one,
    ];

    final marked = [
      for (final one in decisions)
        if (one['marked'] == true) one,
    ];
    final rows = [
      for (final one in decisions)
        if (stands(one) && one['marked'] != true) _row(context, strings, one),
      if (settled.isNotEmpty)
        CalmLine(
          strings('legal.compliance.screening.settled', {
            'n': formatsOf(context).count(settled.length),
          }),
          [for (final one in settled) isolated('${one['subject_label']}')],
          [for (final one in settled) _row(context, strings, one)],
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Whom somebody confirmed to be the listed one: at risk, and so on coral.
        if (marked.isNotEmpty)
          Tile(
            block: (hues) => hues.coral,
            title: strings('legal.compliance.screening.decided'),
            about: counted,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final one in marked) _row(context, strings, one)],
              ),
            ),
          ),
        if (rows.isNotEmpty)
          RowPanel(
            title: marked.isEmpty ? strings('legal.compliance.screening.decided') : null,
            children: rows,
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, Json one) {
    final formats = formatsOf(context);
    final lifted = mapOrNull(one['lifted']);
    final risk = one['open_risk_id'] ?? one['risk_id'];
    final open = risk == null
        ? null
        : legalLink(
            context,
            '/legal/risks/$risk?entity=${desk.entityId}',
            auth: desk.auth,
            filters: desk.filters,
          );

    String by(String key, Object? name, Object? at) => strings('legal.compliance.screening.$key', {
      'name': isolated('$name'),
      'when': formats.dateTime('$at'),
    });

    return EntryRow(
      name: isolated('${one['subject_label']}'),
      state: NewsMark(
        wordFor(strings, words['adjudications'], one['adjudication']),
        // One whose mark was taken off is no longer said in the colour of one that stands.
        news: lifted == null ? newsOf(one['adjudication']) : News.calm,
      ),
      about: [
        wordFor(strings, words['subject_kinds'], one['subject_kind']),
        strings('legal.compliance.screening.listedAs', {
          'name': isolated('${one['name_on_list']}'),
          'reference': isolated('${one['reference']}'),
          'list': listCalled(strings, formats, one['list']),
        }),
        by('decidedBy', one['decided_by'], one['decided_at']),
        if (countOf(one['times']) > 1)
          strings('legal.compliance.screening.times', {'n': formats.count(countOf(one['times']))}),
        if (one['marked'] == true && one['open_risk_id'] == null)
          strings('legal.compliance.screening.noRisk'),
      ].join('\n'),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          QuoteText('${one['reason']}'),
          if (lifted != null) ...[
            SmallWords([by('liftedBy', lifted['by'], lifted['at'])]),
            QuoteText('${lifted['reason']}'),
          ],
          if (open != null) LinkLine(strings('legal.compliance.listed.risk'), open),
          if (one['marked'] == true) _acts(strings, one),
        ],
      ),
    );
  }

  Widget _acts(Strings strings, Json one) {
    final id = idOf(one['id']);
    final name = {'name': isolated('${one['subject_label']}')};

    return ActBar(
      firm: false,
      first: one['open_risk_id'] == null && desk.mayWrite
          ? PageAct.asking(
              strings('legal.compliance.screening.recordRisk'),
              (context) => desk.ask(
                context,
                title: strings('legal.compliance.screening.riskTitle'),
                note: strings('legal.compliance.screening.riskNote', name),
                action: strings('legal.compliance.screening.recordRisk'),
                questions: riskQuestions(strings, words),
                save: (sent) => desk.repository.riskOfMatch(id, sent),
              ),
            )
          : null,
      others: [
        if (desk.can('legal.approve_actions'))
          PageAct.asking(
            strings('legal.compliance.screening.lift'),
            (context) => desk.ask(
              context,
              title: strings('legal.compliance.screening.liftTitle'),
              note: strings('legal.compliance.screening.liftNote', name),
              action: strings('legal.compliance.screening.lift'),
              questions: liftQuestions(strings),
              save: (sent) => desk.repository.liftMatch(id, sent),
            ),
          ),
      ],
    );
  }
}
