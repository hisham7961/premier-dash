/// The list behind one number of the tower, asked for by the same query: it has as many lines as the number said.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../gov/approvals_screen.dart' show RequestRow;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../parts/work.dart' show OrderRow;
import '../workforce_page.dart';
import 'ops_parts.dart';
import 'ops_words.dart';

class CountScreen extends StatelessWidget {
  const CountScreen(this.count, {super.key, required this.auth, required this.filters});

  /// `work.stuck`, as the address names it.
  final String count;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final group = count.split('.').first;
    final isKnown = isACount(strings, count);

    return WorkforcePage(
      page: 'workforce.tower.count',
      title: isKnown
          ? '${opsSay(strings, 'counts.groups.$group')}: ${opsSay(strings, 'counts.$count')}'
          : null,
      auth: auth,
      filters: filters,
      regions: (context, office) => [
        if (isKnown)
          _Rows(
            count,
            ops: opsOf(office, filters),
            tap: tapFrom(context, office, auth: auth, filters: filters),
          )
        else
          StateBlock(state: LoadState.empty, title: opsSay(strings, 'list.notThere')),
      ],
    );
  }
}

class _Rows extends StatefulWidget {
  const _Rows(this.count, {required this.ops, required this.tap});

  final String count;
  final OpsRepository ops;
  final Tap tap;

  @override
  State<_Rows> createState() => _RowsState();
}

class _RowsState extends State<_Rows> {
  /// So many pages are here. A refresh asks for each of them again.
  int _pages = 1;
  bool _isAsking = false;
  final _section = GlobalKey<AsyncSectionState<Json>>();

  Future<Json> _load() async {
    final told = await Future.wait([
      for (var page = 1; page <= _pages; page++) widget.ops.behind(widget.count, page: page),
    ]);
    // What moved from one page to the next while they were asked for is one line and not two.
    final seen = <Object?>{};

    return {
      ...told.first,
      'data': [
        for (final page in told)
          for (final row in rowsOf(page['data']))
            if (seen.add(row['id'])) row,
      ],
    };
  }

  Future<void> _more() async {
    setState(() {
      _pages++;
      _isAsking = true;
    });
    await _section.currentState?.refresh();
    if (mounted) setState(() => _isAsking = false);
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: _section,
    rows: 6,
    load: () async {
      try {
        return await _load();
      } on ApiException catch (cause) {
        if (cause.status != 404) rethrow;

        return const {'gone': true};
      }
    },
    builder: (context, answer) {
      final strings = Strings.of(context);
      if (answer['gone'] == true) {
        return StateBlock(state: LoadState.empty, title: opsSay(strings, 'list.notThere'));
      }
      final (rows, meta) = (rowsOf(answer['data']), mapOf(answer['meta']));
      final total = (meta['total'] as num? ?? 0).toInt();
      final hasMore = rows.length < total && _pages < ((meta['pages'] as num?) ?? 1);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          OldNote(answer),
          ProseText(
            opsSay(strings, 'how.${widget.count}'),
            style: Theme.of(context).textTheme.bodyMedium,
          ),
          RowsCard(
            title: strings.plural('workforce.ops.list.total', total),
            empty: opsSay(strings, 'list.none'),
            rows: [
              for (final row in rows)
                CountedRow('${meta['kind']}', row, asOf: meta['as_of'], tap: widget.tap),
            ],
            foot: [
              if (hasMore && _isAsking)
                const Padding(
                  padding: EdgeInsets.all(12),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (hasMore)
                LinkLine(strings('app.more'), _more)
              else if (rows.isNotEmpty)
                QuietLine(strings.plural('workforce.phone.ops.list.end', rows.length)),
            ],
          ),
          QuietLine(opsSay(strings, 'tower.counted', {'when': momentOf(context, meta['as_of'])})),
        ],
      );
    },
  );
}

/// One of the things a number counted, drawn as its own lists draw it.
class CountedRow extends StatelessWidget {
  const CountedRow(this.kind, this.row, {super.key, required this.asOf, required this.tap});

  /// `work`, `employees`, `schedules`, `approvals`, `quality` or `projects`.
  final String kind;
  final Json row;
  final Object? asOf;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final others = rowsOf(row['others']);

    switch (kind) {
      case 'work':
        return OrderRow(
          // Work that is not for this reader is counted and not named.
          row['title'] == null ? {...row, 'title': opsSay(strings, 'list.closed')} : row,
          tap: (link) => row['title'] == null ? null : tap(link),
          children: [
            if (row['since'] != null)
              QuietLine(
                sinceSaid(context, row['since'], asOf) ??
                    opsSay(strings, 'list.since', {'when': momentOf(context, row['since'])}),
              ),
            if (others.isNotEmpty)
              QuietLine(
                opsSay(strings, 'list.others', {
                  'names': formatsOf(context)
                      .list([for (final other in others) calledWho(strings, other)]),
                }),
              ),
          ],
        );
      case 'employees':
        return Padding(
          padding: const EdgeInsets.symmetric(vertical: 8),
          child: WhoLine(row, onTap: tap('/workforce/employees/${row['id']}')),
        );
      case 'schedules':
        return ScheduleRow(row, tap: tap);
      case 'approvals':
        return RequestRow(row, onOpen: tap('/workforce/approvals/${row['id']}'));
      default:
        final title = saidIn(strings, row['title']);
        return RowTile(
          title: title == null ? opsSay(strings, 'list.closedLook') : isolated(title),
          chips: [StateMark(kind == 'quality' ? StateOf.look : StateOf.project, row['state'])],
          lines: [
            if (row['at'] != null)
              kind == 'projects'
                  ? momentOf(context, row['at'])
                  : sinceSaid(context, row['at'], asOf),
          ],
          onTap: title == null ? null : tap(row['to'] as String?),
        );
    }
  }
}
