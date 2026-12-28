/// What the sources of an account say that its connector has no word for. It is kept, and no figure guesses. Where the
/// connector was written here, whoever writes connectors says what a word means: it goes into the next version as a
/// proposal, which is handed in and approved in the browser.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/act.dart';
import '../../../kit/rows.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import 'connect_parts.dart';

class WordsNobodyKnows extends StatelessWidget {
  const WordsNobodyKnows(this.account, {super.key, required this.of});

  final Json account;
  final ConnectRepository of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final id = idOf(account['id']);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'words.$key', args);

    return AsyncSection<List<Json>>(
      key: ValueKey('words$id'),
      title: t('title'),
      load: () => of.words(id),
      builder: (context, words) => words.isEmpty
          ? const SizedBox.shrink()
          : RowSheet(
              title: t('title'),
              about: t(account['origin'] == 'written' ? 'subtitle' : 'shipped'),
              children: [
                for (final one in words)
                  EntryRow(
                    name: told(strings, one['says']),
                    about: Strings.bound(
                      '${told(strings, one['dataset_title'])}\n${t('since', {'day': isolated(formatsOf(context).date('${one['since']}'))})}',
                    ),
                    // The one thing to do about a word stands with it, and is not behind a mark.
                    beneath: one['can_be_taken'] == true
                        ? Align(
                            alignment: AlignmentDirectional.centerStart,
                            child: Builder(
                              builder: (context) {
                                final means = _means(strings, id, one);
                                return WordLink(means.label, onPressed: () => means.form!(context));
                              },
                            ),
                          )
                        : null,
                  ),
              ],
            ),
    );
  }

  PageAct _means(Strings strings, int id, Json one) {
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'words.$key', args);

    return askAct(
      t('means'),
      title: t('meansTitle', {'word': isolated('${one['word']}')}),
      body: t('meansSays'),
      action: t('toProposal'),
      about: one['id'],
      held: {'means': one['may_be']},
      asks: () async =>
          (_) => [
            FormAsk.choice(
              'means',
              t('meansWhat'),
              [
                for (final its in rowsOf(one['meanings']))
                  ('${its['value']}', told(strings, its['title']), null),
              ],
              hint: one['may_be'] == null ? null : t('mayBe'),
              required: true,
            ),
          ],
      send: (answers) => of.means(id, one, answers['means']),
      done: t('meant'),
    );
  }
}
