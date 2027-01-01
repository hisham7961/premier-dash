/// Money that seems to be missing: what was expected and what is there, what makes it right, who follows it, and what
/// may be done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/improvements_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart' show placeOf;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide placeOf;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import '../keep/keep_parts.dart' show saidIn;
import '../links/match_parts.dart' show saidBy;
import '../stretches.dart';
import '../views/figures.dart' show ViewFigure;
import 'assure_parts.dart';

class LeakScreen extends StatelessWidget {
  const LeakScreen(this.leak, {super.key, required this.auth, required this.filters});

  final int leak;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.leak',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final repository = ImprovementsRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$leak'),
          rows: 6,
          panel: true,
          load: () => repository.leak(leak),
          builder: (context, told) => _Leak(
            told,
            repository: repository,
            opens: (link) => legalLink(context, link, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

class _Leak extends StatelessWidget {
  const _Leak(this.one, {required this.repository, required this.opens});

  final Json one;
  final ImprovementsRepository repository;
  final VoidCallback? Function(String? link) opens;

  bool _may(String act) => listOf(one['may']).contains(act);

  @override
  Widget build(BuildContext context) => Sides.led([
    Gripping.isFor(context)
        ? Gripping(above: (grip) => _lead(context, grip), below: (grip) => _next(context, grip))
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_lead(context, null), _next(context, null)],
          ),
    _seen(context),
  ]);

  /// What is missing, over what was expected: the part that is there, and the part that is not.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final state = one['state'];
    final isSuspected = state == 'open' && one['reason'] == 'suspected';
    final standing = state == 'open' || state == 'explained'
        ? t('reasons.${one['reason']}')
        : t('leakStates.$state');
    double? place(String key) => one[key] == null ? null : placeOf(Metric.from(one[key]));
    final expected = place('expected');
    final observed = place('observed');
    final suspected = place('suspected');
    final recovered = place('recovered');
    double of(double part, double all) => (part / all).clamp(0.0, 1.0);

    return Tile(
      title: saidBy(strings, one['title']) ?? '',
      about: t('places.${one['place']}'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(t('exposure'), style: context.type.bodySmall),
                Figure(Metric.from(one['exposure']), size: FigureSize.lead),
              ],
            ),
            if (expected != null && expected > 0 && observed != null)
              Stretches([
                if (observed > 0)
                  (
                    from: 0,
                    to: of(observed, expected),
                    look: StretchLook.whole,
                    hue: (hues) => hues.azure,
                  ),
                if (observed < expected)
                  (
                    from: of(observed, expected),
                    to: 1,
                    look: StretchLook.hatched,
                    hue: (hues) => state == 'open' ? hues.coral : hues.aqua,
                  ),
              ], high: 44),
            Pairs([
              for (final key in const ['observed', 'expected'])
                if (one[key] != null) (t(key), Figure(Metric.from(one[key]))),
            ]),
            if (suspected != null && suspected > 0 && recovered != null && recovered > 0)
              Stretches([
                (
                  from: 0,
                  to: of(recovered, suspected),
                  look: StretchLook.whole,
                  hue: (hues) => hues.teal,
                ),
              ], high: 8),
            if (one['suspected'] != null || one['recovered'] != null)
              Pairs([
                for (final key in const ['recovered', 'suspected'])
                  if (one[key] != null) (t(key), Figure(Metric.from(one[key]))),
              ]),
            AboveGrip(
              grip,
              child: ProseText(
                isSuspected ? t('leakSays') : standing,
                style: context.type.bodyMedium,
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// Who has it in hand, or that nobody does.
  Widget _next(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final followed = mapOrNull(one['followed']);
    final state = one['state'];
    final waits = opens('${one['waits']}');
    final isLater =
        state == 'explained' && const ['grace', 'timing', 'trial'].contains(one['reason']);
    final says = switch (state) {
      _ when one['waits'] != null => t('acceptWaits'),
      'accepted' => t('letGoBy', {
        'name': isolated('${one['accepted_by'] ?? t('somebody')}'),
        'why': isolated('${one['why'] ?? ''}'),
      }),
      'settled' =>
        one['closed_at'] == null
            ? t('leakStates.settled')
            : t('settledOn', {'day': dayIn(strings, one['closed_at']) ?? ''}),
      _ when followed != null => t('followedBy'),
      _ when isLater && one['due_on'] != null => t('waitUntil', {
        'day': dayIn(strings, one['due_on']) ?? '',
      }),
      'explained' => t('nothingToDo'),
      _ => t('nobodyFollows'),
    };
    final isOurs = one['waits'] == null && _may('follow');

    return Tile(
      rank: isOurs ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(t(state == 'settled' || state == 'accepted' ? 'outcome' : 'now')),
            ),
            ProseText(says, style: FigureSize.head.words(context)),
            // Where something else leads the piece, the row still says whose it is.
            if (followed != null && says != t('followedBy'))
              Text(t('followedBy'), style: context.type.bodySmall),
            if (followed != null && followed['link'] == null) ProseText(t('followedHidden')),
            if (followed != null && followed['link'] != null)
              EntryRow(
                name: saidBy(strings, followed['title']) ?? '',
                about: t('stages.${followed['stage']}'),
                goesOn: true,
                onTap: opens('${followed['link']}'),
              ),
            if (waits != null) WordLink.on(t('openRequest'), onPressed: waits),
            if (_may('follow') || _may('accept'))
              ActBar(
                first: _may('follow') ? _follow(t) : null,
                others: [if (_may('accept')) _letGo(strings, t)],
              ),
          ],
        ),
      ),
    );
  }

  /// Where it was seen and what it rests on, which is one question.
  Widget _seen(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final about = mapOf(one['about']);

    return Tile(
      title: t('evidence'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            for (final its in rowsOf(one['evidence']))
              (
                saidBy(strings, its['label']) ?? '',
                mapOf(its['value'])['state'] == null
                    ? saidBy(strings, its['value']) ?? ''
                    : ViewFigure(Metric.from(its['value'])),
              ),
            if (about['source'] != null) (t('source'), '${about['source']}'),
            if (about['period'] != null) (t('period'), _period(context, '${about['period']}')),
            if (dayIn(strings, one['on_day']) case final day?) (t('theDay'), day),
            if (dayIn(strings, one['due_on']) case final day?) (t('dueOn'), day),
          ]),
          ProseText(t('nothingOwed'), style: context.type.bodySmall),
        ],
      ),
    );
  }

  /// A month by its name, as every other page says it.
  static String _period(BuildContext context, String period) =>
      RegExp(r'^\d{4}-\d{2}$').hasMatch(period)
      ? formatsOf(context).bucket('$period-01', 'month')
      : period;

  PageAct _follow(String Function(String, [Map<String, Object?>?]) t) => askAct(
    t('followDo'),
    body: t('followSays'),
    about: one['id'],
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => repository.follow('leak', idOf(one['id'])),
    done: t('saved'),
  );

  PageAct _letGo(Strings strings, String Function(String, [Map<String, Object?>?]) t) => askAct(
    t('acceptDo'),
    record: saidBy(strings, one['title']),
    body: t('acceptMeans'),
    danger: true,
    about: one['id'],
    asks: () async =>
        (_) => [noteAsk('why', t('why'))],
    send: (answers) => repository.letGo(one, saidIn(answers)),
    done: t('asked_let_go'),
  );
}
