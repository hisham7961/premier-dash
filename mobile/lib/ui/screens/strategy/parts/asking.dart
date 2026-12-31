/// Whose records a page of the center reads and what its reader may do, and acts that ask something first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';

class CenterReader {
  const CenterReader({required this.auth, required this.filters, required this.subject});

  final AuthController auth;
  final FiltersController filters;
  final StrategySubject subject;

  /// Whether they may at the company in view. The server asks again where it is done.
  bool may(String permission) => auth.user?.canAt(permission, idOf(subject.company['id'])) ?? false;

  /// Null where the page is not theirs. The page asks again once its reader is back.
  VoidCallback? tap(BuildContext context, String? address) =>
      centerTap(context, address, auth: auth, filters: filters);
}

/// What a link asks for belongs to the company it was opened on. Once another one is in view it asks for
/// nothing: its numbers are those of the first.
class LinkStart {
  LinkStart(this._at);

  final Map<String, String> _at;
  Object? _company;

  Map<String, String> of(StrategySubject subject) {
    _company ??= subject.company['id'];

    return subject.company['id'] == _company ? _at : const {};
  }
}

/// What was answered in a sheet: words without the space around them, and nothing that was left empty.
Json saidIn(Json answers) => {
  for (final MapEntry(key: name, :value) in answers.entries)
    if (value is String ? value.trim() : value case final said? when said != '') name: said,
};

/// One act that is told something first, or is asked about once more. A refusal stands in the sheet; where it
/// says that somebody was quicker, the page is read again behind it.
PageAct actAsking(
  String label, {
  String? title,

  /// What it is done to, by name, where [title] does not say it.
  String? about,
  String? body,
  String? action,
  String? done,
  bool danger = false,

  /// The questions that stand folded until somebody wants them.
  Set<String> mayWait = const {},
  Json held = const {},
  List<FormAsk> Function(Json answers)? asks,
  String? Function(String name, Json answers)? wrong,

  /// Given what [saidIn] keeps of the answers.
  required Future<Object?> Function(Json said) send,

  /// What comes of it besides reading the page again, given what [send] answered.
  void Function(BuildContext context, Object? answer)? then,
}) => PageAct.asking(label, (page) async {
  final answer = await showSheet<Object>(
    page,
    FormSheet(
      title: title ?? label,
      about: about,
      body: body,
      mayWait: mayWait,
      action: action ?? label,
      danger: danger,
      held: held,
      asks: asks ?? (_) => const [],
      wrong: wrong,
      send: (answers) async {
        try {
          return await send(saidIn(answers)) ?? true;
        } on ApiException catch (cause) {
          if (const {404, 409, 422}.contains(cause.status) && page.mounted) {
            SectionedPage.refresh(page).ignore();
          }
          rethrow;
        }
      },
    ),
  );
  if (answer == null || !page.mounted) return;
  then?.call(page, answer);
  await settledOn(page, done ?? Strings.of(page)('strategy.parts.decision.done'));
});

/// Why it is done.
FormAsk reasonAsked(Strings strings, {String? label, String? hint}) => FormAsk.words(
  'because',
  label ?? strings('strategy.parts.decision.reason'),
  hint: hint ?? strings('strategy.parts.decision.reasonHint'),
  required: true,
  lines: 3,
);
