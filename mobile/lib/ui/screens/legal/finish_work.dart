/// Finishing a piece of work: what was done, and the paper that shows it, one already here or a new
/// one from whoever may file papers.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'document_acts.dart';
import 'letter_acts.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

/// Neither has to be given unless the work is [needed] to be shown for. Most work is simply done.
///
/// A paper is looked for among those of [desk]: work of no legal entity has none, and is finished in
/// words alone. [send] is told `completion_note` and `completion_document_id`, each where it was given.
FormSheet finishWorkSheet(
  Strings strings, {
  required String title,
  required String body,
  required String action,
  required Future<Object?> Function(Json told) send,
  Desk? desk,
  PaperWords? words,
  List<Widget> head = const [],
  bool needed = false,
}) {
  String said(Json answers) => '${answers['note'] ?? ''}'.trim();
  bool shown(Json answers) => desk != null && answers['shown'] == true;

  return FormSheet(
    title: title,
    body: body,
    action: action,
    head: head,
    asks: (answers) => [
      FormAsk.words('note', strings('legal.inbox.doneNote'), lines: 2),
      if (desk != null) FormAsk.yes('shown', strings('legal.inbox.donePaper')),
      if (desk case final desk? when shown(answers))
        FormAsk.own(
          'paper',
          strings('legal.inbox.donePaper'),
          // What papers there are to choose from is asked only by somebody who wants to show one.
          (held, onChanged, error) => AsyncSection<PaperWords>(
            rows: 1,
            initial: words,
            load: () => PaperWords.of(desk),
            builder: (_, words) => _ProofFields(
              desk: desk,
              words: words,
              held: mapOf(held),
              onChanged: onChanged,
              error: error,
            ),
          ),
          required: true,
        ),
    ],
    wrong: (name, answers) => switch (name) {
      'note' when needed && said(answers).isEmpty && !shown(answers) => strings(
        'legal.frame.needed',
      ),
      'paper' => mapOf(answers['paper'])['wrong'] as String?,
      _ => null,
    },
    send: (answers) async {
      final proof = shown(answers) ? await provenBy(desk!, mapOf(answers['paper'])) : const {};

      return send({
        if (said(answers).isNotEmpty) 'completion_note': said(answers),
        'completion_document_id': ?proof['proof_document_id'],
      });
    },
  );
}

/// The paper itself. What it holds says what is still wrong with it, under `wrong`.
class _ProofFields extends StatelessWidget {
  const _ProofFields({
    required this.desk,
    required this.words,
    required this.held,
    required this.onChanged,
    required this.error,
  });

  final Desk desk;
  final PaperWords words;
  final Json held;
  final ValueChanged<Object?> onChanged;
  final String? error;

  String? _wrong(Strings strings, Json answers) => switch (answers['proof']) {
    'file' => wrongFile(strings, words, answers['proof_file']),
    _ => answers['proof_document'] == null ? strings('legal.frame.needed') : null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final answers = {'proof': 'document', ...held};
    final asks = proofAsks(
      strings,
      desk,
      words,
      answers,
      ways: desk.mayFile ? const ['document', 'file'] : const ['document'],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        for (final ask in asks)
          ask.field(answers[ask.name], (answer) {
            final next = {...answers, ask.name: answer};
            onChanged({...next, 'wrong': _wrong(strings, next)});
          }, error: identical(ask, asks.last) ? error : null),
      ],
    );
  }
}
