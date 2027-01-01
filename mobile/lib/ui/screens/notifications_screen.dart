/// What this person was told: an overdue invoice, a day that comes closer, a sync that failed.
///
/// What waits for them to do in the legal center is a list of its own there. Here a notice opens
/// what it is about, and a matter that needs somebody is taken on.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/records.dart' as api;
import '../../state/app_state.dart';
import '../../core/formats.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart' show ScreenTitle;
import 'alert_rules_screen.dart';
import 'legal/act_sheet.dart';
import 'list_screens.dart';
import 'notice_pieces.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key, required this.auth, this.filters});

  final AuthController auth;

  /// The global period, where the caller has one. An alert's own record does not depend on
  /// it, but a question asked from that record's screen is asked under the scope the rest of
  /// the app is showing.
  final FiltersController? filters;

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  final _view = GlobalKey<PagedListState<Json>>();

  /// What became of a notice here since the list was read, by its number. The list keeps its place
  /// and is not read again for it.
  final _since = <int, Json>{};
  int _unread = 0;

  /// The first notice of each day as far as the list was read, and when every one of it came: the rows stand under their day,
  /// and the days are drawn over them.
  final _opensDay = <int>{};
  final _came = <({DateTime day, String severity})>[];

  /// Which alerts wait for the first reading of an account, as the server says with every page.
  List<Json> _waiting = const [];

  /// One page at a time, with the server's own total above them. A feed that stops at its first
  /// page without a word is the one list here that must not.
  Future<api.Page<Json>> _fetch(int page) async {
    final answer = await widget.auth.notifications.page(page: page);
    // The server reads them in the order they were written, which is not always the one they came in.
    answer.rows.sort((a, b) => '${b['created_at']}'.compareTo('${a['created_at']}'));
    if (mounted) {
      setState(() {
        if (page == 1) {
          _since.clear();
          _opensDay.clear();
          _came.clear();
        }
        for (final row in answer.rows) {
          final at = DateTime.tryParse('${row['created_at']}');
          if (at == null) continue;
          final own = Formats.toBusiness(at);
          final day = DateTime(own.year, own.month, own.day);
          if (_came.lastOrNull?.day != day) _opensDay.add(idOf(row['id']));
          _came.add((day: day, severity: '${row['severity'] ?? 'info'}'));
        }
        _unread = (answer.meta['unread'] as num?)?.toInt() ?? 0;
        _waiting = rowsOf(answer.meta['waiting']);
      });
    }

    return answer;
  }

  Future<void> _markAllRead() async {
    try {
      await widget.auth.notifications.markRead();
      _view.currentState?.refresh();
    } catch (_) {
      if (mounted) sayDone(context, Strings.of(context)('state.error'));
    }
  }

  void _open(Json row, Future<void> Function() follow) {
    if (row['read_at'] == null) {
      final id = idOf(row['id']);
      setState(() {
        _since[id] = {...?_since[id], 'read_at': DateTime.now().toIso8601String()};
        _unread -= 1;
      });
    }

    openNotice(context, row, follow, auth: widget.auth, filters: widget.filters);
  }

  /// It answers every notice this person had of the same matter, so all of them say so.
  Future<void> _taken(Object answer) async => setState(() {
    final said = answer as Json;
    for (final id in listOf(said['notices'])) {
      _since[idOf(id)] = {
        ...?_since[idOf(id)],
        'needs_answer': false,
        'acknowledged_at': said['acknowledged_at'],
        'acknowledged_by': said['acknowledged_by'],
      };
    }
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('notifications.title')),
        actions: [
          // The rules are about the figures of the whole business, which no adviser is asked about.
          if (!(widget.auth.fromOutside))
            IconButton(
              key: const ValueKey('alert-rules'),
              tooltip: strings('notifications.rules'),
              icon: const Icon(Signs.tune, size: 20),
              onPressed: () => openPage<void>(context, AlertRulesScreen(auth: widget.auth)),
            ),
        ],
      ),
      body: PagedList<Json>(
        key: _view,
        fetch: _fetch,
        emptyText: strings('notifications.empty'),
        counts: (context, total) => strings.plural('notifications.counted', total),
        // Under what leads, and over the words for there being nothing: without it a quiet list reads as a quiet business.
        above: _waiting.isEmpty || _came.isNotEmpty
            ? null
            : WaitingAlerts(_waiting, auth: widget.auth),
        lead: (context, _, total, grip) {
          Widget days(Cuts? grip) => _WhenTheyCame(
            unread: _unread,
            came: _came,
            isAll: _came.length >= total,
            onAllRead: _unread > 0 ? _markAllRead : null,
            grip: grip,
          );
          if (_waiting.isEmpty) return days(grip);
          final outer = grip?.bottomEnd;
          Widget waiting(Cuts? grip) => WaitingAlerts(_waiting, auth: widget.auth, grip: grip);

          return Gripping.isFor(context)
              ? Gripping(
                  isBeside: false,
                  above: days,
                  below: (grip) => waiting(Cuts(topStart: grip?.topStart, bottomEnd: outer)),
                )
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [days(null), waiting(null)],
                );
        },
        itemBuilder: (context, sent) {
          final row = {...sent, ...?_since[sent['id']]};
          final follow = followNotice(context, row, auth: widget.auth, filters: widget.filters);

          final notice = _Notice(
            row,
            onOpen: follow == null ? null : () => _open(row, follow),
            takeOn: () => widget.auth.notifications.takeOn(idOf(row['id'])),
            onTaken: _taken,
          );
          if (!_opensDay.contains(row['id'])) return notice;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsetsDirectional.fromSTEB(18, Space.three, 18, 0),
                child: Semantics(
                  header: true,
                  child: Text(
                    formatsOf(context).dayInList('${row['created_at']}'),
                    style: context.type.labelLarge?.copyWith(color: context.shades.text2),
                  ),
                ),
              ),
              notice,
            ],
          );
        },
      ),
    );
  }
}

/// One notice of the list: tappable where it leads somewhere this app can open, and a plain card
/// where it does not. The whole card is the target rather than a mark in its corner: on a phone the
/// thing the thumb reaches for is the thing being read.
class _Notice extends StatelessWidget {
  const _Notice(this.row, {required this.onOpen, required this.takeOn, required this.onTaken});

  final Json row;
  final VoidCallback? onOpen;
  final Future<Json> Function() takeOn;
  final Future<void> Function(Object answer) onTaken;

  @override
  Widget build(BuildContext context) {
    // What waits for somebody lies on a ground of its own among what was only told, as on the web.
    final waits = row['needs_answer'] == true;
    Widget words = NoticeWords(row, isUnderDay: true, takeOn: takeOn, onTaken: onTaken);
    if (waits) {
      final buttons = Theme.of(context).outlinedButtonTheme.style ?? const ButtonStyle();
      words = OutlinedButtonTheme(
        data: OutlinedButtonThemeData(
          style: buttons.copyWith(backgroundColor: WidgetStatePropertyAll(context.shades.tile)),
        ),
        child: words,
      );
    }

    return Card(
      clipBehavior: Clip.antiAlias,
      color: waits ? Ground.raised(context) : null,
      margin: waits ? const EdgeInsets.symmetric(horizontal: Space.two, vertical: Space.one) : null,
      shape: waits
          ? RoundedRectangleBorder(borderRadius: BorderRadius.circular(Corner.inner))
          : null,
      child: onOpen == null
          ? Padding(
              padding: EdgeInsets.symmetric(horizontal: waits ? 10 : 18, vertical: 14),
              child: words,
            )
          : InkWell(
              onTap: onOpen,
              child: Padding(
                padding: EdgeInsetsDirectional.fromSTEB(waits ? 10 : 18, 14, waits ? 0 : 8, 14),
                child: Row(
                  spacing: 6,
                  children: [
                    Expanded(child: words),
                    Icon(Signs.onward, size: 20, color: PremierColors.of(context).subtle),
                  ],
                ),
              ),
            ),
    );
  }
}

/// How many nobody has read yet, over the days they came on: a point for every notice as far as the list was read, in the
/// colour of how grave it is, and a plus over a day that had more than are drawn. Days run from left to right in both
/// languages.
class _WhenTheyCame extends StatelessWidget {
  const _WhenTheyCame({
    required this.unread,
    required this.came,
    required this.isAll,
    required this.onAllRead,
    required this.grip,
  });

  final int unread;
  final List<({DateTime day, String severity})> came;

  /// Whether the list was read to its end. As long as it was not, the oldest day has more than its points.
  final bool isAll;
  final VoidCallback? onAllRead;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(
              unread > 0
                  ? strings.plural('notifications.unread', unread, {'n': formats.count(unread)})
                  : strings('notifications.allRead'),
              style: context.type.headlineMedium,
            ),
            if (came.isNotEmpty) _days(context),
            // Beside the head of the rows, where the foot of this piece would lie empty.
            AboveGrip(
              grip,
              child: onAllRead == null
                  ? null
                  : Act(
                      strings('notifications.markRead'),
                      kind: ActKind.main,
                      onPressed: onAllRead,
                    ),
            ),
          ],
        );
      },
    ),
  );

  static const _most = 24;

  Widget _days(BuildContext context) {
    final all = [for (final one in came) one.day]..sort();
    final (last, first) = (all.last, all.first);
    // No day before the oldest one read is drawn: nobody knows yet whether it was quiet.
    final days = [
      for (var back = 6; back >= 0; back--) DateTime(last.year, last.month, last.day - back),
    ].where((day) => !day.isBefore(first));

    return ExcludeSemantics(
      child: Row(
        textDirection: TextDirection.ltr,
        crossAxisAlignment: CrossAxisAlignment.end,
        spacing: Space.one,
        children: [
          for (final day in days)
            Expanded(
              child: Column(
                spacing: Space.one,
                children: [
                  if ((day == first && !isAll) ||
                      came.where((one) => one.day == day).length > _most)
                    Text(
                      '+',
                      style: context.type.labelLarge?.copyWith(
                        color: context.shades.text2,
                        height: 1,
                      ),
                    ),
                  Wrap(
                    spacing: 3,
                    runSpacing: 3,
                    alignment: WrapAlignment.center,
                    verticalDirection: VerticalDirection.up,
                    children: [
                      for (final one in came.where((one) => one.day == day).take(_most))
                        Container(
                          width: 9,
                          height: 9,
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            color: switch (one.severity) {
                              'danger' => context.hues.coral.hue,
                              'warning' => context.hues.amber.hue,
                              'success' => context.hues.teal.hue,
                              _ => context.hues.violet.hue,
                            },
                          ),
                        ),
                    ],
                  ),
                  Container(height: 1, color: context.shades.line),
                  // The month stands over the rows.
                  Text(
                    '${day.day}',
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
