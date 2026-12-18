/// Alerts the backend raised: an overdue invoice, a stock level, a sync that failed.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  Future<void> _markAllRead() async {
    try {
      await widget.auth.notifications.markRead();
      _view.currentState?.refresh();
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(Strings.of(context)('state.error'))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Scaffold(
      appBar: AppBar(
        title: Text(strings('notifications.title')),
        actions: [
          TextButton(onPressed: _markAllRead, child: Text(strings('notifications.markRead'))),
        ],
      ),
      body: AsyncView<Map<String, dynamic>>(
        key: _view,
        load: () => widget.auth.notifications.index(),
        builder: (context, data, state) {
          final rows = ((data['data'] as List?) ?? const []).whereType<Map>().toList();

          if (rows.isEmpty) {
            return ListView(
              padding: const EdgeInsets.all(24),
              children: [
                const SizedBox(height: 60),
                StateBlock(state: LoadState.empty, title: strings('notifications.empty')),
              ],
            );
          }

          return ListView.separated(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
            itemCount: rows.length,
            separatorBuilder: (_, _) => const SizedBox(height: 10),
            itemBuilder: (context, index) {
              final row = rows[index].cast<String, dynamic>();
              final unread = row['read_at'] == null;
              final severity = '${row['severity'] ?? 'info'}';

              return Card(
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          if (unread)
                            Container(
                              width: 7,
                              height: 7,
                              margin: const EdgeInsetsDirectional.only(end: 8),
                              decoration: BoxDecoration(
                                color: PremierColors.of(context).brand,
                                shape: BoxShape.circle,
                              ),
                            ),
                          Expanded(
                            child: Text(
                              _say(row, 'title', strings) ?? '${row['type']}',
                              style: Theme.of(context).textTheme.titleMedium,
                            ),
                          ),
                          StatusChip(
                            strings('notifications.severity.$severity'),
                            // The API's own vocabulary: info, success, warning, danger.
                            // 'critical' was never one of them, so a danger alert used to
                            // arrive wearing the colour of a notice.
                            tone: switch (severity) {
                              'danger' => PremierColors.of(context).negative,
                              'warning' => PremierColors.of(context).warning,
                              'success' => PremierColors.of(context).positive,
                              _ => PremierColors.of(context).info,
                            },
                          ),
                        ],
                      ),
                      if (_say(row, 'body', strings) case final String body) ...[
                        const SizedBox(height: 6),
                        Text(body, style: Theme.of(context).textTheme.bodyMedium),
                      ],
                      // An alert whose amount filter could not be applied — no exchange rate
                      // for that day — says so on its own face. It was sent rather than
                      // dropped, because a figure withheld in silence reads as nothing having
                      // happened at all.
                      if (_thresholdNote(row) case final String note) ...[
                        const SizedBox(height: 8),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                          decoration: BoxDecoration(
                            color: PremierColors.of(context).warning.withValues(alpha: 0.10),
                            borderRadius: BorderRadius.circular(6),
                            border: BorderDirectional(
                              start: BorderSide(color: PremierColors.of(context).warning, width: 2),
                            ),
                          ),
                          child: Text(
                            note,
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(color: PremierColors.of(context).subtle),
                          ),
                        ),
                      ],
                      const SizedBox(height: 8),
                      Text(
                        formats.dateTime('${row['created_at']}'),
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(color: PremierColors.of(context).subtle, fontSize: 11.5),
                      ),
                    ],
                  ),
                ),
              );
            },
          );
        },
      ),
    );
  }

  /// A notification's text in the language on screen.
  ///
  /// The server writes every alert in both languages and answers in the one the request
  /// asks for; reading the pair directly means a payload fetched before the reader
  /// switched language still shows the right words.
  static String? _say(Map<String, dynamic> row, String field, Strings strings) {
    final value = strings.isArabic
        ? (row['${field}_ar'] ?? row[field])
        : (row['${field}_en'] ?? row[field]);
    final text = value?.toString();
    return text == null || text.isEmpty ? null : text;
  }

  /// The note a notification carries when its amount filter could not be applied.
  ///
  /// Returns null unless the server explicitly said the filter did not run, so an ordinary
  /// alert never grows a stripe it has no reason for.
  static String? _thresholdNote(Map<String, dynamic> row) {
    final data = row['data'];

    if (data is! Map) return null;
    if (data['threshold_applied'] != false) return null;

    final note = data['threshold_note'];

    return note is String && note.isNotEmpty ? note : null;
  }
}
