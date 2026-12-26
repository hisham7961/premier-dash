/// What its reader thinks of a result, in two touches: the word, then the reason and the right answer. "Useful"
/// needs no second one. Once somebody answered it, what came of it stands here. The result itself never changes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show settledOn;
import '../parts/asking.dart';
import 'academy_words.dart';

class GiveRemark extends StatelessWidget {
  const GiveRemark(this.academy, {super.key, required this.order, required this.result});

  final AcademyRepository academy;

  /// The number of the work it is about, and of the one result of it.
  final int order;
  final int result;

  @override
  Widget build(BuildContext context) => AsyncSection<List<Json>>(
    title: academySay(Strings.of(context), 'say.title'),
    load: () => academy.saidOf(order),
    builder: (context, said) => _Remark(
      academy,
      order: order,
      result: result,
      // Whoever teaches is told what everybody said, which is no answer of theirs.
      mine: said
          .where(
            (one) => one['is_mine'] == true && one['result_id'] == result && one['step'] == null,
          )
          .firstOrNull,
    ),
  );
}

class _Remark extends StatefulWidget {
  const _Remark(this.academy, {required this.order, required this.result, required this.mine});

  final AcademyRepository academy;
  final int order;
  final int result;

  /// The last thing this reader said of it.
  final Json? mine;

  @override
  State<_Remark> createState() => _RemarkState();
}

class _RemarkState extends State<_Remark> with Acts {
  bool _isAnew = false;

  String _word(String key) => academySay(Strings.of(context), 'say.$key');

  Future<void> _say(String verdict, [Json more = const {}]) =>
      widget.academy.say(widget.order, {'verdict': verdict, 'deliverable': widget.result, ...more});

  Future<void> _choose(String verdict) => act(() async {
    final page = context;
    final done = _word('done');
    if (verdict == 'useful') {
      await _say(verdict);
    } else {
      final sent = await askedIn<bool>(
        page,
        'say $verdict ${widget.result}',
        title: _word(verdict),
        body: _word('note'),
        action: _word('send'),
        boxes: const {'say_why': 'reason'},
        asks: (_) => [
          noteAsk('reason', _word('why.$verdict')),
          noteAsk('right_answer', _word('right'), required: false),
        ],
        send: (answers) async {
          await _say(verdict, {
            'reason': answers['reason'],
            'right_answer': ?answers['right_answer'],
          });

          return true;
        },
      );
      if (sent != true) return;
    }
    if (mounted) setState(() => _isAnew = false);
    if (page.mounted) await settledOn(page, done);
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final mine = _isAnew ? null : widget.mine;

    return SectionCard(
      title: _word('title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          if (mine != null) ...[
            Wrap(
              spacing: 8,
              runSpacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(_word('yours'), style: theme.bodySmall),
                markFor(strings, 'said', mine['verdict']),
                markFor(strings, 'feedback', mine['state']),
              ],
            ),
            if (wordOf(strings, mine['became']) case final became?)
              ProseText('${_word('became')}: $became')
            else if (mapOf(mine['state'])['key'] == 'open')
              QuietLine(_word('doneNext')),
            if (mine['review_note'] case final String note) ProseText(written(note)),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(
                onPressed: () => setState(() => _isAnew = true),
                child: Text(_word('another')),
              ),
            ),
          ] else ...[
            Semantics(
              container: true,
              label: _word('group'),
              child: Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  for (final verdict in const ['useful', 'not_useful', 'wrong', 'incomplete'])
                    OutlinedButton.icon(
                      onPressed: busy ? null : () => _choose(verdict),
                      icon: Icon(signOfVerdict(verdict), size: 18),
                      label: Text(_word(verdict)),
                    ),
                ],
              ),
            ),
            QuietLine(_word('note')),
          ],
          RefusalNote(refusals),
        ],
      ),
    );
  }
}
