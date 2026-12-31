/// Who opens one legal entity's records, and letting somebody in by name.
///
/// Most people reach an entity through a company they hold, and that is changed where companies are
/// given out. What is given here is the exception: this entity and no other, for a purpose, and for
/// somebody from outside the business until a day.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart' show isAReason;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart' show SignInField;
import 'company_overview.dart' show EndsDrawn;
import 'paper_pieces.dart';

class EntityAccessScreen extends StatelessWidget {
  const EntityAccessScreen({super.key, required this.auth, required this.id});

  final AuthController auth;
  final int id;

  /// Whoever may let somebody in may see who is.
  static bool isFor(AuthController auth) => auth.opensPage('legal.entity-access');

  LegalRepository get _legal => LegalRepository(auth.api);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.access.link'),
      load: () async {
        final answer = await _legal.entityAccess(id);

        return {...mapOf(answer['data']), 'meta': mapOf(answer['meta'])};
      },
      // Everything it needs to be written in arrives with it.
      words: () async => const {},
      open: (id) => EntityAccessScreen(auth: auth, id: id),
      notFound: (title: strings('legal.access.notHere'), body: strings('legal.access.notHereBody')),
      next: (context, access, _) => rowsOf(mapOf(access['meta'])['kinds']).isEmpty
          ? null
          : RecordAct.asking(
              strings('legal.access.give'),
              () => _giveSheet(context, mapOf(access['meta'])),
              primary: true,
            ),
      regions: (context, access, _) => _parts(context, access),
    );
  }

  List<Widget> _parts(BuildContext context, Json access) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.access.$key', args);

    final grants = rowsOf(access['grants']);
    // One that begins on a later day has not ended: it stands with the others, and says so.
    final standing = [
      for (final grant in grants)
        if (grant['stands'] == true || grant['ended'] == null) grant,
    ]..sort((one, other) => _lastDay(one).compareTo(_lastDay(other)));
    final over = [
      for (final grant in grants)
        if (grant['stands'] != true && grant['ended'] != null) grant,
    ];
    // Whoever leaves first stands whole in the piece that says so, and in no row besides.
    final first = standing.where((grant) => grant['expires_at'] != null).firstOrNull;
    // Most were let in with nothing said of them, and that is said once over their names.
    final bare = [
      for (final grant in standing)
        if (standing.length > _few && grant['purpose'] == null && grant['expires_at'] == null)
          grant,
    ];
    final known = [
      for (final grant in standing)
        if (grant != first && !bare.contains(grant)) grant,
    ];

    Widget lead([Cuts? grip]) => _Reach(access, standing: standing, grip: grip);
    Widget next([Cuts? grip]) => _LeaveNext(
      first,
      isAnybody: standing.isNotEmpty,
      says: _name,
      terms: (context, grant) => _terms(context, strings, access, grant),
      grip: grip,
    );

    return [
      if (Gripping.isFor(context)) Gripping(above: lead, below: next) else ...[lead(), next()],
      if (known.isNotEmpty)
        RowPanel(
          title: t('byName'),
          children: [
            for (final grant in known)
              _letIn(context, strings, access, grant, isOpen: standing.length <= _few),
          ],
        ),
      if (bare.isNotEmpty)
        RowPanel(
          title: t('noTerms'),
          about: t('noTermsBody'),
          children: [
            ShortList([for (final grant in bare) _letIn(context, strings, access, grant)]),
          ],
        ),
      RowPanel(
        title: t('others'),
        about: t('othersBody'),
        foot: switch ((access['companies_not_named'] as num?)?.toInt() ?? 0) {
          0 => null,
          final n => ProseText(
            strings.plural('legal.access.notNamed', n),
            style: context.type.bodySmall,
          ),
        },
        children: [
          for (final (through, people) in _ways(strings, access))
            if (people.isEmpty)
              EntryRow(name: isolated(through), figureText: t('nobody'))
            else
              FoldRow(
                name: isolated(through),
                figureText: formatsOf(context).count(people.length),
                isOpen: people.length <= _few,
                // A line each: run together, names in the other alphabet break over two of them.
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    for (final person in people)
                      NameText(_name(strings, person), style: context.type.bodyMedium),
                  ],
                ),
              ),
        ],
      ),
      if (over.isNotEmpty)
        RowPanel(
          children: [
            FoldRow(
              name: strings.plural('legal.access.endedCount', over.length),
              within: (context) =>
                  TimeLine([for (final grant in over) _ended(context, strings, access, grant)]),
            ),
          ],
        ),
    ];
  }

  /// As many as are read without a press.
  static const _few = 3;

  /// Whoever has no last day comes after everybody who has one.
  static String _lastDay(Json grant) => '${grant['expires_at'] ?? '9999'}';

  static String _name(Strings strings, Json person) => person['you'] == true
      ? strings('legal.access.you', {'name': named(person['name'])})
      : '${person['name']}';

  /// The owners, and whoever holds a company of this entity: nothing here changes those.
  static List<(String, List<Json>)> _ways(Strings strings, Json access) => [
    (strings('legal.access.owners'), rowsOf(access['owners'])),
    for (final way in rowsOf(access['companies']))
      ('${mapOf(way['company'])['name']}', rowsOf(way['people'])),
  ];

  static String _kind(Strings strings, Json access, Json grant) =>
      labelOf(strings, mapOf(mapOf(access['meta'])['words'])['${grant['kind']}'], '');

  /// What somebody wrote that it is for, or that nobody wrote it down.
  static String _purpose(Strings strings, Json grant) => grant['purpose'] == null
      ? '${strings('legal.access.purpose')}: ${strings('legal.access.notRecorded')}'
      : isolated('${grant['purpose']}');

  /// Somebody let in by name: who they are, what for, and until when. Under it, what ends that.
  Widget _letIn(
    BuildContext context,
    Strings strings,
    Json access,
    Json grant, {
    bool isOpen = false,
  }) {
    String t(String key) => strings('legal.access.$key');
    final person = mapOf(grant['person']);
    final until = grant['expires_at'];
    final (isBegun, isShut) = (grant['stands'] == true, person['opens_the_centre'] != true);

    return FoldRow(
      name: isolated(_name(strings, person)),
      about: grant['purpose'] == null ? null : isolated('${grant['purpose']}'),
      beneath: until == null
          ? null
          : Text(
              '${t('lastDay')}: ${isolated(formatsOf(context).date('$until'))}',
              style: context.type.bodySmall?.copyWith(color: context.shades.text),
            ),
      state: isBegun && !isShut ? null : NewsMark(t('opensNothing'), news: News.watch),
      isOpen: isOpen,
      within: (context) => _terms(context, strings, access, grant),
    );
  }

  /// Which kind of leave it is, what it does not open yet, and the act that ends it.
  Widget _terms(BuildContext context, Strings strings, Json access, Json grant) {
    String t(String key) => strings('legal.access.$key');
    final isBegun = grant['stands'] == true;
    final isShut = mapOf(grant['person'])['opens_the_centre'] != true;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (!isBegun || isShut)
          ProseText(t(isBegun ? 'noPages' : 'notBegun'), style: context.type.bodyMedium),
        ProseText(
          [
            _kind(strings, access, grant),
            if (grant['purpose'] == null) _purpose(strings, grant),
            if (grant['expires_at'] == null) t('noEnd'),
          ].join('\n'),
          style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
        ),
        ActRow([
          RecordAct.asking(t('takeBack'), () => _takeBackSheet(context, access, grant)),
        ], done: (_) => RecordPage.of(context).again()),
      ],
    );
  }

  /// One that is over: when and by whom, what it had been for, and why it ended.
  Happening _ended(BuildContext context, Strings strings, Json access, Json grant) {
    final ended = mapOf(grant['ended']);
    final at = isolated(formatsOf(context).dateTime('${ended['at'] ?? ''}'));

    return Happening(
      ended['ran_out'] == true
          ? strings('legal.access.ranOut', {'at': at})
          : strings('legal.access.endedBy', {'by': named(ended['by']), 'at': at}),
      isolated(_name(strings, mapOf(grant['person']))),
      about: [
        _kind(strings, access, grant),
        _purpose(strings, grant),
        if (ended['reason'] case final why?) isolated('$why'),
      ].join('\n'),
    );
  }

  Widget _giveSheet(BuildContext page, Json meta) {
    final strings = Strings.of(page);
    String t(String key, [Json? args]) => strings('legal.access.$key', args);

    final kinds = [for (final kind in rowsOf(meta['kinds'])) '${kind['key']}'];
    final latest = '${meta['latest_end_for_an_advisor'] ?? ''}';
    final today = Formats.toBusiness(DateTime.now());

    return FormSheet(
      title: t('give'),
      body: t('giveBody'),
      action: t('giveAct'),
      held: {if (kinds.length == 1) 'kind': kinds.single},
      head: [
        if (kinds.length == 1)
          ProseText(t('kinds.${kinds.single}'), style: Theme.of(page).textTheme.bodyMedium),
      ],
      asks: (answers) {
        final outside = answers['kind'] == 'advisor';

        return [
          FormAsk.own(
            'sign_in_name',
            t('signIn'),
            (value, onChanged, error) =>
                SignInField(value: value, onChanged: onChanged, error: error),
            required: true,
          ),
          if (kinds.length > 1)
            FormAsk.choice('kind', t('kind'), [
              for (final kind in kinds)
                (kind, labelOf(strings, mapOf(meta['words'])[kind], kind), t('kinds.$kind')),
            ], required: true),
          FormAsk.words('purpose', t('purpose'), hint: t('purposeHint'), lines: 2, required: true),
          FormAsk.day(
            'until',
            t('lastDay'),
            hint: outside ? t('atMost', {'on': isolated(formatsOf(page).date(latest))}) : null,
            required: outside,
            from: DateTime.utc(today.year, today.month, today.day),
            to: outside ? DateTime.tryParse('${latest}T00:00:00Z') : null,
          ),
        ];
      },
      // A day that was fine for somebody who works here can be too far off for an adviser.
      settle: (name, answers) {
        final until = answers['until'] as String?;
        if (name == 'kind' &&
            answers['kind'] == 'advisor' &&
            until != null &&
            until.compareTo(latest) > 0) {
          answers['until'] = null;
        }
      },
      wrong: (name, answers) =>
          name == 'purpose' && !isAReason(answers['purpose'] as String?) ? t('purposeHint') : null,
      send: (answers) async {
        final given = mapOf(
          (await _legal.giveEntityAccess(
            id,
            signInName: '${answers['sign_in_name']}'.trim(),
            kind: '${answers['kind']}',
            purpose: '${answers['purpose']}'.trim(),
            until: answers['until'] as String?,
          ))['data'],
        );
        final person = mapOf(given['person']);
        if (page.mounted) {
          sayDone(
            page,
            t(person['opens_the_centre'] == true ? 'given' : 'givenAndShut', {
              'name': named(person['name']),
            }),
          );
        }

        return true;
      },
    );
  }

  /// Taking a grant back ends that grant. Whoever holds a company of the entity goes on reaching
  /// it, and is not said to lose what they keep.
  Widget _takeBackSheet(BuildContext page, Json access, Json grant) {
    final strings = Strings.of(page);
    String t(String key, [Json? args]) => strings('legal.access.$key', args);

    final person = mapOf(grant['person']);
    final through = [
      for (final (way, people) in _ways(strings, access))
        if (people.any((one) => one['id'] == person['id'])) named(way),
    ];
    final name = named(person['name']);

    return FormSheet(
      title: t('takeBack'),
      body: through.isNotEmpty
          ? t('takeBackStill', {'name': name, 'through': formatsOf(page).list(through)})
          : t(
              ((access['companies_not_named'] as num?) ?? 0) > 0
                  ? 'takeBackUnless'
                  : 'takeBackBody',
              {'name': name},
            ),
      action: t('takeBack'),
      danger: true,
      asks: (_) => [FormAsk.words('reason', t('why'), lines: 2, required: true)],
      send: (answers) async {
        await _legal.endEntityAccess(id, idOf(grant['id']), reason: '${answers['reason']}'.trim());
        if (page.mounted) sayDone(page, t('taken'));

        return true;
      },
    );
  }
}

/// How many people reach the records, a dot for each by the way they came in, and how many of them have no page to open.
class _Reach extends StatelessWidget {
  const _Reach(this.access, {required this.standing, this.grip});

  final Json access;
  final List<Json> standing;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final seen = <Object?>{};
    var shut = 0;
    // Whoever comes in two ways is one person, and is counted by the one that nothing here takes away.
    int among(Iterable<Json> people) {
      var fresh = 0;
      for (final person in people) {
        if (!seen.add(person['id'])) continue;
        fresh++;
        if (person['opens_the_centre'] != true) shut++;
      }

      return fresh;
    }

    Iterable<Json> letIn(bool isOutside) => [
      for (final grant in standing)
        if ((grant['kind'] == 'advisor') == isOutside) mapOf(grant['person']),
    ];

    final ways = <(String, int, HueStep Function(Spectrum))>[
      for (final (name, people, hue) in <(String, Iterable<Json>, HueStep Function(Spectrum))>[
        ('owners', rowsOf(access['owners']), (hues) => hues.violet),
        (
          'byCompany',
          [for (final way in rowsOf(access['companies'])) ...rowsOf(way['people'])],
          (hues) => hues.orchid,
        ),
        ('byName', letIn(false), (hues) => hues.teal),
        ('advisers', letIn(true), (hues) => hues.sky),
      ])
        if (among(people) case final n when n > 0) (strings('legal.access.$name'), n, hue),
    ];
    final all = ways.fold(0, (sum, one) => sum + one.$2);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(
              strings('legal.access.title', {'entity': named(nameOf(strings, access['entity']))}),
            ),
            Row(
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              spacing: Space.two,
              children: [
                Digits(Decimal.tryParse('$all'), style: FigureSize.hero.style(context)),
                Flexible(
                  child: Text(
                    strings.plural('legal.access.reach', all),
                    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                  ),
                ),
              ],
            ),
            CountDots(
              ways,
              says: formats.list([for (final (name, n, _) in ways) '$name ${formats.count(n)}']),
            ),
            AboveGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  for (final (name, n, hue) in ways)
                    Row(
                      spacing: Space.two,
                      children: [
                        HueMark(hue),
                        Expanded(child: Text(name, style: context.type.bodySmall)),
                        Text(formats.count(n), style: context.type.bodySmall),
                      ],
                    ),
                  if (shut > 0)
                    Padding(
                      padding: const EdgeInsets.only(top: Space.one),
                      child: ProseText(
                        strings.plural('legal.access.shut', shut),
                        style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                      ),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Whose leave ends first, how far that is and what it was given for, with the act that ends it sooner; or that nobody's ends on a day.
class _LeaveNext extends StatelessWidget {
  const _LeaveNext(
    this.first, {
    required this.isAnybody,
    required this.says,
    required this.terms,
    this.grip,
  });

  /// The leave with the nearest last day, where any has one.
  final Json? first;

  /// Whether anybody at all was let in by name.
  final bool isAnybody;
  final String Function(Strings strings, Json person) says;
  final Widget Function(BuildContext context, Json grant) terms;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.access.$key');

    return Tile(
      block: first == null ? null : (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(t(isAnybody ? 'leaveNext' : 'byName'))),
            if (first case final grant?) ...[
              if (DateTime.tryParse('${grant['expires_at']}') case final day?)
                Text(
                  EndsDrawn.far(strings, day.difference(DateTime.now()).inDays),
                  style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.five),
                ),
              NameText(
                says(strings, mapOf(grant['person'])),
                style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.three),
              ),
              if (grant['purpose'] case final why?)
                NameText(isolated('$why'), style: context.type.bodyMedium),
              Text(
                '${t('lastDay')}: ${isolated(formatsOf(context).date('${grant['expires_at']}'))}',
                style: context.type.bodyMedium,
              ),
              terms(context, grant),
            ] else
              ProseText(
                t(isAnybody ? 'nobodyLeaves' : 'nobodyByName'),
                style: context.type.bodyMedium,
              ),
          ],
        ),
      ),
    );
  }
}
