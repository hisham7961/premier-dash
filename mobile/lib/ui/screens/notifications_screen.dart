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
import '../../theme/app_theme.dart';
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

  /// Which alerts wait for the first reading of an account, as the server says with every page.
  List<Json> _waiting = const [];

  /// One page at a time, with the server's own total above them. A feed that stops at its first
  /// page without a word is the one list here that must not.
  Future<api.Page<Json>> _fetch(int page) async {
    final answer = await widget.auth.notifications.page(page: page);
    if (mounted) {
      setState(() {
        if (page == 1) _since.clear();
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
      appBar: AppBar(
        title: ScreenTitle(strings('notifications.title')),
        actions: [
          // The rules are about the figures of the whole business, which no adviser is asked about.
          if (!(widget.auth.fromOutside))
            IconButton(
              tooltip: strings('notifications.rules'),
              icon: const Icon(Icons.tune_rounded, size: 20),
              onPressed: () => openPage<void>(context, AlertRulesScreen(auth: widget.auth)),
            ),
        ],
      ),
      body: PagedList<Json>(
        key: _view,
        fetch: _fetch,
        emptyText: strings('notifications.empty'),
        above: _waiting.isEmpty ? null : WaitingAlerts(_waiting, auth: widget.auth),
        // Beside the count it is about, and under it where the text is large. In the bar over the
        // page it left the page's own name no room.
        metaHeader: (context, _) => _unread > 0
            ? Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(
                    strings.plural('notifications.unread', _unread, {
                      'n': formatsOf(context).count(_unread),
                    }),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  TextButton(
                    onPressed: _markAllRead,
                    child: Text(strings('notifications.markRead')),
                  ),
                ],
              )
            : null,
        itemBuilder: (context, sent) {
          final row = {...sent, ...?_since[sent['id']]};
          final follow = followNotice(context, row, auth: widget.auth, filters: widget.filters);

          return _Notice(
            row,
            onOpen: follow == null ? null : () => _open(row, follow),
            takeOn: () => widget.auth.notifications.takeOn(idOf(row['id'])),
            onTaken: _taken,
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
    final words = NoticeWords(row, takeOn: takeOn, onTaken: onTaken);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: onOpen == null
          ? Padding(padding: const EdgeInsets.all(14), child: words)
          : InkWell(
              onTap: onOpen,
              child: Padding(
                padding: const EdgeInsetsDirectional.fromSTEB(14, 14, 8, 14),
                child: Row(
                  spacing: 6,
                  children: [
                    Expanded(child: words),
                    Icon(
                      Icons.chevron_right_rounded,
                      size: 20,
                      color: PremierColors.of(context).subtle,
                    ),
                  ],
                ),
              ),
            ),
    );
  }
}
