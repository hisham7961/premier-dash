/// Alerts the backend raised: an overdue invoice, a stock level, a sync that failed.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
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
  final _view = GlobalKey<PagedListState<Map<String, dynamic>>>();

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
      body: PagedList<Map<String, dynamic>>(
        key: _view,
        // One page at a time, with the server's own total above them and the rest fetched as
        // the reader reaches the bottom. The screen used to ask for page one and nothing
        // else, and read neither `meta.total` nor `meta.last_page`, so an owner with more
        // than thirty alerts was shown thirty of them with nothing saying the feed was
        // incomplete — on the one list in the product whose whole job is to be complete.
        fetch: (page) => widget.auth.notifications.page(page: page),
        emptyText: strings('notifications.empty'),
        itemBuilder: (context, row) => _AlertCard(
          row: row,
          strings: strings,
          formats: formats,
          onOpen: _opener(context, row, strings),
        ),
      ),
    );
  }

  /// What tapping this alert does, or null when there is nothing for it to do.
  ///
  /// Read off the server's own `deep_link`, which the detectors have written since alerts
  /// shipped and which neither client read: an alert about an overdue invoice was a dead end
  /// on the device the owner is most likely to read it on. Beside the legal center's pages, only
  /// the three links that name a record the handset has a screen for are honoured — a link to a section opens nothing,
  /// because pushing a whole tab over the alert list is not what tapping an alert means, and
  /// a row that cannot go anywhere draws no tap target at all rather than an affordance that
  /// does nothing.
  VoidCallback? _opener(BuildContext context, Map<String, dynamic> row, Strings strings) {
    final chosen = widget.filters;

    // An alert about a legal entity opens the page it is about, on that entity.
    if (chosen != null) {
      final legal = legalLink(
        context,
        row['deep_link'] as String?,
        auth: widget.auth,
        filters: chosen,
      );
      if (legal != null) return legal;
    }

    final match = RegExp(r'^/(orders|invoices|products)/(\d+)$')
        .firstMatch('${row['deep_link'] ?? ''}');
    if (match == null) return null;

    final id = int.tryParse(match.group(2)!);
    if (id == null) return null;

    final title = _say(row, 'title', strings) ?? '${row['type']}';
    final auth = widget.auth;
    final filters = widget.filters;

    final destination = switch (match.group(1)) {
      'orders' => RecordDetailScreen.order(auth: auth, id: id, title: title, filters: filters),
      'invoices' => RecordDetailScreen.invoice(auth: auth, id: id, title: title, filters: filters),
      'products' => RecordDetailScreen.product(auth: auth, id: id, title: title, filters: filters),
      _ => null,
    };

    if (destination == null) return null;

    return () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => destination));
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

/// One alert: what happened, how serious it is, and when.
///
/// Tappable where the server named a record this app can open, and a plain card where it did
/// not. The whole card is the target rather than a chevron in the corner: on a phone the
/// thing the thumb reaches for is the thing being read.
class _AlertCard extends StatelessWidget {
  const _AlertCard({required this.row, required this.strings, required this.formats, this.onOpen});

  final Map<String, dynamic> row;
  final Strings strings;
  final Formats formats;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final unread = row['read_at'] == null;
    final severity = '${row['severity'] ?? 'info'}';

    final content = Padding(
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
                  _NotificationsScreenState._say(row, 'title', strings) ?? '${row['type']}',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
              ),
              StatusChip(
                strings('notifications.severity.$severity'),
                // The API's own vocabulary: info, success, warning, danger. 'critical' was
                // never one of them, so a danger alert used to arrive wearing the colour of
                // a notice.
                tone: switch (severity) {
                  'danger' => PremierColors.of(context).negative,
                  'warning' => PremierColors.of(context).warning,
                  'success' => PremierColors.of(context).positive,
                  _ => PremierColors.of(context).info,
                },
              ),
            ],
          ),
          if (_NotificationsScreenState._say(row, 'body', strings) case final String body) ...[
            const SizedBox(height: 6),
            Text(body, style: Theme.of(context).textTheme.bodyMedium),
          ],
          // An alert whose amount filter could not be applied — no exchange rate for that day
          // — says so on its own face. It was sent rather than dropped, because a figure
          // withheld in silence reads as nothing having happened at all.
          if (_NotificationsScreenState._thresholdNote(row) case final String note) ...[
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
          Row(
            children: [
              Expanded(
                child: Text(
                  formats.dateTime('${row['created_at']}'),
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(color: PremierColors.of(context).subtle, fontSize: 11.5),
                ),
              ),
              if (onOpen != null)
                Icon(
                  Icons.chevron_right_rounded,
                  size: 18,
                  color: PremierColors.of(context).subtle,
                ),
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
