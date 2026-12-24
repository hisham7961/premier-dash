/// What presses in the control tower of each company, on a dashboard that is about something else. It says
/// and it opens; whatever has to be done is done in the center.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/office_repository.dart';
import '../../../../data/strategy/strategy_desk.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show LinkLine;
import '../parts/said.dart';
import '../strategy_links.dart';
import 'office_parts.dart';

class TowerInShort extends StatelessWidget {
  const TowerInShort({
    super.key,
    required this.companies,
    required this.auth,
    required this.filters,
    this.beside,
  });

  /// The companies the dashboard is about, as the server held them against this reader.
  final List<int> companies;
  final AuthController auth;
  final FiltersController filters;

  /// The answer of the dashboard it is a part of. It is asked again when another one is here.
  final Object? beside;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey(companies.join(',')),
    beside: beside,
    load: () => pressingAt(StrategyDesk.ofTheCenter(auth.api), companies),
    builder: _drawn,
  );

  Widget _drawn(BuildContext context, Json answer) {
    final small = Theme.of(context).textTheme.bodySmall;
    final told = rowsOf(answer['companies']);
    final more = howMany(answer['more']);
    final leftOut = howMany(answer['left_out']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        if (told.isEmpty) ProseText(say(context, 'widget.none'), style: small),
        for (final one in told) ..._company(context, one, small),
        if (more > 0) ProseText(sayMany(context, 'widget.moreCompanies', more), style: small),
        if (leftOut > 0) ProseText(sayMany(context, 'widget.leftOut', leftOut), style: small),
      ],
    );
  }

  List<Widget> _company(BuildContext context, Json one, TextStyle? small) {
    final name = isolated(nameOf(Strings.of(context), one['company']) ?? '');
    final cards = rowsOf(one['cards']);
    final unknown = howMany(one['not_known']);
    final rest = howMany(one['count']) - cards.length;

    return [
      if (_tap(context, one['link']) case final open?)
        LinkLine(name, open)
      else
        ProseText(name, style: Theme.of(context).textTheme.titleSmall),
      if (one['state'] == 'failed')
        ProseText(say(context, 'widget.failed'), style: small)
      else if (cards.isEmpty)
        // What is not known is said beside it: only then is it calm.
        ProseText(
          unknown > 0
              ? sayMany(context, 'widget.calmButUnknown', unknown)
              : say(context, 'widget.calm'),
          style: small,
        ),
      for (final card in cards)
        if (_tap(context, card['link']) case final open?)
          LinkLine(
            sentence(context, card['title']) ?? '',
            open,
            below: SaidLines(card['said'], isQuiet: true),
          )
        else ...[
          ProseText(sentence(context, card['title']) ?? ''),
          SaidLines(card['said'], isQuiet: true),
        ],
      if (rest > 0) ProseText(sayMany(context, 'widget.more', rest), style: small),
    ];
  }

  VoidCallback? _tap(BuildContext context, Object? link) =>
      strategyLink(context, link as String?, auth: auth, filters: filters);
}
