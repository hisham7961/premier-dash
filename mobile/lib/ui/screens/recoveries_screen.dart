/// Letting colleagues back in who lost their phone and their recovery codes: every recovery that was
/// opened, and the form that opens another. Whoever waits leads by name, with the hours of their recovery.
///
/// What stands in the reader's own way is said before the form: opening one takes a second factor of
/// their own, and nobody but two others could do the same for them.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../data/recoveries_repository.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/records.dart' show SessionUser;
import '../../models/recovery.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart' hide Choice;
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/choosing.dart';
import 'legal/searched_list.dart' show PagedRows;
import 'recovery_pieces.dart';
import 'recovery_screen.dart';
import 'second_factor_screen.dart';

/// Both keys, in the order the routes nest them.
bool mayRecoverAccounts(SessionUser? user) => user != null && user.opens('admin.recoveries');

class RecoveriesScreen extends StatefulWidget {
  const RecoveriesScreen({super.key, required this.auth, this.person});

  final AuthController auth;

  /// Somebody already chosen on the list of people. The form opens with them in it.
  final int? person;

  @override
  State<RecoveriesScreen> createState() => _RecoveriesScreenState();
}

class _RecoveriesScreenState extends State<RecoveriesScreen> {
  final _list = GlobalKey<AsyncSectionState<Json>>();

  /// What the forms offer, which comes with the list. Null until then.
  final _meta = ValueNotifier<Json?>(null);
  late int? _asked = widget.person;

  RecoveriesRepository get _api => RecoveriesRepository(widget.auth.api);

  bool _mayOpen(Json? meta) => meta?['has_second_factor'] == true;

  @override
  void dispose() {
    _meta.dispose();
    super.dispose();
  }

  Future<Json> _load() async {
    final list = await _api.list();
    if (mounted) {
      _meta.value = mapOf(list['meta']);
      _openAsked().ignore();
    }

    // Whoever waits leads the page and is no row under it as well.
    final rows = rowsOf(list['data']);
    final led = rows.where((row) => row['is_open'] == true).firstOrNull;

    return {
      ...list,
      'led': led,
      'data': [
        for (final row in rows)
          if (!identical(row, led)) row,
      ],
    };
  }

  Future<void> _openAsked() async {
    final asked = _asked;
    _asked = null;
    if (asked == null || !_mayOpen(_meta.value)) return;

    final found = await _api.people(id: asked);
    if (found.firstOrNull case final person? when mounted) await _open(person);
  }

  Future<void> _open([Json? person]) async {
    final made = await showSheet<Json>(
      context,
      _openSheet(context, widget.auth, _meta.value!, person),
    );
    if (made == null || !mounted) return;

    if (mapOf(made['meta'])['link'] == null) {
      sayDone(context, Strings.of(context)('recovery.openedWaiting'));
    } else {
      await showRecoveryLink(context, made);
    }
    if (mounted) await _read(idOf(mapOf(made['data'])['id']));
  }

  /// Once it is set up they can open one, so the list is asked again.
  Future<void> _setUpMine() async {
    await openPage<void>(context, SecondFactorScreen(auth: widget.auth));
    await _list.currentState?.refresh();
  }

  Future<void> _read(int id) async {
    await openPage<void>(context, RecoveryScreen(auth: widget.auth, id: id));
    await _list.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('recovery.title'))),
    body: SectionedPage(
      padding: pageRoom(context, hasSides: true),
      child: AsyncSection<Json>(key: _list, load: _load, rows: 5, panel: true, builder: _page),
    ),
  );

  Widget _page(BuildContext context, Json first) {
    final strings = Strings.of(context);
    final meta = mapOf(first['meta']);
    final others = (meta['others_who_can'] as num?)?.toInt() ?? 0;
    final led = mapOrNull(first['led']);
    final rest = rowsOf(first['data']);

    Widget lead(Cuts? grip) => led == null ? _nobody(rest, grip) : _waits(led, grip);
    Widget opens(Cuts? grip) => _opens(meta, grip);
    final alone = _mayOpen(meta) && others < 2
        ? StateLine([
            Caution(
              title: strings('recovery.alone.title'),
              body: strings(others == 1 ? 'recovery.alone.one' : 'recovery.alone.nobody'),
            ),
          ])
        : null;
    final rows = rest.isEmpty
        ? null
        : Tile(
            title: strings(led == null ? 'recovery.title' : 'recovery.others'),
            child: PagedRows(
              first: first,
              page: (page) => _api.list(page: page),
              row: _row,
            ),
          );
    final terms = _terms(strings, mapOf(meta['terms']));

    if (MediaQuery.sizeOf(context).width >= Sides.window) {
      return Sides([lead(null), Aside(opens(null)), ?alone, ?rows, Aside(terms)]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: opens)
        else ...[
          lead(null),
          opens(null),
        ],
        ?alone,
        ?rows,
        terms,
      ],
    );
  }

  /// Whoever has waited, by name, with the hours they have been waiting.
  Widget _waits(Json row, Cuts? grip) {
    final strings = Strings.of(context);
    final account = mapOf(row['account']);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      onOpen: (_) => _read(idOf(row['id'])),
      openSays: strings('recovery.one.title', {'name': named(account['name'])}),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              // Clear of the button in the corner.
              padding: const EdgeInsetsDirectional.only(end: 56),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  NewsMark(said(strings, row['state']), news: recoveryNews(row['state'])),
                  NameText('${account['name'] ?? ''}', style: context.type.headlineSmall),
                  NameText('${account['signs_in_as'] ?? ''}', style: context.type.bodySmall),
                ],
              ),
            ),
            const SizedBox(height: Space.three),
            RecoveryHours(row),
            const SizedBox(height: Space.two),
            AboveGrip(
              grip,
              child: Text(
                '${strings('recovery.openedBy')}: ${named(row['opened_by'])}',
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _nobody(List<Json> rest, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Text(strings('recovery.noneOpen'), style: FigureSize.head.words(context)),
            const NoHours(),
            AboveGrip(
              grip,
              child: rest.isEmpty
                  ? Text(strings('recovery.none'), style: context.type.bodyMedium)
                  : null,
            ),
          ],
        ),
      ),
    );
  }

  /// Letting somebody else back in, or what has to stand on the reader's own account before they can.
  Widget _opens(Json meta, Cuts? grip) {
    final strings = Strings.of(context);
    final may = _mayOpen(meta);

    return Tile(
      rank: may ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(strings(may ? 'recovery.forWhom' : 'recovery.yours.title')),
            ),
            if (!may) Text(strings('recovery.yours.body'), style: context.type.bodyMedium),
            Text(strings('recovery.subtitle'), style: context.type.bodySmall),
            if (may)
              Act(
                strings('recovery.open'),
                sign: Signs.add,
                kind: ActKind.main,
                isWide: true,
                onPressed: _open,
              )
            else
              Act(
                strings('recovery.yours.go'),
                kind: ActKind.main,
                isWide: true,
                onPressed: _setUpMine,
              ),
          ],
        ),
      ),
    );
  }

  Widget _row(Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final account = mapOf(row['account']);
    String at(Object? moment) => isolated(formats.momentInList('$moment'));

    return EntryRow(
      name: '${account['name'] ?? ''}',
      state: NewsMark(said(strings, row['state']), news: recoveryNews(row['state'])),
      about: [
        isolated('${account['signs_in_as'] ?? ''}'),
        '${strings('recovery.openedBy')}: ${together(strings, [named(row['opened_by']), at(row['opened_at'])])}',
        if (row['ended_at'] case final ended?) '${strings('recovery.ended')}: ${at(ended)}',
      ].join('\n'),
      goesOn: true,
      onTap: () => _read(idOf(row['id'])),
    );
  }

  // ─── How long a link waits ───

  Widget _terms(Strings strings, Json terms) => RowPanel(
    title: strings('recovery.terms.title'),
    foot: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(strings('recovery.terms.stop'), style: context.type.bodySmall),
        if (terms['may_change'] == true)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(strings('recovery.terms.change'), onPressed: () => _changeTerms(terms)),
          ),
      ],
    ),
    children: [
      for (final (name, minutes) in const [
        ('alone', 'wait_minutes'),
        ('both', 'wait_minutes_privileged'),
      ])
        EntryRow(
          name: strings('recovery.terms.$name'),
          figureText: lengthOf(strings, terms[minutes], isAlone: true),
        ),
    ],
  );

  Future<void> _changeTerms(Json terms) async {
    final strings = Strings.of(context);
    final least = mapOf(terms['least']);
    FormAsk minutes(String name, String label) => FormAsk.words(
      name,
      strings('recovery.terms.$label'),
      hint: strings('recovery.terms.atLeast', {'n': '${least[name]}'}),
      number: true,
      required: true,
    );

    final done = await showSheet<Object>(
      context,
      AskSheet(
        title: strings('recovery.terms.change'),
        body: strings('recovery.terms.body'),
        action: strings('recovery.terms.save'),
        held: {
          for (final name in const ['wait_minutes', 'wait_minutes_privileged'])
            name: '${terms[name]}',
        },
        asks: (_) => [
          minutes('wait_minutes', 'wait'),
          minutes('wait_minutes_privileged', 'longer'),
        ],
        send: (body) async {
          await _api.setTerms(body);

          return true;
        },
      ),
    );
    if (done == null || !mounted) return;
    sayDone(context, strings('recovery.terms.saved'));
    await _list.currentState?.refresh();
  }
}

/// Opening the way back into somebody's account: whose, how they were checked, and why. Answers with
/// what the server said, a link in it where nobody else has to agree.
///
/// What stands against the person, and whether somebody else has to agree, is said as soon as they
/// are chosen and not after the rest was filled in.
Widget _openSheet(BuildContext page, AuthController auth, Json meta, Json? person) {
  final strings = Strings.of(page);
  final api = RecoveriesRepository(auth.api);
  final least = {'n': '${mapOf(meta['words'])['least']}'};
  String t(String key, [Json? args]) => strings('recovery.form.$key', args);

  /// Everybody who came up while the form is open, by the number they are sent as.
  final found = <String, Json>{};

  Choice choice(Json one) {
    final id = '${one['id']}';
    found[id] = one;

    return (id, '${one['name']}', one['signs_in_as'] as String?);
  }

  Json chosenIn(Json answers) => switch (answers['user_id']) {
    (final String id, String _, String? _) => found[id] ?? const {},
    _ => const {},
  };

  List<Choice> offered(String list, {String? without}) => [
    for (final one in rowsOf(mapOf(meta['options'])[list]))
      if (one['code'] != without) ('${one['code']}', said(strings, one), null),
  ];

  final whose = pickAsk(
    'user_id',
    t('who'),
    // Two letters is the least the server looks for.
    search: (words) async => words.trim().length < 2
        ? const []
        : [for (final one in await api.people(words: words.trim())) choice(one)],
    required: true,
  );

  return AskSheet(
    title: strings('recovery.open'),
    body: t('body'),
    action: t('send'),
    follows: t('follows'),
    folds: [
      (name: t('password'), asks: {'password_mode'}),
    ],
    held: {'user_id': person == null ? null : choice(person), 'password_mode': 'confirm'},
    settle: (_, answers) {
      // Nobody sees a paper over the telephone.
      if (answers['identity_method'] == 'identity_document' &&
          answers['identity_channel'] == 'known_number') {
        answers['identity_channel'] = null;
      }
      if (chosenIn(answers)['must_confirm_password'] == true) answers['password_mode'] = 'confirm';
    },
    asks: (answers) {
      final chosen = chosenIn(answers);
      final keepsPassword = chosen['must_confirm_password'] == true;

      return [
        FormAsk.own(
          whose.name,
          whose.label,
          (value, onChanged, error) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              whose.field(value, onChanged, error: error),
              ..._whatStands(strings, chosen),
            ],
          ),
          required: true,
        ),
        FormAsk.choice('identity_method', t('method'), offered('methods'), required: true),
        FormAsk.choice(
          'identity_channel',
          t('channel'),
          offered(
            'channels',
            without: answers['identity_method'] == 'identity_document' ? 'known_number' : null,
          ),
          required: true,
        ),
        for (final name in const ['identity_checked', 'reason'])
          FormAsk.words(name, t(name), hint: t('${name}Hint', least), lines: 3, required: true),
        FormAsk.choice(
          'password_mode',
          t('password'),
          offered('password_modes', without: keepsPassword ? 'set' : null),
          hint: keepsPassword ? t('ownerPassword') : null,
          required: true,
        ),
      ];
    },
    send: (body) async {
      // What the form already says is not asked of the server again, which would write it down as an
      // attempt that was turned away.
      final against = rowsOf(found['${body['user_id']}']?['problems']);
      if (against.isNotEmpty) {
        throw ApiException(
          status: 422,
          code: 'refused',
          message: '',
          details: [for (final one in against) (en: '${one['en']}', ar: '${one['ar']}')],
        );
      }

      return auth.strongly(() => api.open(body));
    },
  );
}

/// Why it cannot be done for this person, or why somebody else has to agree.
List<Widget> _whatStands(Strings strings, Json chosen) {
  final against = eachSaid(strings, chosen['problems']);
  if (against.isNotEmpty) return [RefusalNote(against)];

  final because = eachSaid(strings, chosen['second_person_because']);

  return [
    if (because.isNotEmpty)
      Semantics(
        liveRegion: true,
        child: StateLine([
          Caution(title: strings('recovery.form.second'), body: because.join(' '), isGrave: true),
        ]),
      ),
  ];
}
