/// Whether the invoice lines of one account are known well enough to count units, and what settles it
/// if they are not.
///
/// The server decides the state and counts everything, and this says it in the words of the web.
/// Reading the lines again keeps an accounting server busy for long, and marking the ones Odoo no
/// longer returns decides what counts. Both stay on the web, beside the other readings of that kind,
/// and the card says so where one of them comes next.
library;

import 'package:material_ui/material_ui.dart';

import '../../data/account_sync_repository.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';

class InvoiceLines extends StatelessWidget {
  const InvoiceLines({super.key, required this.auth, required this.account});

  final AuthController auth;
  final int account;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey(account),
    title: Strings.of(context)('accountSync.lines.title'),
    load: () => AccountSyncRepository(auth.api).invoiceLines(account),
    builder: (context, answer) {
      final now = mapOf(answer['data']);
      final state = now['state'] as String?;

      // An account without an invoice has nothing to settle.
      return state == null || state == 'nothing_held'
          ? const SizedBox.shrink()
          : _Lines(now, state);
    },
  );
}

class _Lines extends StatelessWidget {
  const _Lines(this.now, this.state);

  final Json now;
  final String state;

  /// The states another reading of the lines can end.
  static const _readingHelps = {'read_again', 'allow_the_removal', 'down_payments_not_read'};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final text = Theme.of(context).textTheme;
    final last = mapOrNull(now['last_pass']);
    final goes = mapOrNull(now['would_go']);
    final expected = mapOf(now['expected']);
    final helps = _readingHelps.contains(state);
    final asks = helps || state == 'under_way';

    String w(String key, [Json? args]) => strings('accountSync.lines.$key', args);
    num of(Json? row, String key) => row?[key] as num? ?? 0;
    String count(num n) => isolated(formats.count(n));
    String at(Object? moment) => isolated(formats.dateTime('$moment'));
    (String, String) fact(String key, String value) => (w('facts.$key'), value);

    final documents = count(of(goes, 'documents'));
    final changed = of(goes, 'documents_whose_money_would_change');

    return RowPanel(
      children: [
        FoldRow(
          // Open where somebody has to do something about it.
          isOpen: helps || changed > 0,
          lead: const SignMark(Signs.rows),
          name: w('title'),
          // A state this build has no word for reads as the state, not as a key.
          state: NewsMark(
            strings.or('accountSync.lines.states.$state', state),
            news: switch (state) {
              'done' => News.good,
              _ => helps ? News.watch : News.calm,
            },
            isQuiet: state == 'done',
          ),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Text(w('subtitle'), style: context.type.bodySmall),
              if (strings.or('accountSync.lines.says.$state', '').isNotEmpty)
                ProseText(
                  w('says.$state', {
                    'open': count(of(now, 'of_no_known_kind') + of(now, 'not_of_the_document')),
                    'unanswered': count(of(now, 'no_down_payment_answer')),
                    'held': count(of(now, 'held')),
                    'refused': count(of(last, 'refused')),
                    'percent': isolated('${now['percent_allowed_unasked']}%'),
                  }),
                  style: text.bodyMedium,
                ),
              // Where a document would lose money by it, somebody has to look before deciding.
              if (goes != null && changed > 0)
                NoteBox(
                  tone: Urgency.danger,
                  lines: [
                    w('moneyChanges', {'changed': count(changed), 'documents': documents}),
                  ],
                )
              else if (goes != null)
                ProseText(w('moneySame', {'documents': documents}), style: text.bodyMedium),
              if (asks && of(now, 'not_asked_for') > 0)
                ProseText(
                  w('archived', {'n': count(of(now, 'not_asked_for'))}),
                  style: text.bodyMedium,
                ),
              Pairs([
                fact('held', count(of(now, 'held'))),
                fact('known', count(of(now, 'of_a_known_kind'))),
                fact('unknown', count(of(now, 'of_no_known_kind'))),
                fact('other', count(of(now, 'not_of_the_document'))),
                fact('unanswered', count(of(now, 'no_down_payment_answer'))),
                fact('gone', count(of(now, 'marked_gone'))),
                fact('lastPass', switch (last) {
                  _ when state == 'under_way' => w('states.under_way'),
                  null => strings('accountSync.state.never_synced'),
                  {'status': 'succeeded'} => at(last['finished_at']),
                  // One that broke off is the last one too, and has not read the lines in full.
                  _ => w('facts.notFinished', {
                    'when': at(last['finished_at'] ?? last['started_at']),
                  }),
                }),
                if (asks) ...[
                  fact('requests', count(of(expected, 'requests'))),
                  fact('minutes', switch (expected['seconds']) {
                    final num seconds => count((seconds / 60).ceil()),
                    _ => w('notMeasured'),
                  }),
                ],
              ]),
              if (helps) ProseText(w('onTheWeb'), style: text.bodySmall),
            ],
          ),
        ),
      ],
    );
  }
}
