/// Doing something about a record of the center: asked on a sheet or done at a press. Where the server
/// refuses because the record has moved, the page is read again behind the reason.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../models/papers.dart' show Json;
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

/// An act that asks something first. [asks] is worked out when it is opened, since whom it can be given
/// to is asked of the server then. [after] takes the reader on once it was done and said.
PageAct askAct(
  String label, {
  String? title,
  String? body,
  String? action,
  bool danger = false,
  List<Widget> head = const [],
  Json held = const {},
  required Future<List<FormAsk> Function(Json answers)> Function() asks,
  required Future<void> Function(Json answers) send,
  required String done,
  VoidCallback? after,
}) => PageAct.asking(label, (page) async {
  final questions = await asks();
  if (!page.mounted) return;
  final sent = await showSheet<bool>(
    page,
    FormSheet(
      title: title ?? label,
      body: body,
      action: action ?? label,
      danger: danger,
      head: head,
      held: held,
      asks: questions,
      send: (answers) async {
        await doneOrReadAgain(page, () => send(answers));

        return true;
      },
    ),
  );
  if (sent != true) return;
  if (page.mounted) await settledOn(page, done);
  after?.call();
});

/// A sentence that has to be written, and one that may be left out.
FormAsk noteAsk(String name, String label, {bool required = true, String? hint}) =>
    FormAsk.words(name, label, hint: hint, required: required, lines: 3);
