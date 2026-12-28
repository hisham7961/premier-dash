/// Letting colleagues back in who lost their phone and their recovery codes: every recovery that was
/// opened, and the form that opens another.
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
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/signs.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart';
import 'legal/choosing.dart';
import 'legal/compliance_pieces.dart' show RowTile, StateChip;
import 'legal/searched_list.dart' show PagedRows;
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

    return list;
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
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('recovery.title'))),
      floatingActionButton: ValueListenableBuilder(
        valueListenable: _meta,
        builder: (context, meta, _) => _mayOpen(meta)
            ? FloatingActionButton.extended(
                onPressed: _open,
                icon: const Icon(Signs.add),
                label: Text(strings('recovery.open')),
              )
            : const SizedBox.shrink(),
      ),
      body: SectionedPage(
        child: AsyncSection<Json>(key: _list, load: _load, rows: 5, builder: _page),
      ),
    );
  }

  Widget _page(BuildContext context, Json first) {
    final strings = Strings.of(context);
    final meta = mapOf(first['meta']);
    final others = (meta['others_who_can'] as num?)?.toInt() ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (!_mayOpen(meta))
          NoteBox(
            tone: Urgency.warning,
            title: strings('recovery.yours.title'),
            lines: [strings('recovery.yours.body')],
            action: TextButton(onPressed: _setUpMine, child: Text(strings('recovery.yours.go'))),
          )
        else if (others < 2)
          NoteBox(
            tone: Urgency.info,
            title: strings('recovery.alone.title'),
            lines: [strings(others == 1 ? 'recovery.alone.one' : 'recovery.alone.nobody')],
          ),
        Card(
          clipBehavior: Clip.antiAlias,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                child: ProseText(
                  strings('recovery.subtitle'),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ),
              PagedRows(
                first: first,
                page: (page) => _api.list(page: page),
                row: _row,
                empty: StateBlock(state: LoadState.empty, title: strings('recovery.none')),
              ),
            ],
          ),
        ),
        _terms(strings, mapOf(meta['terms'])),
        // Clear of the button that floats over the last of it.
        const SizedBox(height: 50),
      ],
    );
  }

  Widget _row(Json row) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final account = mapOf(row['account']);
    String at(Object? moment) => isolated(formats.dateTime('$moment'));

    return RowTile(
      title: isolated('${account['name'] ?? ''}'),
      quiet: row['is_open'] != true,
      chips: [StateChip(said(strings, row['state']), recoverySignal(row['state']))],
      lines: [
        isolated('${account['signs_in_as'] ?? ''}'),
        '${strings('recovery.openedBy')}: ${together(strings, [named(row['opened_by']), at(row['opened_at'])])}',
        if (row['ended_at'] case final ended?) '${strings('recovery.ended')}: ${at(ended)}',
      ],
      onTap: () => _read(idOf(row['id'])),
    );
  }

  // ─── How long a link waits ───

  Widget _terms(Strings strings, Json terms) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: 4,
    children: [
      ProseText(
        strings('recovery.terms.waits', {
          'wait': lengthOf(strings, terms['wait_minutes']),
          'longer': lengthOf(strings, terms['wait_minutes_privileged']),
        }),
        style: Theme.of(context).textTheme.bodySmall,
      ),
      if (terms['may_change'] == true)
        TextButton(
          onPressed: () => _changeTerms(terms),
          child: Text(strings('recovery.terms.change')),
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
            spacing: 10,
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
        child: NoteBox(
          tone: Urgency.warning,
          title: strings('recovery.form.second'),
          lines: because,
        ),
      ),
  ];
}
