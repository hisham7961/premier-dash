/// What every office may be told: laws, concepts, public observations and templates, each with its source and its
/// day. It holds nothing of any company. Somebody proposes it and somebody else approves it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/memory_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show bothAsks;
import '../../strategy/parts/listing.dart' show CenterList;
import '../academy/led_list.dart' show LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../workforce_page.dart';
import 'common_shelf.dart';
import 'common_words.dart';
import 'memory_acts.dart' show among;
import 'memory_words.dart' show publicKinds;

class PublicKnowledgeScreen extends StatefulWidget {
  const PublicKnowledgeScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<PublicKnowledgeScreen> createState() => _PublicKnowledgeScreenState();
}

class _PublicKnowledgeScreenState extends State<PublicKnowledgeScreen> {
  final _foot = FootActs();
  var _state = _inUse;

  static const _inUse = 'approved';
  static const _waiting = 'proposed';

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  static String _word(Strings strings, String key, [Map<String, Object?>? args]) =>
      commonSay(strings, key, args);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.publicKnowledge',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final common = PublicKnowledgeRepository(subject.desk);
      final strings = Strings.of(context);

      return [
        // Which states are open to this reader comes with the first answer, and the list below takes it over.
        AsyncSection<_First>(
          load: () async => _First(await _listed(common, _inUse, const {}, 1)),
          rows: 5,
          panel: true,
          builder: (context, first) => _all(strings, common, first),
        ),
      ];
    },
  );

  /// One page of those in [state]. What waits lies on the same shelves as what is in use, for whoever may see it.
  static Future<Json> _listed(
    PublicKnowledgeRepository common,
    String state,
    Map<String, String> filters,
    int page,
  ) async {
    final its = await common.list({...filters, if (state != _inUse) 'state': state}, page);
    final meta = mapOf(its['meta']);
    if (state != _inUse || page > 1 || !listOf(meta['states']).contains(_waiting)) return its;
    try {
      final waits = await common.list({...filters, 'state': _waiting}, 1);

      return {
        ...its,
        'data': [...rowsOf(waits['data']), ...rowsOf(its['data'])],
        'meta': {...meta, 'waits': mapOf(waits['meta'])['total']},
      };
    } on ApiException catch (cause) {
      // What is in use stands without it.
      return {
        ...its,
        'meta': {
          ...meta,
          if (!cause.isForbidden && !cause.isTurnedOff)
            'missed': cause.isOffline ? 'offline' : 'waits',
        },
      };
    }
  }

  Widget _all(Strings strings, PublicKnowledgeRepository common, _First first) {
    final meta = mapOf(first.answer['meta']);
    final states = {_inUse, ...listOf(meta['states']).map((one) => '$one')};
    final isBare =
        _state == _inUse && rowsOf(first.answer['data']).isEmpty && meta['missed'] == null;
    final scope = [if (states.length > 1) _standing(strings, states)];

    return SaysItsActs(
      _foot,
      acts: [if (listOfActs(meta).contains('propose')) _propose(strings, common)],
      child: isBare
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (scope.isNotEmpty) ScopeLine(scope),
                CommonShelf(
                  const [],
                  title: _word(strings, 'title'),
                  acts: (one) => _actsOf(strings, common, one),
                  says: _word(strings, 'none'),
                ),
              ],
            )
          : CenterList(
              key: ValueKey(_state),
              title: '',
              scope: scope,
              search: _word(strings, 'find'),
              filters: [
                FormAsk.choice('kind', _word(strings, 'kind'), among(strings, 'kind', publicKinds)),
              ],
              ask: (filters, page) async =>
                  (_state == _inUse && filters.isEmpty && page == 1 ? first.take() : null) ??
                  await _listed(common, _state, filters, page),
              none: (_, {required isNarrowed}) => _word(strings, switch (_state) {
                _ when isNarrowed => 'noneSo',
                _inUse => 'none',
                _waiting => 'noneWaiting',
                final state => 'noneOf.$state',
              }),
              row: (one) => const SizedBox.shrink(),
              leads: (context, rows, about) => _shelves(
                context,
                strings,
                common,
                rows,
                meta: about.meta,
                isNarrowed: about.filters.isNotEmpty,
                line: about.line(isCounted: false),
              ),
            ),
    );
  }

  /// Which of them lie on the shelves.
  Widget _standing(Strings strings, Set<String> states) {
    String word(String state) => strings.or('workforce.memory.common.states.$state', state);

    return ScopePick(
      label: _word(strings, 'state'),
      value: word(_state),
      onClear: _state == _inUse ? null : () => setState(() => _state = _inUse),
      onTap: () => openSheet<void>(
        context,
        title: _word(strings, 'state'),
        fits: true,
        builder: (sheet) => Choices<String>(
          choices: [for (final state in states) (state, word(state), null)],
          chosen: _state,
          onChoose: (state) {
            Navigator.of(sheet).pop();
            setState(() => _state = state);
          },
        ),
      ),
    );
  }

  /// What waits for this reader whole on lime, and the shelves with everything else.
  Widget _shelves(
    BuildContext context,
    Strings strings,
    PublicKnowledgeRepository common,
    List<Json> rows, {
    required Json meta,
    required bool isNarrowed,
    required Widget line,
  }) {
    List<(String, PageAct)> acts(Json one) => _actsOf(strings, common, one);
    final asks = rows.where((one) => mayDo(one, 'approve')).firstOrNull;
    final books = [
      for (final one in rows)
        if (one['id'] != asks?['id']) one,
    ];
    final total = (meta['total'] as num?)?.toInt() ?? 0;
    final waits = _state == _waiting ? total : (meta['waits'] as num?)?.toInt() ?? 0;
    final listed = rows.where((one) => one['state'] == _state).length;
    final missed = meta['missed'];

    Widget waiting(Cuts? grip) => _Asks(
      asks!,
      acts: acts,
      count: waits,
      onAll: _state == _waiting ? null : () => setState(() => _state = _waiting),
      grip: grip,
    );
    Widget shelf(Cuts? grip) => CommonShelf(
      books,
      acts: acts,
      isAlone: asks == null,
      title: switch (_state) {
        _inUse => _word(strings, 'title'),
        _waiting when asks != null => strings.plural('search.more', total - 1),
        final state => strings.or('workforce.memory.common.states.$state', state),
      },
      count: total == 0 || (_state == _waiting && asks != null) ? null : total,
      counts: [
        if (_state == _inUse) _word(strings, 'states.$_inUse'),
        if (listed < total) strings('list.shownOf', {'shown': '$listed', 'total': '$total'}),
      ].join(strings.isArabic ? '، ' : ', '),
      says: _state == _inUse && total == 0 && !isNarrowed ? _word(strings, 'none') : null,
      missed: missed == null
          ? null
          : Missed(isOffline: missed == 'offline', onAgain: () => SectionedPage.refresh(context)),
      grip: grip,
    );

    final hasShelf = books.isNotEmpty || total == 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        line,
        if (asks == null)
          shelf(null)
        else if (!hasShelf)
          waiting(null)
        else if (MediaQuery.sizeOf(context).width >= Sides.window)
          Sides([shelf(null), Aside(waiting(null))])
        else
          LedPair(above: waiting, below: shelf),
      ],
    );
  }

  List<(String, PageAct)> _actsOf(Strings strings, PublicKnowledgeRepository common, Json one) => [
    for (final name in const ['approve', 'correct', 'refuse', 'withdraw'])
      if (mayDo(one, name))
        (
          name,
          name == 'correct' ? _propose(strings, common, of: one) : _act(strings, common, one, name),
        ),
  ];

  PageAct _act(Strings strings, PublicKnowledgeRepository common, Json one, String name) {
    final id = idOf(one['id']);

    return askAct(
      _word(strings, name),
      title: _word(strings, '${name}Title', {'title': isolated(commonTitle(strings, one))}),
      body: _word(strings, '${name}Body'),
      danger: name != 'approve',
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) =>
          name == 'withdraw' ? common.withdraw(id) : common.decide(id, agrees: name == 'approve'),
      done: _word(strings, switch (name) {
        'approve' => 'approved',
        'refuse' => 'refused',
        _ => 'withdrawn',
      }),
    );
  }

  /// Every office reads it in either language, so both are asked for. A correction takes the place of what it
  /// corrects once somebody else approved it.
  PageAct _propose(Strings strings, PublicKnowledgeRepository common, {Json? of}) => askAct(
    _word(strings, of == null ? 'propose' : 'correct'),
    title: _word(strings, 'formTitle'),
    body: [_word(strings, 'formBody'), if (of != null) _word(strings, 'replaces')].join(' '),
    action: _word(strings, 'send'),
    record: of == null ? null : commonTitle(strings, of),
    mayWait: const {'valid_until', 'source_url'},
    held: {
      if (of != null) ...{
        for (final key in const ['kind', 'title', 'title_ar', 'text', 'text_ar']) key: of[key],
        'source_name': mapOf(of['source'])['name'],
        'source_url': mapOf(of['source'])['url'],
      },
    },
    asks: () async =>
        (_) => [
          FormAsk.choice(
            'kind',
            _word(strings, 'kind'),
            among(strings, 'kind', publicKinds),
            required: true,
          ),
          for (final ask in bothAsks(strings, 'title', _word(strings, 'titleField')))
            FormAsk.words(ask.name, ask.label, required: true),
          for (final ask in bothAsks(strings, 'text', _word(strings, 'textField')))
            FormAsk.words(ask.name, ask.label, required: true, lines: 4),
          FormAsk.words('source_name', _word(strings, 'sourceName'), required: true),
          FormAsk.day('as_of', _word(strings, 'asOfField'), required: true),
          FormAsk.day('valid_until', _word(strings, 'untilField')),
          FormAsk.words(
            'source_url',
            _word(strings, 'sourceUrl'),
            hint: _word(strings, 'sourceUrlHint'),
          ),
        ],
    send: (answers) => common.propose({
      for (final key in const [
        'kind',
        'title_ar',
        'text_ar',
        'source_name',
        'source_url',
        'as_of',
        'valid_until',
      ])
        key: answers[key],
      'title_en': answers['title'],
      'text_en': answers['text'],
      'replaces_id': ?of?['id'],
    }),
    done: _word(strings, 'sent'),
  );
}

/// What the page was given when it opened. The list takes it once.
class _First {
  _First(this.answer);

  final Json answer;
  var _isTaken = false;

  Json? take() {
    if (_isTaken) return null;
    _isTaken = true;

    return answer;
  }
}

/// The first that waits for the yes of this reader, whole, with the answer under it.
class _Asks extends StatelessWidget {
  const _Asks(this.one, {required this.acts, required this.count, this.onAll, this.grip});

  final Json one;
  final CommonActs acts;

  /// How many wait.
  final int count;

  /// Leads to all of them, where they are not listed already.
  final VoidCallback? onAll;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final all = count > 1 ? onAll : null;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(commonSay(strings, 'states.proposed')),
            NameText(commonTitle(strings, one), style: context.type.titleLarge),
            CommonWords(one, acts: acts, saysKind: true),
            if (all != null || grip != null)
              AboveGrip(
                grip,
                child: all == null
                    ? null
                    : Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: WordLink(
                          strings.plural('workforce.memory.layers.waiting', count),
                          onPressed: all,
                        ),
                      ),
              ),
          ],
        );
      },
    ),
  );
}
