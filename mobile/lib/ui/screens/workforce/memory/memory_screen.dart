/// What this office remembers: what is kept, what is known about a question, what would be told of it, who read
/// what, and how long each kind stays.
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
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart' show momentOf;
import '../studio/step_asks.dart' show ownWords;
import '../studio/studio_parts.dart' show wayTo;
import '../workforce_page.dart';
import 'known_part.dart';
import 'memory_acts.dart';
import 'memory_words.dart';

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
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final memory = MemoryRepository(subject.desk);

      return [
        // Which parts are open to this reader, and what there is to choose from, comes with the list.
        AsyncSection<Json>(
          load: () async => mapOf((await memory.kept(const {}, 1))['meta']),
          rows: 6,
          panel: true,
          builder: (context, meta) => _Memory(
            memory,
            meta: meta,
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

class _Memory extends StatefulWidget {
  const _Memory(
    this.memory, {
    required this.meta,
    required this.office,
    required this.foot,
    required this.auth,
    required this.filters,
    required this.start,
  });

  final MemoryRepository memory;

  /// `{counts, departments, employees, may}`.
  final Json meta;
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
          'known' => KnownPart(widget.memory, auth: widget.auth, filters: widget.filters),
          'preview' => PreviewPart(
            widget.memory,
            employees: rowsOf(widget.meta['employees']),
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

  Widget _kept(Strings strings) {
    String word(String key) => memorySay(strings, 'list.$key');
    final (departments, employees) = (
      _choices(strings, 'departments'),
      _choices(strings, 'employees'),
    );

    return SaysItsActs(
      widget.foot,
      acts: [if (_may.contains('propose')) addAct(strings, widget.memory, widget.meta)],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          _layers(strings),
          CenterTabs(
            tabs: [for (final one in itemStands) (one, word('stands.$one'))],
            value: _stand,
            onChanged: (stand) => setState(() => _stand = stand),
          ),
          CenterList(
            // Another stand or layer is another list, whose words begin anew.
            key: ValueKey('$_stand $_layer'),
            title: _layer == null ? word('title') : memorySay(strings, 'layers.names.$_layer'),
            search: word('find'),
            start: widget.start,
            isNarrowed: _layer != null,
            filters: [
              FormAsk.choice('kind', word('kind'), among(strings, 'kind', itemKinds)),
              if (departments.isNotEmpty)
                FormAsk.choice('department_id', word('department'), departments),
              if (employees.isNotEmpty)
                FormAsk.choice('deployment_id', word('employee'), employees),
            ],
            ask: (filters, page) => widget.memory.kept({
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
            row: (item) => KnowledgeRow(
              item,
              isStated: !const {'holds', 'outdated'}.contains(_stand),
              onTap: _item(item['id']),
            ),
          ),
        ],
      ),
    );
  }

  /// Each layer with how much holds in it and what waits there. The two that are no office's lead to their
  /// own pages.
  Widget _layers(Strings strings) {
    final counts = mapOf(widget.meta['counts']);
    int of(String what, String layer) => (mapOf(counts[what])[layer] as num? ?? 0).toInt();
    String word(String key) => memorySay(strings, 'layers.$key');

    return RowsCard(
      title: word('title'),
      rows: [
        for (final layer in keptLayers)
          Semantics(
            selected: _layer == layer,
            child: RowTile(
              title: word('names.$layer'),
              lines: [
                word('says.$layer'),
                [
                  strings.plural('workforce.memory.layers.holds', of('holds', layer)),
                  if (of('waiting', layer) > 0)
                    strings.plural('workforce.memory.layers.waiting', of('waiting', layer)),
                ].join(strings.isArabic ? '، ' : ', '),
              ],
              onTap: () => setState(() => _layer = _layer == layer ? null : layer),
            ),
          ),
        for (final (layer, page) in const [
          ('person', '/workforce/preferences'),
          ('public', '/workforce/public-knowledge'),
        ])
          if (_to(page) case final open?)
            RowTile(title: word('names.$layer'), lines: [word('says.$layer')], onTap: open),
      ],
      foot: [
        if (_layer != null)
          LinkLine(memorySay(strings, 'list.showAll'), () => setState(() => _layer = null)),
      ],
    );
  }

  Widget _reads(Strings strings) {
    String word(String key) => memorySay(strings, 'reads.$key');
    final of = widget.start['knowledge_id'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        QuietLine(word('subtitle')),
        if (of != null) QuietLine(word('only')),
        CenterList(
          title: memorySay(strings, 'parts.reads'),
          filters: [
            FormAsk.choice(
              'purpose',
              word('purpose'),
              among(strings, 'reads.purposes', const ['recall', 'search', 'opened', 'preview']),
            ),
            if (_choices(strings, 'employees') case final employees when employees.isNotEmpty)
              FormAsk.choice('deployment_id', word('employee'), employees),
          ],
          ask: (filters, page) => widget.memory.reads({...filters, 'knowledge_id': ?of}, page),
          none: (_, {required isNarrowed}) =>
              isNarrowed ? memorySay(strings, 'list.noneSo') : word('none'),
          row: (one) => _read(strings, one),
        ),
      ],
    );
  }

  Widget _read(Strings strings, Json one) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'reads.$key', args);
    final items = rowsOf(one['items']);
    // What came from a record is no item of the memory, and what stays closed is told by its number alone.
    final others = {
      'records': items.where((item) => item['kind'] != 'knowledge').length,
      'closed': items.where((item) => item['kind'] == 'knowledge' && item['id'] == null).length,
    };
    final through = mapOrNull(one['through']);

    return RowTile(
      title: switch (one['about']) {
        final String about => isolated(about),
        _ => word('noQuestion'),
      },
      lines: [
        [
          word('purposes.${one['purpose']}'),
          isolated('${mapOf(one['by'])['name'] ?? memorySay(strings, 'item.nobody')}'),
          if (through != null)
            word('through', {'name': isolated(ownWords(strings, through) ?? '')}),
          momentOf(context, one['at']),
        ].join(strings.isArabic ? '، ' : ', '),
        for (final MapEntry(:key, :value) in others.entries)
          if (value > 0) strings.plural('workforce.memory.reads.$key', value),
        if (items.isEmpty) word('nothing'),
      ],
      children: [
        for (final item in items)
          if (item['about'] case final String about)
            switch (_item(item['id'])) {
              final open? => LinkLine(isolated(about), open),
              _ => Text(isolated(about)),
            },
      ],
    );
  }

  Widget _terms(Strings strings) {
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'terms.$key', args);
    final agrees = _may.contains('agree_on_terms');
    String days(Object? n, String none) =>
        n is num ? strings.plural('workforce.memory.terms.days', n.toInt()) : word(none);

    return AsyncSection<List<Json>>(
      load: widget.memory.terms,
      rows: 7,
      panel: true,
      builder: (context, terms) => RowsCard(
        title: memorySay(strings, 'parts.terms'),
        note: word('subtitle'),
        rows: [
          for (final one in terms)
            RowTile(
              title: memoryWord(strings, 'kind', one['kind']),
              acts: [if (agrees) _change(strings, one)],
              children: [
                FactRow(
                  word('byRule'),
                  value: word(
                    one['may_be_by_rule'] != true
                        ? 'never'
                        : one['by_rule'] == true
                        ? 'yes'
                        : 'no',
                  ),
                ),
                FactRow(word('stays'), value: days(one['stays_days'], 'noEnd')),
                FactRow(word('forget'), value: days(one['forget_after_days'], 'noForget')),
              ],
            ),
        ],
      ),
    );
  }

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
