/// One notice, wherever notices are listed: what it says, where that can be read, and who has taken
/// it on.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/reader_pages.dart';
import '../../models/records.dart' show SessionUser;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import 'account_pieces.dart';
import 'account_sync_screen.dart';
import 'errors_screen.dart';
import 'files_set_aside_screen.dart';
import 'legal/act_sheet.dart';
import 'legal/compliance_pieces.dart' show LinkLine;
import 'legal/legal_links.dart';
import 'legal/paper_pieces.dart';
import 'odoo_accounts_screen.dart';
import 'record_detail_screens.dart';
import 'recovery_screen.dart';

/// The words of a notice in the language on screen, whichever one the server answered in.
String noticeSays(Strings strings, Json row, String field) =>
    inLanguage(strings, row['${field}_en'], row['${field}_ar']) ?? '${row[field] ?? ''}';

/// Where a notice leads, or null where this app has no page for it.
///
/// Beside the legal center's pages, only the links that name a record are honoured. A link to a
/// section opens nothing, because pushing a whole tab over the list is not what tapping a notice
/// means, and one that cannot go anywhere draws no tap target at all.
Future<void> Function()? followNotice(
  BuildContext context,
  Json row, {
  required AuthController auth,
  FiltersController? filters,
}) {
  final address = '${row['deep_link'] ?? ''}';

  if (filters != null) {
    final legal = legalLink(context, address, auth: auth, filters: filters);
    if (legal != null) return legal;
  }

  // A page of its own rather than a section, and what the notice asks for is done there.
  if (address == '/admin/files' && mayDecideFiles(auth.user)) {
    return () => openPage<void>(context, FilesSetAsideScreen(auth: auth));
  }

  // Work in the background that fails or waits is told on the page of faults.
  if (address == '/admin/errors' && _maySeeFaults(auth.user)) {
    return () => openPage<void>(context, ErrorsScreen(auth: auth));
  }

  final account = accountLink(context, address, auth);
  if (account != null) return account;

  final record = RegExp(r'^/(orders|invoices|products|admin/recoveries)/(\d+)$')
      .firstMatch(address);
  if (record == null || !auth.opensPage(pageAt(address) ?? '')) return null;

  final id = int.parse(record[2]!);
  final title = noticeSays(Strings.of(context), row, 'title');

  return () => openPage<void>(context, switch (record[1]) {
    'orders' => RecordDetailScreen.order(auth: auth, id: id, title: title, filters: filters),
    'invoices' => RecordDetailScreen.invoice(auth: auth, id: id, title: title, filters: filters),
    'admin/recoveries' => RecoveryScreen(auth: auth, id: id),
    _ => RecordDetailScreen.product(auth: auth, id: id, title: title, filters: filters),
  });
}

bool _maySeeFaults(SessionUser? user) => user != null && user.opens('admin.errors');

/// The page about the Odoo account an address names, or null where this reader may not open it. An
/// address written before accounts were named leaves the choice to the page.
Future<void> Function()? accountLink(BuildContext context, String address, AuthController auth) {
  final parts = RegExp(r'^/admin/(odoo|sync)(?:\?connection=(\d+))?$').firstMatch(address);
  final id = int.tryParse(parts?[2] ?? '');

  return switch (parts?[1]) {
    'odoo' when mayManageAccounts(auth.user) => () => openPage<void>(
      context,
      OdooAccountsScreen(auth: auth, requestedAccountId: id),
    ),
    'sync' when mayWatchAccounts(auth.user) => () => openPage<void>(
      context,
      AccountSyncScreen(auth: auth, accountId: id),
    ),
    _ => null,
  };
}

/// Opening one is reading it. Whether that was kept must not hold the reader back.
Future<void> openNotice(
  BuildContext context,
  Json row,
  Future<void> Function() follow, {
  required AuthController auth,
  FiltersController? filters,
}) {
  if (row['read_at'] == null) auth.notifications.markRead(ids: [idOf(row['id'])]).ignore();

  final company = filters?.bringIntoView([for (final one in listOf(row['companies'])) idOf(one)]);
  if (company != null) {
    sayDone(
      context,
      Strings.of(context)('notifications.nowShowing', {'company': named(company.displayName)}),
    );
  }

  return follow();
}

/// What a notice says, how serious it is, when it was written, and who has taken it on.
class NoticeWords extends StatelessWidget {
  const NoticeWords(
    this.row, {
    super.key,
    this.isUnderDay = false,
    required this.takeOn,
    required this.onTaken,
  });

  final Json row;

  /// It stands under the day it came on, and says the hour alone.
  final bool isUnderDay;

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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 10,
          children: [
            Expanded(
              child: Text(
                noticeSays(strings, row, 'title'),
                style: unread ? text.titleMedium : text.bodyLarge,
              ),
            ),
            // For information is the usual one and has no word.
            if (severity != 'info')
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
        ProseText(noticeSays(strings, row, 'body'), style: text.bodyMedium),
        // An alert whose limit could not be applied says so on its own face: held back in
        // silence, it would read as nothing having happened.
        if (data['threshold_applied'] == false && '${data['threshold_note'] ?? ''}'.isNotEmpty)
          NoteBox(tone: Urgency.warning, lines: ['${data['threshold_note']}']),
        if (((row['level'] as num?) ?? 1) > 1)
          ProseText(strings('notifications.raised'), style: text.bodySmall)
        else if (data['asked_first'] == true)
          ProseText(strings('notifications.askedFirst'), style: text.bodySmall),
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
        // In the list nearly every row is unread, and how many are is said over it: there a point before the hour says so to
        // whoever sees it, and the word to whoever hears it.
        Row(
          spacing: Space.two,
          children: [
            if (unread && isUnderDay)
              Semantics(
                label: strings('notifications.isUnread'),
                child: Container(
                  width: 8,
                  height: 8,
                  decoration: BoxDecoration(shape: BoxShape.circle, color: context.hues.lime.ink),
                ),
              ),
            Flexible(
              child: Text(
                together(strings, [
                  if (unread && !isUnderDay) strings('notifications.isUnread'),
                  isolated(
                    isUnderDay
                        ? formats.time('${row['created_at']}')
                        : formats.dateTime('${row['created_at']}'),
                  ),
                ]),
                style: text.bodySmall?.copyWith(color: colors.subtle),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

/// The alerts this person does not get yet, a few lines for the companies of each account, and what they wait for. It
/// stands before the notices, because without it a quiet list reads as a quiet business.
class WaitingAlerts extends StatelessWidget {
  const WaitingAlerts(this.waiting, {super.key, required this.auth, this.grip});

  /// `meta.waiting` of the list of notices.
  final List<Json> waiting;
  final AuthController auth;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.amber,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(Strings.of(context)('notifications.waiting.title'))),
          for (final one in waiting) _account(context, one),
          if (grip?.bottomEnd != null) AboveGrip(grip, child: null),
        ],
      ),
    ),
  );

  Widget _account(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final names = [for (final alert in rowsOf(one['alerts'])) nameOf(strings, alert) ?? ''];
    // Only somebody who may open the page of that account is told its name.
    final account = mapOrNull(one['account']);
    final follow = account == null
        ? null
        : accountLink(context, '/admin/sync?connection=${account['id']}', auth);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        ProseText(
          inLanguage(strings, one['message'], one['message_ar']) ?? '',
          style: context.type.bodyMedium,
        ),
        ProseText(
          strings('notifications.waiting.which', {'names': formatsOf(context).list(names)}),
          style: context.type.bodySmall,
        ),
        if (follow != null)
          LinkLine(
            strings('notifications.waiting.open', {'name': named(account?['name'])}),
            follow,
          ),
      ],
    );
  }
}
