/// What the page of an employee asks for beside the registry: its own center where it is an officer, how good its
/// work was, and what it learned here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/workforce/memory_repository.dart';
import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show FactRow, LinkLine, RowTile, RowsCard;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show KnowledgeRow;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import 'staff_words.dart';

typedef LinkTap = VoidCallback? Function(String? link);

/// Its mandate, its pause and its last runs, as its own center tells them. Everything is changed there, so that
/// there is one mandate and one switch.
class OfficerPart extends StatelessWidget {
  const OfficerPart(this.staff, {super.key, required this.deployment, required this.tap});

  final StaffRepository staff;
  final int deployment;
  final LinkTap tap;

  static String _word(Strings strings, String key, [Map<String, Object?>? args]) =>
      strings('workforce.people.officer.$key', args);

  static String _known(Strings strings, String group, Object? key) =>
      strings.or('workforce.people.officer.$group.$key', _word(strings, '$group.unknown'));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return AsyncSection<Json>(
      title: _word(strings, 'title'),
      load: () => staff.officer(deployment),
      rows: 4,
      panel: true,
      builder: (context, told) {
        final companies = rowsOf(told['companies']);

        return SectionCard(
          title: _word(strings, 'title'),
          subtitle: _word(strings, 'body'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 18,
            children: [
              for (final its in companies)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (companies.length > 1)
                      Text(
                        namedIn(strings, its['company']) ?? '',
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                    if (its['why'] != null)
                      QuietLine(_word(strings, 'closed'))
                    else
                      ..._center(context, strings, its),
                  ],
                ),
            ],
          ),
        );
      },
    );
  }

  List<Widget> _center(BuildContext context, Strings strings, Json its) {
    String word(String key, [Map<String, Object?>? args]) => _word(strings, key, args);
    final (mandate, pause) = (mapOrNull(its['mandate']), mapOrNull(its['pause']));
    final waiting = (its['waiting'] as num? ?? 0).toInt();
    final runs = rowsOf(its['runs']);

    return [
      FactRow(word('state'), value: _known(strings, 'states', its['state'])),
      if (pause != null)
        QuietLine(
          pause['until'] == null
              ? word('pausedOpen')
              : word('pause', {'day': dayOf(context, pause['until'])}),
        ),
      FactRow(
        word('mandate'),
        value: mandate == null
            ? word('none')
            : together(strings, [
                if (mandate['given_by'] case final String name)
                  word('given', {'name': isolated(name)}),
                for (final day in const ['since', 'until'])
                  if (mandate[day] != null) word(day, {'day': dayOf(context, mandate[day])}),
              ]),
        quiet: mandate == null,
      ),
      if (mandate?['next_at'] != null)
        FactRow(word('next'), value: momentOf(context, mandate!['next_at'])),
      FactRow(
        word('waiting'),
        value: waiting == 0 ? word('waitingNone') : countOf(context, waiting),
        quiet: waiting == 0,
      ),
      const SizedBox(height: 8),
      Text(word('runs'), style: Theme.of(context).textTheme.titleSmall),
      if (runs.isEmpty) QuietLine(word('runsNone')),
      for (final run in runs)
        FactRow(
          word('run', {'day': dayOf(context, run['at'])}),
          child: switch (tap(run['to'] as String?)) {
            final open? => LinkLine(_ran(strings, run), open),
            null => ProseText(_ran(strings, run)),
          },
        ),
      if (tap(its['to'] as String?) case final open?) LinkLine(word('open'), open),
    ];
  }

  static String _ran(Strings strings, Json run) =>
      namedIn(strings, run) ?? _known(strings, 'ran', run['state']);
}

/// How good its work was where somebody checked it. Where that is not open to the reader there is nothing here,
/// and nothing said about it.
class PerformancePart extends StatelessWidget {
  const PerformancePart(this.staff, {super.key, required this.deployment, required this.tap});

  final StaffRepository staff;
  final int deployment;
  final LinkTap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => peopleSay(strings, 'employee.$key');

    return AsyncSection<Json?>(
      title: word('performance'),
      load: () => staff.performance(deployment),
      rows: 4,
      panel: true,
      builder: (context, told) => told == null
          ? const SizedBox.shrink()
          : RowsCard(
              title: word('performance'),
              empty: word('performanceNone'),
              rows: [
                for (final one in rowsOf(told['measures']))
                  RowTile(
                    title: namedIn(strings, one) ?? '',
                    figure: Text(_cameTo(context, one) ?? word('unknown')),
                    lines: [
                      switch (mapOrNull(one['why']) ?? mapOrNull(one['state'])) {
                        final said? => inLanguage(strings, said['en'], said['ar']),
                        null => null,
                      },
                    ],
                  ),
              ],
              foot: [
                if (tap('/workforce/performance/$deployment') case final open?)
                  LinkLine(word('performanceAll'), open),
              ],
            ),
    );
  }

  /// Its share, or the counts where too little was counted for one, or null where nothing was.
  static String? _cameTo(BuildContext context, Json one) {
    final all = (one['denominator'] as num? ?? 0).toInt();
    if (Decimal.tryParse(one['share']) case final share?) {
      final places = RegExp(r'\.0*[1-9]').hasMatch('${one['share']}') ? 1 : 0;

      return isolated('${const MoneyFormat().format(share, decimals: places)}%');
    }

    return one['numerator'] == null || all == 0
        ? null
        : peopleSay(Strings.of(context), 'employee.ofAll', {
            'n': countOf(context, one['numerator']),
            'all': countOf(context, all),
          });
  }
}

/// What it learned in this office and in this office alone.
class LearnedPart extends StatelessWidget {
  const LearnedPart(this.memory, {super.key, required this.deployment, required this.tap});

  final MemoryRepository memory;
  final int deployment;
  final LinkTap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => peopleSay(strings, 'employee.$key');

    return AsyncSection<List<Json>>(
      title: word('memory'),
      load: () async => rowsOf(
        (await memory.kept({
          'layer': 'employee',
          'deployment_id': '$deployment',
          'per_page': '5',
        }, 1))['data'],
      ),
      rows: 3,
      panel: true,
      builder: (context, items) => RowsCard(
        title: word('memory'),
        empty: word('memoryNone'),
        rows: [
          for (final item in items)
            KnowledgeRow(item, isStated: false, onTap: tap('/workforce/memory/${item['id']}')),
        ],
        foot: [
          if (tap('/workforce/memory?layer=employee&deployment_id=$deployment') case final open?)
            LinkLine(word('memoryAll'), open),
        ],
      ),
    );
  }
}
