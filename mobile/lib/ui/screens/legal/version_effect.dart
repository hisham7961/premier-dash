/// What a version of one subject would change for the reader's companies, once it is asked for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../models/metric.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'cost_of_change.dart';

import 'law_pieces.dart';
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart';

/// What the version would change for the reader's companies. Worked out when it is asked for and
/// kept nowhere, each company on its own, with nothing added up across them.
class VersionEffect extends StatefulWidget {
  const VersionEffect({
    super.key,
    required this.desk,
    required this.subject,
    required this.version,
  });

  final Desk desk;
  final int subject;
  final int version;

  @override
  State<VersionEffect> createState() => _EffectState();
}

class _EffectState extends State<VersionEffect> with Acts {
  Json? _found;
  bool _nobody = false;

  /// Several companies in one answer are for whoever may see them side by side.
  Future<void> _look() => act(() async {
    final scope = widget.desk.filters.legal;
    final companies = widget.desk.filters.companyIds;
    final entities = rowsOf(
      (scope.directoryFor(companies) ??
          await LegalRepository(widget.desk.auth.api).entities())['data'],
    );
    final asked = [
      for (final row
          in widget.desk.auth.may('reports.view_combined') ? entities : [?scope.entityIn(entities)])
        idOf(row['id']),
    ];

    final found = asked.isEmpty
        ? null
        : mapOf((await widget.desk.rules.effect(widget.subject, widget.version, asked))['data']);
    if (mounted) {
      setState(() {
        _found = found;
        _nobody = asked.isEmpty;
      });
    }
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final found = _found;
    final looked = (found?['looked_at'] as num?)?.toInt() ?? 0;
    final moved = rowsOf(found?['moved']);

    return RowPanel(
      title: strings('legal.law.effect'),
      about: strings('legal.law.effectNote'),
      foot: found != null || _nobody
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: [
                Act(strings('legal.law.effectAsk'), onPressed: busy ? null : _look),
                if (refusals.isNotEmpty) RefusalNote(refusals),
              ],
            ),
      children: [
        if (_nobody) Blank(room: Room.row, title: strings('legal.frame.noEntity')),
        // How many were looked at stands with the answer, and is no answer of its own.
        if (found != null)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.three),
            child: Semantics(
              liveRegion: true,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  if (looked > 0 && moved.isEmpty)
                    Text(strings('legal.law.effectNone'), style: context.type.titleMedium),
                  ProseText(
                    looked > 0
                        ? strings.plural('legal.law.effectLooked', looked)
                        : strings('legal.law.effectNobody'),
                    style: looked > 0 ? context.type.bodySmall : context.type.titleMedium,
                  ),
                ],
              ),
            ),
          ),
        for (final one in moved) _company(context, strings, one),
      ],
    );
  }

  /// One company: what each duty of it does, then what the tax on its own records would have come to.
  Widget _company(BuildContext context, Strings strings, Json one) => Padding(
    padding: const EdgeInsets.symmetric(vertical: Space.three),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        NameText(nameOf(strings, one['entity']) ?? '', style: context.type.titleMedium),
        for (final duty in rowsOf(one['duties'])) _duty(context, strings, duty),
        if (mapOrNull(one['figure']) case final figure?) ...[
          Padding(
            padding: const EdgeInsets.only(top: Space.three, bottom: Space.one),
            child: ProseText(
              strings('legal.law.effectMoney', {
                'period':
                    formatsOf(context).range(
                      mapOf(figure['period'])['from'] as String?,
                      mapOf(figure['period'])['to'] as String?,
                    ) ??
                    '',
              }),
              style: context.type.bodySmall,
            ),
          ),
          Figure(Metric.from(figure['total']), size: FigureSize.high, signed: true),
          CostParts(figure),
        ],
      ],
    ),
  );

  Widget _duty(BuildContext context, Strings strings, Json duty) {
    String day(Object? value) => isolated(formatsOf(context).date(value as String?));
    final moves = duty['due_was'] != null && duty['due_now'] != null;

    return EntryRow(
      name: isolated(titleIn(strings, mapOf(duty['rule'])) ?? ''),
      state: NewsMark(
        saidOf(strings, duty['move']) ?? '',
        news: switch (mapOf(duty['move'])['code']) {
          'begins' || 'becomes_unknown' || 'withheld' => News.watch,
          _ => News.calm,
        },
      ),
      // What nobody recorded, and what is on record and not for this reader to see.
      about: [
        if (moves)
          strings('legal.law.dayMoves', {'was': day(duty['due_was']), 'now': day(duty['due_now'])}),
        for (final (words, part) in [
          ('legal.law.missing', duty['missing']),
          ('legal.law.withheld', duty['withheld']),
        ])
          if ([for (final what in rowsOf(part)) named(saidOf(strings, what))] case final things
              when things.isNotEmpty)
            strings(words, {'what': formatsOf(context).list(things)}),
      ].join('\n').ifAny,
    );
  }
}
