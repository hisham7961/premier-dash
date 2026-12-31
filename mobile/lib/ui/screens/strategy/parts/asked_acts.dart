/// Doing something about a record of the center: asked on a sheet or done at a press. Where the server
/// refuses because the record has moved, the page is read again behind the reason. What was read before is
/// agreed to by nobody then: the sheet is put away, and what was typed into it is there when it is opened again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../models/papers.dart' show Json;
import '../../../../l10n/strings.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';

/// Sends it. Somebody can have been quicker, or it moved meanwhile: the page shows what stands now.
Future<void> doneOrReadAgain(BuildContext page, Future<void> Function() send) async {
  try {
    await send();
  } on ApiException catch (cause) {
    if (const {404, 409, 422}.contains(cause.status) && page.mounted) {
      SectionedPage.refresh(page).ignore();
    }
    rethrow;
  }
}

/// An act done at a press, with the words that say it was done.
PageAct pressAct(String label, {required Future<void> Function() send, required String done}) =>
    PageAct(label, (page) async {
      await doneOrReadAgain(page, send);

      return done;
    });

/// The answer of a sheet that is put away because what it was opened over no longer stands.
class PutAway {
  const PutAway(this.cause, this.typed);

  final ApiException cause;

  /// What the reader had put in, and nothing that came from the record.
  final Json typed;
}

/// What was typed into the sheets that were put away, by the place on the page their act stands in.
final _typed = Expando<Map<String, Json>>();

/// What was typed into the sheet of the act called [name], for one that has more than one of them. Empty where
/// none was put away.
Json typedBefore(BuildContext page, String name) => _typed[page]?[name] ?? const {};

void keepTyped(BuildContext page, String name, Json typed) => (_typed[page] ??= {})[name] = typed;

/// Shows the [sheet] of the act called [name] and answers what it did. A sheet that answers [PutAway] was
/// refused because the record had changed: the page is read again, the reason is thrown for the bar the act
/// stands in, and [sheet] is given what was typed the next time.
Future<T?> askedOver<T>(BuildContext page, String name, Widget Function(Json typed) sheet) async {
  final typed = _typed[page] ??= {};
  final (strings, messages) = (Strings.of(page), ScaffoldMessenger.maybeOf(page));
  final answer = await showSheet<Object>(page, sheet(typed[name] ?? const {}));
  if (answer is! PutAway) {
    if (answer != null) typed.remove(name);

    return answer as T?;
  }
  typed[name] = answer.typed;
  if (page.mounted) await SectionedPage.refresh(page);
  await WidgetsBinding.instance.endOfFrame;
  // The act went with what it was about, and its bar with it.
  if (!page.mounted) {
    messages?.showSnackBar(SnackBar(content: Text(refusalsOf(strings, answer.cause).join(' '))));
  }

  throw answer.cause;
}

/// Of the [answers] those that are not what the form was opened with.
Json newlyTyped(Json answers, Json held) => {
  for (final MapEntry(:key, :value) in answers.entries)
    if ('${value ?? ''}' != '${held[key] ?? ''}') key: value,
};

/// The questions of the act called [name] on a sheet over [page], and what [send] did with the answers, or null
/// where the sheet was put away. A record that changed meanwhile puts it away as [askedOver] says; with [goesOn]
/// it stays open.
Future<T?> askedIn<T>(
  BuildContext page,
  String name, {
  required String title,
  required String action,
  String? record,
  String? body,
  bool danger = false,
  List<Widget> head = const [],
  Json held = const {},
  bool goesOn = false,
  Map<String, String>? boxes,
  Set<String> mayWait = const {},
  Set<String> usual = const {},
  String? waitsUnder,
  List<AskFold> folds = const [],
  String? follows,
  required List<FormAsk> Function(Json answers) asks,
  required Future<Object?> Function(Json answers) send,
}) => askedOver<T>(
  page,
  name,
  (typed) => FormSheet(
    title: title,
    about: record,
    body: body,
    action: action,
    danger: danger,
    head: head,
    held: {...held, ...typed},
    asks: asks,
    boxes: boxes,
    mayWait: mayWait,
    usual: usual,
    waitsUnder: waitsUnder,
    folds: folds,
    follows: follows,
    send: (answers) async {
      Object? done;
      await doneOrReadAgain(page, () async {
        try {
          done = await send(answers);
        } on ApiException catch (cause) {
          if (goesOn || cause.status != 409) rethrow;
          done = PutAway(cause, newlyTyped(answers, held));
        }
      });

      return done;
    },
  ),
);

/// An act that asks something first. [asks] is worked out when it is opened, since whom it can be given
/// to is asked of the server then. [after] takes the reader on once it was done and said.
///
/// [record] is what it is done to, by name, and stands under the title: the row it was pressed in lies under the sheet.
/// [about] tells the record from its neighbours where the same act stands beside each of them and [title] does
/// not name it. With [goesOn] the sheet stays open over a record that changed: only for words that hold however
/// it stands by now, sent with what is seen of it at that moment. [boxes] says which question each problem of a
/// refusal is about, [usual] what is answered already and only told on the line of what may wait, and [folds] names
/// the lines a long form keeps its later questions behind.
PageAct askAct(
  String label, {
  String? title,
  String? record,
  String? body,
  String? action,
  bool danger = false,
  List<Widget> head = const [],
  Json held = const {},
  Object? about,
  bool goesOn = false,
  Map<String, String>? boxes,
  Set<String> mayWait = const {},
  Set<String> usual = const {},
  String? waitsUnder,
  List<AskFold> folds = const [],
  String? follows,
  required Future<List<FormAsk> Function(Json answers)> Function() asks,
  required Future<void> Function(Json answers) send,
  required String done,
  VoidCallback? after,
}) => PageAct.asking(label, (page) async {
  final questions = await asks();
  if (!page.mounted) return;
  final sent = await askedIn<bool>(
    page,
    [label, title, about].join('\n'),
    title: title ?? label,
    record: record,
    body: body,
    action: action ?? label,
    danger: danger,
    head: head,
    held: held,
    goesOn: goesOn,
    boxes: boxes,
    mayWait: mayWait,
    usual: usual,
    waitsUnder: waitsUnder,
    folds: folds,
    follows: follows,
    asks: questions,
    send: (answers) async {
      await send(answers);

      return true;
    },
  );
  if (sent != true) return;
  if (page.mounted) await settledOn(page, done);
  after?.call();
});

/// A sentence that has to be written, and one that may be left out.
FormAsk noteAsk(String name, String label, {bool required = true, String? hint}) =>
    FormAsk.words(name, label, hint: hint, required: required, lines: 3);
