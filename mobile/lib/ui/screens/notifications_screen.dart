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
import '../widgets/primitives.dart';
import 'legal/act_sheet.dart';
import 'legal/legal_links.dart';
import 'legal/paper_pieces.dart';
import 'list_screens.dart';
import 'legal/legal_links.dart';
import 'record_detail_screens.dart';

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

  /// One page at a time, with the server's own total above them. A feed that stops at its first
  /// page without a word is the one list here that must not.
  Future<api.Page<Json>> _fetch(int page) async {
    final answer = await widget.auth.notifications.page(page: page);
    if (mounted) {
      setState(() {
        if (page == 1) _since.clear();
        _unread = (answer.meta['unread'] as num?)?.toInt() ?? 0;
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

  /// Opening one is reading it. Whether that was kept must not hold the reader back.
  void _open(Json row, VoidCallback follow) {
    final strings = Strings.of(context);
    final id = idOf(row['id']);

    if (row['read_at'] == null) {
      widget.auth.notifications.markRead(ids: [id]).ignore();
      setState(() {
        _since[id] = {...?_since[id], 'read_at': DateTime.now().toIso8601String()};
        _unread -= 1;
      });
    }

    final company = widget.filters?.bringIntoView([
      for (final one in listOf(row['companies'])) idOf(one),
    ]);
    if (company != null) {
      sayDone(
        context,
        strings('notifications.nowShowing', {'company': named(company.displayName)}),
      );
    }

    follow();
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
        title: Text(strings('notifications.title')),
        actions: [
          if (_unread > 0)
            TextButton(onPressed: _markAllRead, child: Text(strings('notifications.markRead'))),
        ],
      ),
      body: PagedList<Json>(
        key: _view,
        fetch: _fetch,
        emptyText: strings('notifications.empty'),
        metaHeader: (context, _) => _unread > 0
            ? Text(
                strings.plural('notifications.unread', _unread, {
                  'n': formatsOf(context).count(_unread),
                }),
                style: Theme.of(context).textTheme.titleMedium,
              )
            : null,
        itemBuilder: (context, sent) {
          final row = {...sent, ...?_since[sent['id']]};
          final follow = _follow(context, row);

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

  /// Where this notice leads, or null where this app has no page for it.
  ///
  /// Beside the legal center's pages, only the links that name a record are honoured. A link to a
  /// section opens nothing, because pushing a whole tab over the list is not what tapping a notice
  /// means, and one that cannot go anywhere draws no tap target at all.
  VoidCallback? _follow(BuildContext context, Json row) {
    final address = '${row['deep_link'] ?? ''}';
    final filters = widget.filters;

    if (filters != null) {
      final legal = legalLink(context, address, auth: widget.auth, filters: filters);
      if (legal != null) return legal;
    }

    final record = RegExp(r'^/(orders|invoices|products)/(\d+)$').firstMatch(address);
    if (record == null) return null;

    final id = int.parse(record[2]!);
    final title = _say(Strings.of(context), row, 'title');
    final auth = widget.auth;

    return () => openPage<void>(context, switch (record[1]) {
      'orders' => RecordDetailScreen.order(auth: auth, id: id, title: title, filters: filters),
      'invoices' => RecordDetailScreen.invoice(auth: auth, id: id, title: title, filters: filters),
      _ => RecordDetailScreen.product(auth: auth, id: id, title: title, filters: filters),
    });
  }
}

/// The words of a notice in the language on screen, whichever one the server answered in.
String _say(Strings strings, Json row, String field) =>
    inLanguage(strings, row['${field}_en'], row['${field}_ar']) ?? '${row[field] ?? ''}';

/// One notice: what it says, how serious it is, when it was written, and who has taken it on.
///
/// Tappable where it leads somewhere this app can open, and a plain card where it does not. The
/// whole card is the target rather than a mark in its corner: on a phone the thing the thumb
/// reaches for is the thing being read.
class _Notice extends StatelessWidget {
  const _Notice(this.row, {required this.onOpen, required this.takeOn, required this.onTaken});

  final Json row;
  final VoidCallback? onOpen;

  /// Reading a notice is not answering it. A matter that waits for somebody says so until one of
  /// those who were told takes it on, and then says who.
  final Future<Json> Function() takeOn;
  final Future<void> Function(Object answer) onTaken;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    final formats = formatsOf(context);
    final unread = row['read_at'] == null;
    final severity = '${row['severity'] ?? 'info'}';
    final data = mapOf(row['data']);

    final content = Padding(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 10,
            children: [
              Expanded(
                child: Text(
                  _say(strings, row, 'title'),
                  style: text.titleMedium?.copyWith(
                    fontWeight: unread ? FontWeight.w700 : FontWeight.w500,
                  ),
                ),
              ),
              StatusChip(
                strings('notifications.severity.$severity'),
                tone: switch (severity) {
                  'danger' => colors.negative,
                  'warning' => colors.warning,
                  'success' => colors.positive,
                  _ => colors.info,
                },
              ),
            ],
          ),
          ProseText(_say(strings, row, 'body'), style: text.bodyMedium),
          // An alert whose limit could not be applied says so on its own face: held back in
          // silence, it would read as nothing having happened.
          if (data['threshold_applied'] == false && '${data['threshold_note'] ?? ''}'.isNotEmpty)
            NoteBox(tone: Urgency.warning, lines: ['${data['threshold_note']}']),
          if (((row['level'] as num?) ?? 1) > 1)
            ProseText(strings('notifications.raised'), style: text.bodySmall),
          if (row['acknowledged_by'] case final who?)
            ProseText(
              strings('notifications.takenOn', {
                'name': named(who),
                'date': isolated(formats.dateTime(row['acknowledged_at'] as String?)),
              }),
              style: text.bodySmall,
            ),
          if (row['needs_answer'] == true)
            ActRow([RecordAct(strings('notifications.takeOn'), takeOn)], done: onTaken),
          Row(
            children: [
              Expanded(
                child: Text(
                  together(strings, [
                    if (unread) strings('notifications.isUnread'),
                    isolated(formats.dateTime('${row['created_at']}')),
                  ]),
                  style: text.bodySmall?.copyWith(color: colors.subtle),
                ),
              ),
              if (onOpen != null) Icon(Icons.chevron_right_rounded, size: 18, color: colors.subtle),
            ],
          ),
        ],
      ),
    );

    if (onOpen == null) return Card(child: content);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(onTap: onOpen, child: content),
    );
  }
}
