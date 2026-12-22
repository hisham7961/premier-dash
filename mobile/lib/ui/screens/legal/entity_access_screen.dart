/// Who opens one legal entity's records, and letting somebody in by name.
///
/// Most people reach an entity through a company they hold, and that is changed where companies are
/// given out. What is given here is the exception: this entity and no other, for a purpose, and for
/// somebody from outside the business until a day.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart' show isAReason;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart';
import 'paper_pieces.dart';

class EntityAccessScreen extends StatelessWidget {
  const EntityAccessScreen({super.key, required this.auth, required this.id});

  final AuthController auth;
  final int id;

  /// Whoever may let somebody in may see who is.
  static bool isFor(AuthController auth) => const [
    'legal.manage_entities',
    'legal.manage_advisors',
  ].any((permission) => auth.user?.can(permission) ?? false);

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
    final theme = Theme.of(context);
    String t(String key, [Json? args]) => strings('legal.access.$key', args);

    final grants = rowsOf(access['grants']);
    final standing = [
      for (final grant in grants)
        if (grant['stands'] == true) grant,
    ];
    final over = [
      for (final grant in grants)
        if (grant['stands'] != true) grant,
    ];
    final notNamed = (access['companies_not_named'] as num?)?.toInt() ?? 0;

    return [
      RecordHead(
        title: t('title', {'entity': named(nameOf(strings, access['entity']))}),
        lines: [t('subtitle')],
      ),
      Panel(
        title: t('byName'),
        note: standing.isEmpty ? t('nobodyByName') : null,
        rows: [for (final grant in standing) _letIn(context, strings, access, grant)],
      ),
      Panel(
        title: t('others'),
        note: t('othersBody'),
        rows: [
          for (final (through, people) in _ways(strings, access))
            PanelRow(
              children: [
                Text(isolated(through), style: theme.textTheme.labelLarge),
                // A line each: run together, names in the other alphabet break over two of them.
                if (people.isEmpty) ProseText(t('nobody'), style: theme.textTheme.bodyMedium),
                for (final person in people)
                  ProseText(named(_name(strings, person)), style: theme.textTheme.bodyMedium),
              ],
            ),
        ],
        foot: notNamed == 0
            ? null
            : ProseText(
                strings.plural('legal.access.notNamed', notNamed),
                style: theme.textTheme.bodySmall,
              ),
      ),
      if (over.isNotEmpty)
        FoldedParts([
          (
            title: strings.plural('legal.access.endedCount', over.length),
            said: null,
            children: [for (final grant in over) _ended(context, strings, access, grant)],
          ),
        ]),
    ];
  }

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

  /// Somebody let in by name: who they are, what for, and until when.
  Widget _letIn(BuildContext context, Strings strings, Json access, Json grant) {
    String t(String key) => strings('legal.access.$key');
    final person = mapOf(grant['person']);
    final until = grant['expires_at'];

    return RowTile(
      title: isolated(_name(strings, person)),
      chips: [StatusChip(_kind(strings, access, grant))],
      lines: [
        _purpose(strings, grant),
        until == null
            ? t('noEnd')
            : '${t('lastDay')}: ${isolated(formatsOf(context).date('$until'))}',
      ],
      action: (
        t('takeBack'),
        () async {
          final done = await showSheet<Object>(context, _takeBackSheet(context, access, grant));
          if (done != null && context.mounted) await RecordPage.of(context).again();
        },
      ),
      children: [
        if (person['opens_the_centre'] != true)
          ProseText(
            t('noPages'),
            style: Theme.of(context).textTheme.bodySmall
                ?.copyWith(color: PremierColors.of(context).warning),
          ),
      ],
    );
  }

  Widget _ended(BuildContext context, Strings strings, Json access, Json grant) {
    final theme = Theme.of(context);
    final ended = mapOf(grant['ended']);
    final at = isolated(formatsOf(context).dateTime('${ended['at'] ?? ''}'));

    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          FigureRow(
            start: Text(
              isolated(_name(strings, mapOf(grant['person']))),
              style: theme.textTheme.labelLarge,
            ),
            end: StatusChip(_kind(strings, access, grant)),
          ),
          ProseText(_purpose(strings, grant), style: theme.textTheme.bodySmall),
          ProseText(
            ended['ran_out'] == true
                ? strings('legal.access.ranOut', {'at': at})
                : strings('legal.access.endedBy', {'by': named(ended['by']), 'at': at}),
            style: theme.textTheme.bodySmall,
          ),
          if (ended['reason'] case final why?) QuoteText('$why'),
        ],
      ),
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
                _SignInField(value: value, onChanged: onChanged, error: error),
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

/// The name somebody signs in with, which is not a word and is not to be corrected into one.
class _SignInField extends StatelessWidget {
  const _SignInField({required this.value, required this.onChanged, required this.error});

  final Object? value;
  final ValueChanged<Object?> onChanged;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return TextFormField(
      initialValue: '${value ?? ''}',
      onChanged: onChanged,
      autocorrect: false,
      enableSuggestions: false,
      keyboardType: TextInputType.emailAddress,
      textDirection: TextDirection.ltr,
      decoration: InputDecoration(
        labelText: strings('legal.access.signIn'),
        helperText: strings('legal.access.signInHint'),
        helperMaxLines: 3,
        errorText: error,
        errorMaxLines: 3,
      ),
    );
  }
}
