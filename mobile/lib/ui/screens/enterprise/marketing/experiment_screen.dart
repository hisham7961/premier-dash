/// One experiment. Did it work, how far may that be believed, and what is to be done now? Before it is read its question and
/// its days lead; afterwards the answer does, as a word, the difference, and the span it lies in on both sides of nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../data/enterprise/advertising_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/strategy_links.dart';
import '../enterprise_page.dart';
import 'experiment_parts.dart';
import 'trial_drawings.dart';

class ExperimentScreen extends StatelessWidget {
  const ExperimentScreen(this.id, {super.key, required this.auth, required this.filters});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.experiment',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = AdvertisingRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$id'),
          rows: 8,
          panel: true,
          load: () => desk.experiment(id),
          builder: (context, one) => _Experiment(
            one,
            acts: (auth.user?.can('enterprise.improve') ?? false)
                ? ExperimentActs(Strings.of(context), desk)
                : null,
            opens: (link) => strategyLink(context, link, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

class _Experiment extends StatelessWidget {
  const _Experiment(this.one, {required this.acts, required this.opens});

  final Json one;
  final ExperimentActs? acts;
  final VoidCallback? Function(String link) opens;

  bool get _isRead => one['state'] == 'read';

  /// One group and nobody to hold it against: what it did is all there is to say, and stands in the lead.
  bool get _isAlone => !isCompared(one) && rowsOf(one['groups']).length == 1;
  Json get _its => mapOf(one['measured']);

  @override
  Widget build(BuildContext context) {
    final today = Formats.apiDate(DateTime.now());
    final link = mapOrNull(one['decision'])?['link'];
    Widget next(Cuts? grip) => NextOfTrial(
      one,
      today: today,
      acts: acts,
      link: link == null ? null : opens('$link'),
      grip: grip,
    );
    Widget lead(Cuts? grip) => _lead(context, today, grip);
    final isGripping = Gripping.isFor(context);

    final plan = _plan(context, today);

    return Sides([
      isGripping
          ? Gripping(above: lead, below: next)
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [lead(null), next(null)],
            ),
      if (_isRead && !_isAlone) Aside(_groups(context)),
      if (_isRead) Aside(_believed(context)),
      _isRead ? plan : Aside(plan),
    ]);
  }

  String _day(BuildContext context, Object? told) => told == null
      ? adSay(Strings.of(context), 'noDays')
      : isolated(formatsOf(context).date('$told'));

  String _number(BuildContext context, Object? told, {int places = 2}) =>
      isolated(formatsOf(context).decimal(Decimal.tryParse('$told'), places: places));

  Widget _lead(BuildContext context, String today, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => adSay(strings, key, args);
    final compared = isCompared(one);
    final scale = compared ? SpanScale([one]) : null;

    return Tile(
      title: isolated('${one['title']}'),
      about: t('states.${one['state']}'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(
              isolated('${one['question']}'),
              style: _isRead ? context.type.bodyLarge : FigureSize.head.words(context),
            ),
            if (!_isRead) ...[
              DaysOfTrial(one, today: today),
              if (grip != null) AboveGrip(grip),
            ] else ...[
              ProseText(t('verdicts.${one['verdict']}'), style: FigureSize.head.words(context)),
              if (compared) ...[
                Wrap(
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: Space.two,
                  children: [
                    differenceOf(context, one, size: FigureSize.lead),
                    Text(t('ofPeople')),
                  ],
                ),
                SpanLane(one, scale!, high: 30),
                SpanAxis(scale),
              ],
              AboveGrip(
                grip,
                child: compared
                    ? ProseText(
                        '${t('span')} ${t('fromToPoints', {'from': _number(context, _its['from']), 'to': _number(context, _its['to'])})}',
                      )
                    : _isAlone
                    ? Text(
                        '${isolated('${rowsOf(one['groups']).single['name']}')}: ${amidLine(_did(context, rowsOf(one['groups']).single))}',
                      )
                    : null,
              ),
            ],
          ],
        ),
      ),
    );
  }

  String _did(BuildContext context, Json group) => adSay(Strings.of(context), 'didOf', {
    'results': _number(context, group['results'], places: 0),
    'people': _number(context, group['people'], places: 0),
  });

  /// What each of the two did, of a hundred of its people, and what that comes to beyond the others.
  Widget _groups(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => adSay(strings, key, args);
    final groups = rowsOf(one['groups']);
    final isDrawn = groups.every((group) => _its['rate_${group['key']}'] != null);

    return Tile(
      title: t(groups.length > 1 ? 'groups' : 'group'),
      about: isDrawn ? t('ofAHundred') : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (isDrawn)
            InHue(
              (hues) => hues.teal,
              child: Bars([
                for (final group in groups)
                  Bar(
                    isolated('${group['name']}'),
                    Decimal.tryParse('${_its['rate_${group['key']}']}'),
                    about: _did(context, group),
                  ),
              ]),
            )
          else
            for (final group in groups)
              EntryRow(
                name: isolated('${group['name']}'),
                about: [
                  _did(context, group),
                  // Where not every group has a share, the one that has it says it in its row.
                  if (_its['rate_${group['key']}'] case final rate?)
                    '${t('ofAHundred')}: ${_number(context, rate)}',
                ].join('\n'),
              ),
          if (isCompared(one))
            Pairs([
              (
                t('lift'),
                _its['lift'] == null
                    ? t('noLift')
                    : t('ofAHundredMore', {'by': _number(context, _its['lift'], places: 1)}),
              ),
              (t('extra'), _number(context, _its['extra'], places: 1)),
            ]),
        ],
      ),
    );
  }

  /// A plan written late, or without a share, may have been a draw: then it is not said that nobody was left out by chance.
  Widget _believed(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => adSay(strings, key, args);

    return Tile(
      title: t('believed'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(
            [
              t(switch (_its['why_observed']) {
                'written_late' => 'writtenLate',
                'no_share' => 'noShare',
                _ => 'resultMeans.${one['result']}',
              }),
              if (_its['draw_held'] == false && _its['why_observed'] != 'written_late')
                t('drawDidNotHold'),
              if (hasEndedEarly(one))
                t('endedEarly', {
                  'last': _day(context, one['ends_on']),
                  'planned': _day(context, one['planned_until']),
                }),
            ].join(' '),
          ),
          Pairs([
            for (final key in const ['limits', 'conclusion'])
              if (one[key] != null) (t(key), isolated('${one[key]}')),
          ]),
        ],
      ),
    );
  }

  /// What was thought before anybody looked. Its days stand in the lead until it is read.
  Widget _plan(BuildContext context, String today) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => adSay(strings, key, args);
    final isNext = awaitsOf(one, today)?.act == 'change';
    final change = one['state'] == 'drafted' && !isNext ? acts?.named(one, 'change') : null;

    return Tile(
      title: t('plan'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            for (final key in const ['changed', 'expected'])
              if (one[key] != null) (t(key), isolated('${one[key]}')),
            (t('measure'), t('measures.${one['measure']}')),
            (t('control'), t('controls.${one['control']}')),
            if (one['left_out_percent'] != null)
              (t('leftOutPercent'), _number(context, one['left_out_percent'], places: 0)),
            if (one['control_how'] != null) (t('controlHow'), isolated('${one['control_how']}')),
            if (one['place'] != null) (t('place'), isolated('${one['place']}')),
            if (_isRead) ...[
              (t('firstDay'), _day(context, one['starts_on'])),
              (t('lastDay'), _day(context, one['ends_on'])),
            ],
            if (one['planned_until'] != null &&
                one['planned_until'] != one['ends_on'] &&
                (_isRead || one['ends_on'] != null))
              (t('plannedUntil'), _day(context, one['planned_until'])),
          ]),
          Text(
            [
              t('writtenBy', {'name': isolated('${one['written_by'] ?? t('somebody')}')}),
              if (one['read_at'] != null)
                t('readBy', {
                  'name': isolated('${one['read_by'] ?? t('somebody')}'),
                  'day': _day(context, one['read_at']),
                }),
            ].join(strings.isArabic ? '، ' : ', '),
            style: context.type.bodySmall,
          ),
          if (change != null) ActBar(others: [change]),
        ],
      ),
    );
  }
}
