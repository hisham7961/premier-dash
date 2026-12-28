/// What a version is about: what is still open with what is in the way first, the plan in a few words, what
/// is given up for it, its days, places and sums, and what the compliance center says of each place.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'frame.$key', args);

Signal _signalOfStep(Object? state) => switch (state) {
  'found' => Signal.positive,
  'partly' => Signal.info,
  'missing' => Signal.warning,
  _ => Signal.none,
};

class PlanFrame extends StatelessWidget {
  const PlanFrame(this.plan, {super.key, required this.desk});

  final Json plan;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) {
    final version = mapOf(plan['version']);
    final open = rowsOf(version['open']);
    final inTheWay = [...open.where((one) => one['is_in_the_way'] == true)];
    final rest = [...open.where((one) => one['is_in_the_way'] != true)];
    final steps = rowsOf(version['steps']);
    final law = mapOf(version['law']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (inTheWay.isNotEmpty)
          SectionCard(child: SaidLines(inTheWay, title: _t(context, 'inTheWay'), isInTheWay: true)),
        _about(context, version),
        if (desk.mayUseModels)
          _InWords(
            key: ValueKey('${plan['id']}/${version['version']}/${version['revision']}'),
            plan: (plan['id'] as num).toInt(),
            version: version['version'],
            desk: desk,
          ),
        if (rest.isNotEmpty) SectionCard(child: SaidLines(rest, title: _t(context, 'open'))),
        if (steps.isNotEmpty)
          RowsCard(
            title: _t(context, 'stepsTitle'),
            note: _t(context, 'stepsNote'),
            rows: [
              for (final one in steps)
                RowTile(
                  title: sentence(context, one['name']) ?? '',
                  chips: [
                    StateChip(_t(context, 'steps.${one['state']}'), _signalOfStep(one['state'])),
                  ],
                  lines: sentencesOf(Strings.of(context), one['said']),
                ),
            ],
          ),
        SectionCard(
          title: _t(context, 'law'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 6,
            children: [
              PageNote(_t(context, 'lawNote')),
              if (law.isEmpty) ProseText(_t(context, 'noPlaces')),
            ],
          ),
        ),
        for (final MapEntry(key: country, value: standing) in law.entries)
          LawCard(
            mapOf(standing),
            title: placeCalled(context, country),
            opens: (link) => desk.tap(context, link),
          ),
      ],
    );
  }

  Widget _about(BuildContext context, Json version) {
    final instead = mapOrNull(plan['instead_of']);
    final budget = version['budget'];
    final sums = sumsOf(budget);
    String? called(Object? all) =>
        listed(context, [for (final one in listOf(all)) sentence(context, one)]);

    return SectionCard(
      title: _t(context, 'title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (key, value, missing) in [
            ('summary', asSaid(version['summary']), 'notWritten'),
            ('because', asSaid(version['because']), null),
            ('tradeOff', asSaid(version['trade_off']), null),
            ('question', asSaid(mapOf(version['question'])['question']), null),
            ('days', lasts(context, version['starts_on'], version['ends_on']), 'noDays'),
            ('owner', personOf(version['owner']), 'nobody'),
            (
              'places',
              listed(context, [
                for (final code in listOf(version['countries'])) placeCalled(context, code),
              ]),
              null,
            ),
            ('offers', called(version['offers']), null),
            ('segments', called(version['segments']), null),
            ('budget', listed(context, sums), budget == null ? 'budgetWithheld' : 'noBudget'),
          ])
            if (value != null || missing != null)
              // A sentence somebody wrote stands beneath its name, and not squeezed beside it.
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 7),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    PageNote(_t(context, key)),
                    ProseText(value ?? _t(context, missing!)),
                    if (key == 'budget' && sums.length > 1) PageNote(_t(context, 'notAdded')),
                  ],
                ),
              ),
          if (instead != null) ...[
            const SizedBox(height: 7),
            PageNote(_t(context, 'insteadOf')),
            if (desk.tap(context, '/strategy/plans/${instead['id']}') case final open?)
              LinkLine(asSaid(instead['name']) ?? '', open)
            else
              ProseText(asSaid(instead['name']) ?? ''),
          ],
          if (mapOf(version['may'])['write'] == true) ...[
            const SizedBox(height: 7),
            PageNote(_t(context, 'writtenOnTheWeb')),
          ],
        ],
      ),
    );
  }
}

/// The plan put into words by a model. They are read here and kept nowhere.
class _InWords extends StatefulWidget {
  const _InWords({super.key, required this.plan, required this.version, required this.desk});

  final int plan;
  final Object? version;
  final PlansDesk desk;

  @override
  State<_InWords> createState() => _InWordsState();
}

class _InWordsState extends State<_InWords> {
  Json? _words;
  bool _asked = false;

  @override
  Widget build(BuildContext context) => SectionCard(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        if (_words case final words?) ...[
          Directionality(
            textDirection: words['language'] == 'ar' ? TextDirection.rtl : TextDirection.ltr,
            child: ProseText('${words['text']}'),
          ),
          PageNote(
            _t(context, 'wordsBy', {
              'at': isolated(moment(context, words['writtenAt']) ?? notKnown(context)),
            }),
          ),
        ] else if (_asked)
          ProseText(_t(context, 'noWords')),
        ActBar(
          firm: false,
          first: PageAct.taking(_t(context, 'words'), (_) async {
            final words = await widget.desk.repository.words(
              widget.plan,
              widget.version,
              Strings.of(context).locale.languageCode,
            );
            if (mounted) {
              setState(() {
                _asked = true;
                _words = words?['text'] == null ? null : words;
              });
            }

            return null;
          }),
        ),
      ],
    ),
  );
}
