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
                              decoration: const BoxDecoration(
                                color: Tone.brand,
                                shape: BoxShape.circle,
                              ),
                            ),
                          Expanded(
                            child: Text(
                              '${row['title'] ?? row['type']}',
                              style: Theme.of(context).textTheme.titleMedium,
                            ),
                          ),
                          StatusChip(
                            severity,
                            tone: switch (severity) {
                              'critical' => Tone.negative,
                              'warning' => Tone.warning,
                              _ => Tone.info,
                            },
                          ),
                        ],
                      ),
                      if (row['body'] != null) ...[
                        const SizedBox(height: 6),
                        Text('${row['body']}', style: Theme.of(context).textTheme.bodyMedium),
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
}
