/// Puts something to rest and says first what that does: what would stand still, what goes on, what cannot be
/// called back, and what is held in money for it. Each warning is confirmed, a reason is given, and the
/// password is asked for. What comes back was asked for, and is not at rest yet.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/gov_repository.dart';
import '../../../../data/workforce/workforce_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show settledOn;
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show amountSaid, sizeOf;

String _rest(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.parts.rest.$key', args);

/// [scope] is `run`, `employee`, `department`, `budget`, `office` or, at the desk of the center, `everything`;
/// [kind] is `pause` or `stop`; [name] is what it is called in the question. With [choices] one of several is
/// chosen first, and [target] names it where the page is about it already.
Future<void> putToRest(
  BuildContext page,
  WorkforceDesk desk, {
  required String scope,
  required String kind,
  required String name,
  int? target,
  List<(int, String)>? choices,
}) async {
  final strings = Strings.of(page);
  final gov = GovRepository(desk);
  var (id, called) = (target, name);
  if (choices != null) {
    id = await showChoiceSheet<int>(
      page,
      title: _rest(strings, 'choose'),
      value: null,
      choices: [for (final (id, words) in choices) (id, words, null)],
    );
    if (id == null) return;
    called = choices.firstWhere((one) => one.$1 == id).$2;
  }

  final foreseen = await gov.foreseen(scope, kind, id);
  if (!page.mounted) return;
  final may = foreseen['may'] != false;
  final warnings = may ? rowsOf(foreseen['warnings']) : const <Json>[];
  final hold = await showSheet<Json>(
    page,
    may
        ? FormSheet(
            title: _rest(strings, 'title.$kind', {'name': isolated(called)}),
            body: _rest(strings, 'body.$kind'),
            action: _rest(strings, kind),
            danger: true,
            head: [Foreseen(foreseen, isOverOffices: scope == 'everything')],
            asks: (_) => [
              for (final (index, one) in warnings.indexed)
                FormAsk.yes(
                  'warning_$index',
                  inLanguage(strings, one['name'], one['name_ar']) ?? '',
                  hint: _rest(strings, 'confirm'),
                  required: true,
                ),
              FormAsk.words(
                'why',
                strings('workforce.parts.stop.reason'),
                hint: strings('workforce.parts.stop.reasonHint'),
                required: true,
                lines: 3,
              ),
            ],
            send: (answers) => gov.rest({
              'scope': scope,
              'kind': kind,
              'target': ?id,
              'why': '${answers['why']}'.trim(),
              'confirmed': [for (final one in warnings) '${one['key']}'],
            }),
          )
        : ActSheet(
            title: _rest(strings, 'title.$kind', {'name': isolated(called)}),
            action: _rest(strings, kind),
            onDone: null,
            busy: false,
            danger: true,
            refusals: [
              for (final one in rowsOf(foreseen['problems']))
                inLanguage(strings, one['en'], one['ar']) ?? '',
            ],
          ),
  );
  if (hold == null || !page.mounted) return;
  await settledOn(
    page,
    strings('workforce.gov.emergency.${hold['state'] == 'rests' ? 'atRest' : 'askedFor'}'),
  );
}

/// What putting it to rest does, before anybody does it.
class Foreseen extends StatelessWidget {
  const Foreseen(this.foreseen, {super.key, this.isOverOffices = false});

  final Json foreseen;
  final bool isOverOffices;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final work = mapOf(foreseen['work']);
    final held = mapOf(foreseen['in_flight']);
    final counted = [
      for (final key in ['running', 'waiting', 'employees', if (isOverOffices) 'offices'])
        if (work[key] case final int many when many > 0)
          strings.plural('workforce.parts.rest.$key', many, {'n': countOf(context, many)}),
    ];
    List<String> named(Object? many) => [
      for (final one in rowsOf(many)) inLanguage(strings, one['name'], one['name_ar']) ?? '',
    ];
    final cannot = [
      ...named(foreseen['cannot']),
      if (sizeOf(held['amount']) > 0)
        _rest(strings, 'inFlight', {
          'amount': amountSaid(context, held['amount'], held['currency']),
        }),
    ];
    final goesOn = named(foreseen['goes_on']);
    Widget group(String title, List<String> lines, IconData sign, HueStep hue) => Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        Icon(sign, size: 20, color: hue.ink),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              Semantics(
                header: true,
                child: Text(_rest(strings, title), style: context.type.titleSmall),
              ),
              for (final line in lines)
                ProseText(
                  line,
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
            ],
          ),
        ),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        // What stops is read before anything else in the window, in the hue of what rests on the page behind it.
        Tile(
          block: (hues) => hues.amber,
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Headline(_rest(strings, 'would')),
                for (final line in counted.isEmpty ? [_rest(strings, 'nothing')] : counted)
                  Text(line, style: FigureSize.head.words(context)),
              ],
            ),
          ),
        ),
        if (cannot.isNotEmpty) group('cannot', cannot, Signs.warning, context.hues.coral),
        if (goesOn.isNotEmpty) group('goesOn', goesOn, Signs.check, context.hues.teal),
      ],
    );
  }
}
