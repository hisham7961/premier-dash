/// What every office may be told: laws, concepts, public observations and templates, each with its source and its
/// day. It holds nothing of any company. Somebody proposes it and somebody else approves it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/memory_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show bothAsks;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../../strategy/parts/words.dart' show beside;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart' show dayOf;
import '../studio/step_asks.dart' show ownWords;
import '../workforce_page.dart';
import 'memory_acts.dart' show among;
import 'memory_words.dart';

class PublicKnowledgeScreen extends StatefulWidget {
  const PublicKnowledgeScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<PublicKnowledgeScreen> createState() => _PublicKnowledgeScreenState();
}

class _PublicKnowledgeScreenState extends State<PublicKnowledgeScreen> {
  final _foot = FootActs();
  var _state = 'approved';

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  static String _word(Strings strings, String key, [Map<String, Object?>? args]) =>
      memorySay(strings, 'common.$key', args);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.publicKnowledge',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final common = PublicKnowledgeRepository(subject.desk);
      final strings = Strings.of(context);

      return [
        QuietLine(_word(strings, 'subtitle')),
        // Which states are open to this reader comes with the list.
        AsyncSection<Json>(
          load: () async => mapOf((await common.list(const {}, 1))['meta']),
          rows: 5,
          panel: true,
          builder: (context, meta) => _all(strings, common, meta),
        ),
      ];
    },
  );

  Widget _all(Strings strings, PublicKnowledgeRepository common, Json meta) {
    final states = {'approved', ...listOf(meta['states']).map((one) => '$one')};

    return SaysItsActs(
      _foot,
      acts: [if (listOfActs(meta).contains('propose')) _propose(strings, common)],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (states.length > 1)
            CenterTabs(
              tabs: [
                for (final state in states)
                  (state, strings.or('workforce.memory.common.states.$state', state)),
              ],
              value: _state,
              onChanged: (state) => setState(() => _state = state),
            ),
          CenterList(
            key: ValueKey(_state),
            title: _word(strings, 'title'),
            search: _word(strings, 'find'),
            filters: [
              FormAsk.choice('kind', _word(strings, 'kind'), among(strings, 'kind', publicKinds)),
            ],
            ask: (filters, page) =>
                common.list({...filters, if (_state != 'approved') 'state': _state}, page),
            none: (_, {required isNarrowed}) => _word(
              strings,
              isNarrowed
                  ? 'noneSo'
                  : _state == 'proposed'
                  ? 'noneWaiting'
                  : 'none',
            ),
            row: (one) => _row(strings, common, one),
          ),
        ],
      ),
    );
  }

  Widget _row(Strings strings, PublicKnowledgeRepository common, Json one) {
    final (source, may) = (mapOf(one['source']), listOfActs(one));

    return RowTile(
      title: ownWords(strings, one, 'title') ?? '',
      acts: [
        for (final name in const ['approve', 'refuse', 'correct', 'withdraw'])
          if (may.contains(name))
            name == 'correct'
                ? _propose(strings, common, of: one)
                : _act(strings, common, one, name),
      ],
      children: [
        ProseText(ownWords(strings, one, 'text') ?? ''),
        if (one['is_over'] == true)
          WarnLine(_word(strings, 'over', {'day': dayOf(context, one['valid_until'])})),
        QuietLine(
          beside(strings, [
            memoryWord(strings, 'kind', one['kind']),
            _word(strings, 'from', {'name': isolated('${source['name'] ?? ''}')}),
            _word(strings, 'asOf', {'day': dayOf(context, one['as_of'])}),
            if (one['valid_until'] != null && one['is_over'] != true)
              _word(strings, 'until', {'day': dayOf(context, one['valid_until'])}),
          ]),
        ),
        if (source['url'] case final String url)
          SelectableText(
            url,
            textDirection: TextDirection.ltr,
            textAlign: strings.isArabic ? TextAlign.right : TextAlign.left,
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
    );
  }

  PageAct _act(Strings strings, PublicKnowledgeRepository common, Json one, String name) {
    final id = idOf(one['id']);

    return askAct(
      _word(strings, name),
      title: _word(strings, '${name}Title', {
        'title': isolated(ownWords(strings, one, 'title') ?? ''),
      }),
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
          FormAsk.words(
            'source_url',
            _word(strings, 'sourceUrl'),
            hint: _word(strings, 'sourceUrlHint'),
          ),
          FormAsk.day('as_of', _word(strings, 'asOfField'), required: true),
          FormAsk.day('valid_until', _word(strings, 'untilField')),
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
