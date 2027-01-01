/// What this office remembers: what is kept, what is known about a question, what would be told of it, who read
/// what, and how long each kind stays.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../core/money.dart';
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
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../academy/led_list.dart' show LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/amounts.dart' show CountedDisc;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../studio/step_asks.dart' show ownWords;
import '../studio/studio_parts.dart' show wayTo;
import '../workforce_page.dart';
import 'known_part.dart';
import 'memory_acts.dart';
import 'memory_words.dart';
import 'reads_by_day.dart';
import 'terms_drawn.dart';
import 'waits_to_be_kept.dart';
import 'who_holds.dart';

class MemoryScreen extends StatefulWidget {
  const MemoryScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// What an address says: the part, and what narrows it.
  final Map<String, String> start;

  @override
  State<MemoryScreen> createState() => _MemoryScreenState();
}

class _MemoryScreenState extends State<MemoryScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.memory',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final memory = MemoryRepository(subject.desk);

      return [
        // Which parts are open to this reader, what there is to choose from and what the page leads with come with
        // the list. Every look is written into the log, so the list below takes these answers and asks for none again.
        AsyncSection<_Seen>(
          load: () async {
            final kept = await memory.kept(const {}, 1);
            final counts = mapOf(mapOf(mapOf(kept['meta'])['counts'])['waiting']);
            if (!counts.values.any((n) => n is num && n > 0)) return _Seen(kept, null);
            // What is kept stands without what waits: how much waits is counted with it, and the list asks for it again.
            try {
              return _Seen(kept, await memory.kept(const {'view': 'waiting'}, 1));
            } on ApiException {
              return _Seen(kept, null);
            }
          },
          rows: 6,
          panel: true,
          builder: (context, seen) => _Memory(
            memory,
            seen: seen,
            office: subject.desk.office!,
            foot: _foot,
            auth: widget.auth,
            filters: widget.filters,
            start: subject.stillFor(widget.start),
          ),
        ),
      ];
    },
  );
}

/// What the page was given when it opened: what is in use, and what waits where there is any.
class _Seen {
  _Seen(this.kept, this.waits) : _held = {'holds': kept, 'waiting': ?waits};

  final Json kept;
  final Json? waits;

  /// The answers that no list has taken yet.
  final Map<String, Json> _held;

  Json? take(String stand) => _held.remove(stand);

  Json get meta => mapOf(kept['meta']);

  /// One that was decided since then is no longer among them.
  List<Json> get waiting => [
    for (final one in rowsOf(waits?['data']))
      if (one['state'] == 'proposed') one,
  ];
}

class _Memory extends StatefulWidget {
  const _Memory(
    this.memory, {
    required this.seen,
    required this.office,
    required this.foot,
    required this.auth,
    required this.filters,
    required this.start,
  });

  final MemoryRepository memory;

  final _Seen seen;

  /// `{counts, departments, employees, may, today}`.
  Json get meta => seen.meta;
  final int office;
  final FootActs foot;
  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> start;

  @override
  State<_Memory> createState() => _MemoryState();
}

class _MemoryState extends State<_Memory> {
  static const _asksFor = {'preview': 'preview', 'reads': 'read_the_log'};

  late String _part = widget.start['part'] ?? 'kept';
  late String _stand = widget.start['stand'] ?? 'holds';
  late String? _layer = widget.start['layer'];

  Set<String> get _may => listOfActs(widget.meta);

  VoidCallback? _to(String link) =>
      wayTo(context, link, auth: widget.auth, filters: widget.filters);

  VoidCallback? _item(Object? id) =>
      id == null ? null : _to('/workforce/memory/$id?office=${widget.office}');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final parts = [
      for (final one in const ['kept', 'known', 'preview', 'reads', 'terms'])
        if (_asksFor[one] == null || _may.contains(_asksFor[one])) one,
    ];
    final part = parts.contains(_part) ? _part : 'kept';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        CenterTabs(
          tabs: [for (final one in parts) (one, memorySay(strings, 'parts.$one'))],
          value: part,
          onChanged: (one) => setState(() => _part = one),
        ),
        switch (part) {
          'known' => KnownPart(
            widget.memory,
            subjects: _subjects,
            auth: widget.auth,
            filters: widget.filters,
          ),
          'preview' => PreviewPart(
            widget.memory,
            employees: rowsOf(widget.meta['employees']),
            subjects: _subjects,
            auth: widget.auth,
            filters: widget.filters,
          ),
          'reads' => _reads(strings),
          'terms' => _terms(strings),
          _ => _kept(strings),
        },
      ],
    );
  }

  List<(String, String, String?)> _choices(Strings strings, String list) => [
    for (final one in rowsOf(widget.meta[list]))
      ('${one['id']}', ownWords(strings, one) ?? '', null),
  ];

  /// What can be asked about at a press: what the page has read already.
  List<String> get _subjects => {
    for (final one in rowsOf(widget.seen.kept['data']))
      if (one['about'] case final String about) about,
  }.take(4).toList();

  int _counted(String what) =>
      mapOf(mapOf(widget.meta['counts'])[what]).values
          .fold(0, (sum, n) => sum + ((n as num?)?.toInt() ?? 0));

  void _show(String stand) => setState(() {
    _stand = stand;
    _layer = null;
  });

  Widget _kept(Strings strings) {
    String word(String key) => memorySay(strings, 'list.$key');
    final add = _may.contains('propose') ? addAct(strings, widget.memory, widget.meta) : null;
    final waiting = widget.seen.waiting;
    final isBare = _counted('holds') == 0 && _counted('waiting') == 0;
    Widget lead(Cuts? grip) => WhoHolds(
      counts: mapOf(widget.meta['counts']),
      items: [...rowsOf(widget.seen.kept['data']), ...waiting],
      today: widget.meta['today'] as String?,
      layer: _layer,
      onLayer: (layer) => setState(() => _layer = layer),
      open: _item,
      grip: grip,
    );

    return SaysItsActs(
      widget.foot,
      acts: [?add],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (isBare)
            Tile(
              rank: Rank.lead,
              title: word('title'),
              child: Builder(
                builder: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [
                    ProseText(word('none.holds'), style: context.type.titleLarge),
                    // For whom something can be kept is known before anything is.
                    for (final layer in keptLayers)
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        spacing: Space.three,
                        children: [
                          Padding(
                            padding: const EdgeInsets.only(top: 5),
                            child: CountedDisc(
                              hueOfLayer(context, layer).hue,
                              isWhole: false,
                              size: 14,
                            ),
                          ),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                Text(
                                  memorySay(strings, 'layers.names.$layer'),
                                  style: context.type.titleSmall,
                                ),
                                ProseText(
                                  memorySay(strings, 'layers.says.$layer'),
                                  style: context.type.bodySmall?.copyWith(
                                    color: context.shades.text2,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                  ],
                ),
              ),
            )
          else if (waiting.isEmpty)
            lead(null)
          else
            LedPair(
              isBeside: true,
              above: lead,
              below: (grip) => WaitsToBeKept(
                waiting,
                widget.memory,
                count: _counted('waiting'),
                grip: grip,
                open: _item,
                onAll: () => _show('waiting'),
              ),
            ),
          // The lead has said that nothing is kept: what was kept before is still asked for.
          if (!isBare || _stand != 'holds') _list(strings) else ScopeLine(_standing(strings)),
          _elsewhere(strings),
        ],
      ),
    );
  }

  /// Which of them are listed: those in use, unless something else is asked for.
  List<Widget> _standing(Strings strings) {
    String word(String key) => memorySay(strings, 'list.$key');

    return [
      ScopePick(
        label: word('stand'),
        value: word('stands.$_stand'),
        onClear: _stand == 'holds' ? null : () => setState(() => _stand = 'holds'),
        onTap: () => openSheet<void>(
          context,
          title: word('stand'),
          fits: true,
          builder: (sheet) => Choices<String>(
            choices: [for (final one in itemStands) (one, word('stands.$one'), null)],
            chosen: _stand,
            onChoose: (stand) {
              Navigator.of(sheet).pop();
              setState(() => _stand = stand);
            },
          ),
        ),
      ),
      if (_layer case final layer?)
        ScopePick(
          label: word('layer'),
          value: memorySay(strings, 'layers.names.$layer'),
          onClear: () => setState(() => _layer = null),
          onTap: () => setState(() => _layer = null),
        ),
    ];
  }

  Widget _list(Strings strings) {
    String word(String key) => memorySay(strings, 'list.$key');
    final (departments, employees) = (
      _choices(strings, 'departments'),
      _choices(strings, 'employees'),
    );

    return CenterList(
      // Another stand or layer is another list, whose words begin anew.
      key: ValueKey('$_stand $_layer'),
      title: '',
      scope: _standing(strings),
      // How many are in use is the figure of the lead.
      counted: (context, total) => _stand == 'holds' && total == _counted('holds')
          ? null
          : strings.plural('list.count', total),
      search: word('find'),
      start: widget.start,
      isNarrowed: _layer != null,
      filters: [
        FormAsk.choice('kind', word('kind'), among(strings, 'kind', itemKinds)),
        if (departments.isNotEmpty)
          FormAsk.choice('department_id', word('department'), departments),
        if (employees.isNotEmpty) FormAsk.choice('deployment_id', word('employee'), employees),
      ],
      ask: (filters, page) async =>
          (filters.isEmpty && page == 1 && _layer == null ? widget.seen.take(_stand) : null) ??
          await widget.memory.kept({
            ...filters,
            'layer': ?_layer,
            if (_stand != 'holds') 'view': _stand,
          }, page),
      none: (_, {required isNarrowed}) => word(isNarrowed ? 'noneSo' : 'none.$_stand'),
      // Not every record that could be late, or could hold the word, was looked through.
      notes: (answer) => [
        if (mapOf(answer['meta'])['is_whole'] == false)
          word(_stand == 'outdated' ? 'notWhole' : 'notAllFound'),
      ],
      row: (item) => _row(item, isPlaced: false),
      together: (rows, _) => _byWhom(strings, rows),
    );
  }

  Widget _row(Json item, {required bool isPlaced}) => KnowledgeRow(
    item,
    isPlaced: isPlaced,
    isStated: !const {'holds', 'outdated', 'waiting'}.contains(_stand),
    onTap: _item(item['id']),
  );

  /// Under whose they are, those of everybody first.
  Widget _byWhom(Strings strings, List<Json> rows) {
    final groups = <String, List<Json>>{};
    for (final layer in [...keptLayers, null]) {
      for (final one in rows) {
        if (layer == null ? !keptLayers.contains(one['layer']) : one['layer'] == layer) {
          (groups[placeOfItem(strings, one)] ??= []).add(one);
        }
      }
    }
    final isPersonSaid = rows.any((one) => one['source'] == null && one['authority'] == 'person');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final (at, MapEntry(key: name, value: its)) in groups.entries.indexed)
          RowPanel(
            title: name,
            foot: isPersonSaid && at == groups.length - 1
                ? ProseText(
                    memorySay(strings, 'list.personSaid'),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  )
                : null,
            children: [for (final one in its) _row(one, isPlaced: true)],
          ),
      ],
    );
  }

  /// The two that are no office's lead to their own pages.
  Widget _elsewhere(Strings strings) {
    String word(String key) => memorySay(strings, 'layers.$key');
    final ways = [
      for (final (layer, page, sign) in const [
        ('person', '/workforce/preferences', Signs.personCheck),
        ('public', '/workforce/public-knowledge', Signs.people),
      ])
        if (_to(page) case final open?)
          EntryRow(
            lead: SignMark(sign),
            name: word('names.$layer'),
            about: word('says.$layer'),
            goesOn: true,
            onTap: open,
          ),
    ];

    return ways.isEmpty
        ? const SizedBox.shrink()
        : RowPanel(title: word('elsewhere'), children: ways);
  }

  Widget _reads(Strings strings) {
    String word(String key) => memorySay(strings, 'reads.$key');
    final of = widget.start['knowledge_id'];

    return CenterList(
      title: '',
      filters: [
        FormAsk.choice(
          'purpose',
          word('purpose'),
          among(strings, 'reads.purposes', const ['recall', 'search', 'opened', 'preview']),
          hint: word('everyPurpose'),
        ),
        if (_choices(strings, 'employees') case final employees when employees.isNotEmpty)
          FormAsk.choice('deployment_id', word('employee'), employees, hint: word('everyEmployee')),
      ],
      ask: (filters, page) => widget.memory.reads({...filters, 'knowledge_id': ?of}, page),
      none: (_, {required isNarrowed}) =>
          isNarrowed ? memorySay(strings, 'list.noneSo') : word('none'),
      row: (one) => ReadsByDay([one], open: _item),
      leadsOverNone: true,
      leads: (context, rows, about) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Tile(
            rank: Rank.lead,
            title: memorySay(strings, 'parts.reads'),
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Digits(
                      Decimal.tryParse('${about.meta['total'] ?? rows.length}'),
                      style: FigureSize.hero.style(context),
                    ),
                  ),
                  ProseText(
                    [word('subtitle'), if (of != null) word('only')].join(' '),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                ],
              ),
            ),
          ),
          about.line(isCounted: false),
          ReadsByDay(rows, open: _item),
        ],
      ),
    );
  }

  Widget _terms(Strings strings) => AsyncSection<List<Json>>(
    called: memorySay(strings, 'parts.terms'),
    load: widget.memory.terms,
    rows: 7,
    panel: true,
    builder: (context, terms) => TermsDrawn(
      terms,
      changeOf: (one) => _may.contains('agree_on_terms') ? _change(strings, one) : null,
    ),
  );

  PageAct _change(Strings strings, Json one) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'terms.$key', args);

    return askAct(
      word('change'),
      title: word('title', {'kind': memoryWord(strings, 'kind', one['kind'])}),
      body: word('body'),
      held: {
        'by_rule': one['by_rule'] == true,
        'stays_days': one['stays_days']?.toString(),
        'forget_after_days': one['forget_after_days']?.toString(),
      },
      asks: () async =>
          (_) => [
            if (one['may_be_by_rule'] == true)
              FormAsk.yes('by_rule', word('byRuleField'), hint: word('byRuleHint')),
            FormAsk.words('stays_days', word('staysField'), hint: word('staysHint'), number: true),
            FormAsk.words(
              'forget_after_days',
              word('forgetField'),
              hint: word('forgetHint'),
              number: true,
            ),
          ],
      send: (answers) => widget.memory.agree({
        'kind': one['kind'],
        'by_rule': answers['by_rule'] == true,
        // What cannot be read as a number goes as it was typed, and is refused.
        for (final key in const ['stays_days', 'forget_after_days'])
          key: switch (answers[key]) {
            final Object typed => int.tryParse('$typed') ?? typed,
            null => null,
          },
      }),
      done: word('saved'),
    );
  }
}
