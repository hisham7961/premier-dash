/// Documents between two companies of the group that stand beside nothing: a sale nobody recorded as
/// bought, or a bill for a sale nobody recorded. Two that belong together are put together by hand,
/// and are still checked like any other pair. Only two that are with each other's company belong
/// together, and where the contact may be one of several companies the list says which.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show Choice, pickAsk;
import '../legal/compliance_pieces.dart' show RowsCard;
import '../legal/paper_pieces.dart' show LinkText, PanelRow, RecordAct;
import 'group_pieces.dart';

/// One document of a dealing: which it is, whose, with whom, its day and what it comes to before tax.
class DocumentLines extends StatelessWidget {
  const DocumentLines(this.desk, this.document, {super.key, this.label, this.opens = true});

  final GroupDesk desk;

  /// Null where this reader does not hold the company it belongs to.
  final Json? document;

  /// The side of the dealing it is.
  final String? label;

  /// False while pairs are being chosen, when a press on one chooses it.
  final bool opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final side = label == null ? null : Text(label!, style: theme.bodySmall);
    final shown = document;

    if (shown == null) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ?side,
          ProseText(strings('consolidation.notYours'), style: theme.bodyMedium),
        ],
      );
    }

    final name = documentName(strings, shown);
    final whose = mapOrNull(shown['company']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ?side,
        FigureRow(
          start: opens
              ? LinkText(name, onTap: () => openInvoice(context, desk, shown, of: whose))
              : ProseText(name, style: theme.titleMedium?.copyWith(fontSize: TypeStep.two)),
          end: MetricText(Metric.from(shown['untaxed']), strong: true),
        ),
        ProseText(_aboutDocument(context, shown), style: theme.bodySmall),
        if (shown['partner'] case final partner?)
          ProseText(
            '${strings('consolidation.matches.contact')} ${named(partner)}',
            style: theme.bodySmall,
          ),
        if (shown['reference'] case final reference?)
          ProseText(
            '${strings('consolidation.matches.reference')} ${isolated('$reference')}',
            style: theme.bodySmall,
          ),
      ],
    );
  }
}

String documentName(Strings strings, Json document) => switch (document['name']) {
  final name? => isolated('$name'),
  null => strings('consolidation.matches.noNumber'),
};

String _aboutDocument(BuildContext context, Json document) {
  final strings = Strings.of(context);

  return together(strings, [
    if (document['company'] case final company?) companyIn(strings, company),
    said(strings, document['kind']),
    isolated(formatsOf(context).date('${document['on']}')),
  ]);
}

/// What stands on the other side of each kind of document. A refund is no answer to an invoice.
const _otherSide = {
  'out_invoice': 'in_invoice',
  'out_refund': 'in_refund',
  'in_invoice': 'out_invoice',
  'in_refund': 'out_refund',
};

class LoneDocuments extends StatelessWidget {
  const LoneDocuments(
    this.desk, {
    super.key,
    required this.span,
    required this.onPaired,
    this.company,
  });

  final GroupDesk desk;

  /// The days looked at, which this list always needs.
  final ({String from, String to}) span;

  /// Only what one company sold or bought.
  final String? company;
  final VoidCallback onPaired;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.alone.$key', args);

    return GroupRecord(
      load: () => desk.repository.alone({'from': span.from, 'to': span.to}),
      none: strings('consolidation.matches.states.alone'),
      rows: 4,
      regions: (context, answer) {
        final all = rowsOf(answer['data']);
        final meta = mapOf(answer['meta']);
        final shown = [
          for (final one in all)
            if (company == null ||
                [
                  one['company'],
                  one['with'],
                  ...rowsOf(one['may_be']),
                ].any((side) => '${mapOf(side)['id']}' == company))
              one,
        ];

        return [
          RowsCard(
            title: strings('consolidation.matches.states.alone'),
            note: formats.range(span.from, span.to),
            rows: [
              for (final one in shown)
                _Alone(desk, one, others: _others(all, one), onPaired: onPaired),
            ],
            foot: [
              if (meta['more'] == true)
                ProseText(
                  word('more', {'n': isolated(formats.count(countOf(meta['most'])))}),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
            ],
            empty: word('none'),
          ),
        ];
      },
    );
  }

  /// What a document can be put together with: the other side of the company it is with, where that is
  /// with this one's in turn.
  static List<Json> _others(List<Json> all, Json one) {
    final other = _otherSide[codeOf(one['kind'])];

    return [
      for (final candidate in all)
        if (codeOf(candidate['kind']) == other && areWithEachOther(one, candidate)) candidate,
    ];
  }
}

class _Alone extends StatelessWidget {
  const _Alone(this.desk, this.document, {required this.others, required this.onPaired});

  final GroupDesk desk;
  final Json document;
  final List<Json> others;
  final VoidCallback onPaired;

  bool get _isSale => codeOf(document['kind']).startsWith('out_');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.alone.$key', args);
    final mayBe = [for (final company in rowsOf(document['may_be'])) named(company['name'])];

    return PanelRow(
      children: [
        DocumentLines(desk, document),
        if (document['with'] case final other?)
          ProseText(
            together(strings, ['${word('with')} ${companyIn(strings, other)}']),
            style: small,
          )
        else if (mayBe.isNotEmpty)
          ProseText(
            word('mayBe', {'companies': formatsOf(context).choice(mayBe)}),
            style: small?.copyWith(color: PremierColors.of(context).warning),
          ),
        if (desk.prepares && others.isNotEmpty)
          GroupActs(
            [
              RecordAct.asking(
                word('put'),
                () => FormSheet(
                  title: word('put'),
                  action: word('put'),
                  head: [
                    DocumentLines(
                      desk,
                      document,
                      label: strings('consolidation.matches.${_isSale ? 'sold' : 'bought'}'),
                      opens: false,
                    ),
                    Divider(color: PremierColors.of(context).subtle.withValues(alpha: 0.3)),
                  ],
                  asks: (_) => [
                    pickAsk(
                      'other',
                      strings('consolidation.matches.${_isSale ? 'bought' : 'sold'}'),
                      choices: [
                        for (final other in others)
                          (
                            '${other['id']}',
                            documentName(strings, other),
                            together(strings, [
                              _aboutDocument(context, other),
                              amountIn(strings, other['untaxed']),
                            ]),
                          ),
                      ],
                      required: true,
                    ),
                  ],
                  send: (answers) {
                    final other = int.parse((answers['other'] as Choice).$1);
                    final one = idOf(document['id']);

                    return desk.repository.putTogether(
                      sold: _isSale ? one : other,
                      bought: _isSale ? other : one,
                    );
                  },
                ),
              ),
            ],
            done: (_) async {
              sayDone(context, word('done'));
              onPaired();
            },
          ),
      ],
    );
  }
}
