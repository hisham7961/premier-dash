/// What an office heard of, day by day: the hour of each, for how many it was, and the work it became or why it became
/// none.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/parts/listing.dart' show CenterList;
import '../parts/asking.dart' show QuietLine;
import '../parts/said_mark.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import 'ops_words.dart';

class HeardOf extends StatelessWidget {
  const HeardOf(this.ops, {super.key, required this.tap});

  final OpsRepository ops;
  final Tap tap;

  /// The day of an event by the clock of the office, where the server wrote it.
  static String _dayOf(Formats formats, Json one) =>
      formats.dayOn(one['happened_there'] ?? one['happened_at']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => opsSay(strings, 'heard.$key');
    var told = const <String, dynamic>{};

    return CenterList(
      key: const ValueKey('heard'),
      title: '',
      filters: [
        FormAsk.choice('state', t('state'), [
          for (final state in const ['waiting', 'given', 'joined', 'nothing'])
            (state, t('states.$state'), null),
        ]),
      ],
      ask: (narrowed, page) async => told = await ops.heard(narrowed, page),
      none: (narrowed, {required isNarrowed}) =>
          isNarrowed ? t('noneOfThese') : '${t('none')} ${t('noneSays')}',
      row: (one) => _HeardRow(one, tap: tap),
      leads: (context, rows, about) {
        final days = <String, List<Json>>{};
        for (final one in rows) {
          (days[_dayOf(formatsOf(context), one)] ??= []).add(one);
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            OldNote(told),
            about.line(),
            for (final (at, MapEntry(key: day, value: some)) in days.entries.indexed)
              RowPanel(
                title: day == todayThere(context)
                    ? opsSay(strings, 'day.today')
                    : longDay(strings, day),
                about: at == 0 ? t('says') : null,
                children: [for (final one in some) _HeardRow(one, tap: tap)],
              ),
          ],
        );
      },
    );
  }
}

class _HeardRow extends StatelessWidget {
  const _HeardRow(this.one, {required this.tap});

  final Json one;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => opsSay(strings, 'heard.$key');
    final many = (one['of'] as num? ?? 0).toInt();
    Widget atStart(Widget child) =>
        Align(alignment: AlignmentDirectional.centerStart, child: child);

    return EntryRow(
      name: saidIn(strings, mapOf(one['trigger'])['names']) ?? t('unknown'),
      about: many > 0 ? strings.plural('workforce.ops.heard.of', many) : null,
      figure: Text(
        hourThere(context, {'there': one['happened_there'], 'at': one['happened_at']}),
        style: FigureSize.row.style(context),
      ),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          if (one['is_critical'] == true)
            atStart(SaidMark(t('critical'), Signal.danger, Signs.alert)),
          atStart(StateMark(StateOf.heard, one['state'], why: saidIn(strings, one['why']))),
          if (rowsOf(one['ways']).isNotEmpty) WaysOut(one['ways'], tap: tap),
          for (final order in rowsOf(one['orders']))
            if (order['title'] == null)
              QuietLine(opsSay(strings, 'list.closed'))
            else ...[
              LinkText(isolated('${order['title']}'), onTap: tap(order['to'] as String?)),
              atStart(StateMark(StateOf.order, order['stage'])),
            ],
          for (final project in rowsOf(one['projects'])) ...[
            LinkText(isolated('${project['title']}'), onTap: tap(project['to'] as String?)),
            atStart(StateMark(StateOf.project, project['state'])),
          ],
        ],
      ),
    );
  }
}
