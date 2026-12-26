/// A form that an advice on the staff opened: what it has in it, what speaks for it, and the note that comes with it.
/// Reading it changes nothing. Once the act of the form is done, the note goes back, and the server looks in its
/// own records for what was carried out, so that the advice and the act lead to each other.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/quality_repository.dart';
import '../../../../data/workforce/workforce_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show NoteBox, refusalsOf, sayDone;
import '../parts/asking.dart' show QuietLine;
import 'quality_words.dart';

class Advised {
  const Advised._(this._quality, this._told);

  final QualityRepository _quality;
  final Json _told;

  /// The office it was read in. It is about whoever works there.
  int? get office => _quality.office;

  Json get filled => mapOf(_told['filled']);

  /// Opens [form] with the advice of this [key], or says that nothing speaks for it any more. An act is opened for
  /// nobody whose advice is gone or closed to them.
  static Future<void> open(
    BuildContext context,
    WorkforceDesk desk,
    String key,
    Future<void> Function(Advised advice) form,
  ) async {
    final quality = QualityRepository(desk);
    final Json told;
    try {
      told = await quality.adviceOf(key);
    } on ApiException catch (cause) {
      if (!context.mounted) return;
      final strings = Strings.of(context);
      sayDone(
        context,
        cause.status == 404
            ? qualitySay(strings, 'advice.gone')
            : refusalsOf(strings, cause).join(' '),
      );

      return;
    }
    if (!context.mounted) return;
    // No button was pressed for it, so why it was not done is said here.
    try {
      await form(Advised._(quality, told));
    } catch (thrown) {
      final cause = refusalIn(thrown);
      if (cause == null) rethrow;
      if (context.mounted) sayDone(context, refusalsOf(Strings.of(context), cause).join(' '));
    }
  }

  /// The act is done and stands. That its way back to the advice is missing changes nothing about it.
  Future<void> done() async {
    try {
      await _quality.carriedOut('${_told['note']}');
    } on ApiException {
      return;
    }
  }

  /// What speaks for it, beside the questions of the form.
  Widget reasons(Strings strings) => NoteBox(
    tone: Urgency.info,
    title: qualitySay(strings, 'advice.speaks'),
    lines: [
      for (final why in rowsOf(_told['because'])) ?saidIn(strings, why),
      qualitySay(strings, 'advice.stillYours'),
    ],
  );
}

/// A page an advice led to. The advice is asked for once, when the office is known, and [adviceIn] has it for as long
/// as something speaks for it and that office is the one in view.
mixin TakesAdvice<T extends StatefulWidget> on State<T> {
  Advised? _advice;
  var _isAsked = false;

  Advised? adviceIn(WorkforceDesk desk) => _advice?.office == desk.office ? _advice : null;

  void askAdvice(BuildContext context, WorkforceDesk desk, String? key) {
    if (key == null || _isAsked) return;
    _isAsked = true;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!context.mounted) return;
      Advised.open(context, desk, key, (told) async {
        if (mounted) setState(() => _advice = told);
      });
    });
  }
}

/// The pieces of work an advice would move, each of which may be left where it is.
class WhichWork extends StatelessWidget {
  const WhichWork(this.orders, {super.key, required this.chosen, required this.onChanged});

  /// `[{id, title, title_ar, ticked}]`, of which a title is missing where the work is closed to the reader.
  final List<Json> orders;
  final Set<int> chosen;
  final ValueChanged<Set<int>> onChanged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        QuietLine(qualitySay(strings, 'advice.whichHint')),
        for (final one in orders)
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            controlAffinity: ListTileControlAffinity.leading,
            value: chosen.contains(idOf(one['id'])),
            onChanged: (ticked) => onChanged({
              for (final other in chosen)
                if (other != idOf(one['id'])) other,
              if (ticked ?? false) idOf(one['id']),
            }),
            title: Text(
              isolated(
                inLanguage(strings, one['title'], one['title_ar']) ??
                    qualitySay(strings, 'advice.closedWork'),
              ),
            ),
          ),
      ],
    );
  }
}
