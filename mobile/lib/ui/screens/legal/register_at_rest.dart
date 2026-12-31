/// That a tax register of a company is turned off: since when, by whom and why, and every time it
/// was turned off or on.
///
/// What is recorded in it is read below as before, and is owed as before. A page that only said
/// "off" would be read as "nothing is due", so this says it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'legal_modules.dart';
import 'paper_pieces.dart';

/// Whether a register of [entity] is turned off and still read, as `GET /legal/entities` says.
bool restsFor(Json entity, LegalModule register) =>
    listOf(entity['parts_resting']).contains(register.name);

/// What can still be written on a page of a register that is off.
enum StillTakes { nothing, liability, filed }

class RegisterAtRest extends StatelessWidget {
  const RegisterAtRest(
    this.register, {
    super.key,
    required this.auth,
    required this.entity,
    this.takes = StillTakes.nothing,
  });

  final LegalModule register;
  final AuthController auth;
  final int entity;
  final StillTakes takes;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: () => TaxRepository(auth.api, entity).registers(),
    rows: 2,
    builder: (context, answer) {
      final state = rowsOf(answer['data'])
          .where((one) => one['key'] == register.name && one['on'] == false)
          .firstOrNull;

      return state == null ? const SizedBox.shrink() : RestNotice(state, takes);
    },
  );
}

/// The same where one record came with how its register stands, as a return does.
class RestNotice extends StatelessWidget {
  const RestNotice(this.state, this.takes, {super.key});

  final Json state;
  final StillTakes takes;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final history = rowsOf(state['history']);
    String said(String key, [Json? args]) => strings('legal.atRest.$key', args);
    Json when(Object? on, Object? by) => {'on': isolated(formats.date('$on')), 'name': named(by)};

    // One line in the place of the lead: that it is off, since when, and what is so nevertheless. Why, and every time before,
    // open under it.
    return Tile(
      padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.two),
      child: FoldRow(
        name: said('title', {'register': named(nameOf(strings, state))}),
        lead: Icon(Signs.power, size: 20, color: context.shades.watch),
        about: [
          if (state['since'] case final since?)
            said(state['by'] == null ? 'since' : 'sinceBy', when(since, state['by'])),
          ?inLanguage(strings, mapOf(state['note'])['text'], mapOf(state['note'])['text_ar']),
          said('still.${takes.name}'),
        ].join(' '),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            // The latest of the history gives the same reason.
            if (history.length <= 1)
              if (state['reason'] case final reason?) QuoteText('$reason'),
            if (history.length > 1) ...[
              Text(said('history'), style: context.type.titleSmall),
              for (final one in history)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    ProseText(
                      said('line', {
                        'act': nameOf(strings, one['act']),
                        'whom': named(
                          nameOf(strings, mapOf(one['decided_for'])['place'] ?? one['decided_for']),
                        ),
                      }),
                      style: context.type.bodyMedium,
                    ),
                    ProseText(
                      said(one['by'] == null ? 'when' : 'whenBy', when(one['at'], one['by'])),
                      style: small,
                    ),
                    if (one['reason'] case final reason?) QuoteText('$reason'),
                  ],
                ),
            ],
          ],
        ),
      ),
    );
  }
}
