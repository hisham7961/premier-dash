/// What somebody decided about each name that looked like one on a sanctions list.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart';
import 'legal_links.dart';
import 'paper_pieces.dart' show QuoteText;

/// Who was compared with whom, what was decided, by whom, when and why.
///
/// A party confirmed to be the listed one stands first and stays marked until somebody takes the
/// mark off and says why. Its risk is opened and closed on the register of risks. A name set aside
/// is said to be somebody else, and never to be clear.
class DecidedLikenesses extends StatelessWidget {
  const DecidedLikenesses(this.desk, this.decisions, this.words, {super.key});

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

    return RowsCard(
      title: strings('legal.compliance.screening.decided'),
      rows: [
        for (final one in decisions)
          if (stands(one)) _row(context, strings, one),
        if (settled.isNotEmpty)
          Folded(
            title: strings('legal.compliance.screening.settled', {
              'n': formatsOf(context).count(settled.length),
            }),
            flush: true,
            children: [
              for (final (at, one) in settled.indexed) ...[
                if (at > 0) const Divider(),
                _row(context, strings, one),
              ],
            ],
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, Json one) {
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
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

    return RowTile(
      title: isolated('${one['subject_label']}'),
      chips: [
        StateChip(
          wordFor(strings, words['adjudications'], one['adjudication']),
          // One whose mark was taken off is no longer said in the colour of one that stands.
          lifted == null ? signalOf(one['adjudication']) : Signal.none,
        ),
        Text(wordFor(strings, words['subject_kinds'], one['subject_kind']), style: small),
      ],
      lines: [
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
      ],
      children: [
        QuoteText('${one['reason']}'),
        if (lifted != null) ...[
          ProseText(by('liftedBy', lifted['by'], lifted['at']), style: small),
          QuoteText('${lifted['reason']}'),
        ],
        if (open != null) LinkLine(strings('legal.compliance.listed.risk'), open),
        if (one['marked'] == true) _acts(strings, one),
      ],
    );
  }

  Widget _acts(Strings strings, Json one) {
    final id = idOf(one['id']);
    final name = {'name': isolated('${one['subject_label']}')};

    return ActBar(
      desk,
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
