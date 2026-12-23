/// A share of the company passing from one holder to another, by a decision on record.
///
/// The two holdings are written anew together, so that neither is ever counted twice. Whether the
/// share has passed in law is for the register, and the server says which it is once this is done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'company_forms.dart';
import 'company_words.dart';
import 'decision_acts.dart' show decideFirst;

/// Somebody who holds no share yet, among those who do.
const _somebodyNew = 'new';

extension TransferForms on RecordForms {
  /// [facts] are what is on record about the company, its holdings among them.
  Future<Object?> transferShare(BuildContext context, List<Json> facts) async {
    final strings = Strings.of(context);
    final title = strings('legal.owners.transfer.title');
    final comesOf = decision(strings, await ready(), decided('transfer'), required: true);
    if (!context.mounted) return null;

    // The shares pass because somebody decided it, so there is nothing to enter before there is one.
    if (comesOf.isEmpty) {
      return decideFirst(
        context,
        this,
        title: title,
        why: strings('legal.owners.transfer.decideFirst'),
        kind: 'share_transfer',
      );
    }

    final holders = [
      for (final (id, name, share) in holdersNow(facts))
        Choice('$id', name, detail: share, sent: id),
    ];
    final isNew = answered('to', const {_somebodyNew});

    final answer = await showSheet<Object>(
      context,
      BoxSheet(
        title: title,
        body: strings('legal.owners.transfer.body'),
        action: strings('legal.owners.transfer.action'),
        boxes: [
          Box.choice(
            'from',
            strings('legal.owners.transfer.from'),
            required: true,
            choices: holders,
          ),
          Box.figure(
            'percentage',
            strings('legal.owners.transfer.share'),
            hint: strings('legal.owners.transfer.shareHint'),
            required: true,
          ),
          Box.choice(
            'to',
            strings('legal.owners.transfer.to'),
            required: true,
            notAs: 'from',
            choices: [
              Choice(_somebodyNew, strings('legal.owners.transfer.somebodyNew')),
              ...holders,
            ],
          ),
          // Named as the server names them, so that why one was refused is said beside it.
          Box.words('to.name', strings('legal.owners.transfer.name'), required: true, when: isNew),
          Box.choice(
            'to.country',
            strings('legal.shared.country'),
            choices: countryChoices(strings),
            when: isNew,
          ),
          Box.day('effective_on', strings('legal.owners.transfer.on'), required: true),
          ...comesOf,
          paper(strings, required: true),
          source(strings),
        ],
        held: const {'to': _somebodyNew},
        send: (said) => desk.record.transferShare({
          for (final MapEntry(:key, :value) in said.entries)
            if (key != 'to' && !key.startsWith('to.')) key: value,
          'to': said['to'] == _somebodyNew
              ? {'name': said['to.name'], 'country': ?said['to.country']}
              : {'holding_id': said['to']},
        }),
      ),
    );
    if (answer == null || !context.mounted) return answer;

    final effect = textIn(strings, mapOf(mapOf(answer)['data'])['effect']);
    if (effect.isNotEmpty) await tell(context, title, [effect]);

    return answer;
  }
}
