/// A decision about a record that asks first: what it means stands over the button, a reason where one is
/// kept with it. Where somebody was quicker, the page is read again behind the refusal.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart' show Json;
import '../../../widgets/states.dart' show SectionedPage;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';

/// [send] gives what the page says once it was done, where that is not [said].
PageAct askingAct(
  String label, {
  required Future<Object?> Function(Json answers) send,
  String? title,

  /// What it is done to, by name, where [title] does not say it.
  String? about,
  String? body,
  String? action,
  String? said,
  bool reason = false,
  bool danger = false,

  /// The questions that stand folded until somebody wants them.
  Set<String> mayWait = const {},
  List<FormAsk> Function(Json answers)? asks,
  Json held = const {},
  List<Widget> head = const [],
  String? Function(String name, Json answers)? wrong,
}) => PageAct.asking(label, (page) async {
  final strings = Strings.of(page);
  final done = await showSheet<Object>(
    page,
    FormSheet(
      title: title ?? label,
      about: about,
      body: body,
      mayWait: mayWait,
      action: action ?? label,
      danger: danger,
      held: held,
      head: head,
      wrong: wrong,
      asks: (answers) => [
        ...?asks?.call(answers),
        if (reason)
          FormAsk.words(
            'reason',
            strings('strategy.parts.decision.reason'),
            hint: strings('strategy.parts.decision.reasonHint'),
            lines: 3,
            required: true,
          ),
      ],
      send: (answers) async {
        try {
          return await send(answers) ?? true;
        } on ApiException catch (cause) {
          if (const {404, 409, 422}.contains(cause.status) && page.mounted) {
            SectionedPage.refresh(page).ignore();
          }
          rethrow;
        }
      },
    ),
  );
  if (done != null && page.mounted) {
    await settledOn(page, done is String ? done : said ?? strings('strategy.parts.decision.done'));
  }
});
