/// What leads a page told by the server, what waits on it and what is told after both. The phone's part of
/// `resources/js/lib/enterprise/composition.js`, with the views settled there (`matters.js`). Nothing is worked out:
/// a figure is only ever placed.
library;

import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../theme/hues.dart' show Spectrum;
import '../../../../theme/tokens.dart' show HueStep;

/// Where the order of the server's figures does not say it by itself: the figure that leads, the one that waits for
/// somebody, and the table whose first row, or first row of a tone, is that matter by name.
/// [by] is the column of the register that answers, row by row, where nothing may be added up.
typedef Hint = ({String? lead, String? signal, String? waits, String? tone, String? by});

Hint _hint({String? lead, String? signal, String? waits, String? tone, String? by}) =>
    (lead: lead, signal: signal, waits: waits, tone: tone, by: by);

final _hints = <String, Hint>{
  'tower.alerts': _hint(lead: 'open', signal: 'critical', waits: 'alerts', tone: 'act'),
  'tower.risks': _hint(waits: 'grave', tone: 'act', by: 'critical'),
  'tower.targets': _hint(lead: 'good', signal: 'bad', waits: 'results', tone: 'act'),
  'integrations.connected': _hint(lead: 'well', signal: 'to_do', waits: 'to_do'),
  'integrations.sources_today': _hint(
    lead: 'old',
    signal: 'never',
    waits: 'sources',
    tone: 'unknown',
  ),
  'data.trust': _hint(lead: 'below'),
  // What advertising brought is what is left once it is paid: the end of the way the money falls.
  'marketing.overview': _hint(lead: 'left'),
  'marketing.budget': _hint(signal: 'left'),
  'marketing.campaigns': _hint(waits: 'changed'),
  'marketing.creatives': _hint(waits: 'tired', tone: 'watch'),
  'marketing.seasons': _hint(waits: 'coming'),
  'marketing.funnel': _hint(lead: 'store_order_count'),
  'marketing.customers': _hint(lead: 'new'),
  'commerce.audit': _hint(lead: 'open', signal: 'wrong', waits: 'findings', tone: 'act'),
  // Which channel leaves more is asked, and not which sells more.
  'commerce.channels': _hint(lead: 'left'),
  'commerce.catalogue': _hint(lead: 'whole', waits: 'gap_articles'),
  'commerce.marketplaces': _hint(lead: 'settled'),
  'treasury.outlook': _hint(waits: 'outlooks', tone: 'watch'),
  'treasury.position': _hint(waits: 'companies', tone: 'act'),
  'treasury.payouts': _hint(lead: 'payouts_coming'),
  'treasury.movements': _hint(lead: 'bank_net'),
  'treasury.refunds': _hint(signal: 'disputes_waiting'),
  'treasury.committed': _hint(waits: 'commitments', by: 'late'),
  'treasury.plan': _hint(waits: 'plans', tone: 'watch'),
  'treasury.leaks': _hint(lead: 'settled', waits: 'one_by_one'),
  'supply.overview': _hint(lead: 'late'),
  'supply.buying': _hint(lead: 'dearer'),
  'supply.consignments': _hint(lead: 'on_the_way'),
  'supply.stores': _hint(lead: 'on_hand'),
  'supply.suppliers': _hint(lead: 'in_time'),
  'technology.projects': _hint(lead: 'uptime'),
  'technology.clouds': _hint(lead: 'cost', waits: 'idle'),
  'technology.licences': _hint(lead: 'seats_used'),
  'technology.services': _hint(lead: 'uptime'),
  'excellence.plans': _hint(waits: 'plans', tone: 'watch'),
  'excellence.hangs_on': _hint(lead: 'most_by_one', waits: 'weak'),
  'excellence.continuity': _hint(lead: 'never_tried', signal: 'without', waits: 'without'),
  'excellence.procedures': _hint(
    lead: 'in_force',
    signal: 'waiting',
    waits: 'procedures',
    tone: 'watch',
  ),
  'excellence.recurring': _hint(waits: 'renewals', tone: 'watch'),
  'excellence.unused': _hint(waits: 'unused'),
};

/// The colour a figure is told in, by its key. One nobody named takes teal, the colour of the centre.
final _matters = <(HueStep Function(Spectrum hues), RegExp)>[
  // What nobody knows is neither good nor bad.
  ((hues) => hues.mute, RegExp(r'^unknown$')),
  ((hues) => hues.sky, RegExp(r'way$|^way|transit|customs|_days$|^median|^usual|^mostly|days$')),
  (
    (hues) => hues.coral,
    RegExp(
      r'late|spend|cost|fee|lost|expired|wrong|critical|tied|refund|given|risk|^down|failed|dearer|paid_from|errors|'
      r'cancel|return|under|missing|unused|taken|billed|churn|could_save|outside|damaged|a_month|dispute|^below|'
      r'^back$|charged|^to_do$|^bad$|^high$|waiting',
    ),
  ),
  (
    (hues) => hues.orchid,
    RegExp(r'customer|people|seats|subscriber|employee|again|^cases|nobody|requests'),
  ),
  (
    (hues) => hues.azure,
    RegExp(
      r'received|settled|collected|handed|^free|opening|cash|bank|recovered|payout|cod_|captured|closing',
    ),
  ),
  (
    (hues) => hues.violet,
    RegExp(
      r'sales|claimed|sold|^left|leaves|profit|monthly|yearly|price|margin|kept|worth|commerce|finance|needed',
    ),
  ),
  (
    (hues) => hues.amber,
    RegExp(
      r'piece|stock|goods|article|lot|stores|listed|on_hand|left_over|runs_out|soon|landed|live|value|open',
    ),
  ),
];

HueStep Function(Spectrum hues) hueOfFigure(String key) =>
    _matters.where((one) => one.$2.hasMatch(key)).firstOrNull?.$1 ?? (hues) => hues.teal;

/// What is called `passed` is, counted, how many went over their limit, and as a share how much came through.
HueStep Function(Spectrum hues) hueOfTile(TileOf tile) =>
    tile.key == 'passed' && _unitOf(tile.value) != 'percent'
    ? (hues) => hues.coral
    : hueOfFigure(tile.key);

/// The colours of figures beside each other: no two neighbours share one.
List<HueStep Function(Spectrum hues)> huesOf(Iterable<TileOf> tiles) {
  final others = <HueStep Function(Spectrum hues)>[
    (hues) => hues.teal,
    (hues) => hues.azure,
    (hues) => hues.violet,
  ];
  String? taken;

  return [
    for (final tile in tiles)
      () {
        final own = _matters.indexWhere((one) => one.$2.hasMatch(tile.key));
        final isTaken = taken == '$own';
        taken = '$own';

        return isTaken ? others[own < 0 ? 1 : 0] : hueOfTile(tile);
      }(),
  ];
}

/// What one of many is worth has no place on the scale of all of them, nor has the number of stores beside the
/// pieces that lie in them.
final _ofOne = RegExp(r'average|_per_|^per_|each|of_one|a_day|^stores$');

bool isTold(Metric one) => one.isAvailable || one.isRange;

Object? _unitOf(Metric one) => one.currency ?? one.meta['unit'];

/// How a row stands: its own tone, or that of the state it is told with.
String? toneOfRow(TableBlock table, RowOf row) =>
    row.tone ??
    [
      for (final column in table.columns)
        if (column.type == 'state') ?mapOf(row.cells[column.key])['tone'] as String?,
    ].firstOrNull;

class Opening {
  const Opening._({
    this.figures,
    this.lead,
    this.isEnd = false,
    this.alike = const [],
    this.others = const [],
    this.unknown = const [],
    this.course,
    this.beside,
    this.register,
    this.by,
    this.said,
    this.signal,
    this.matter,
    this.sentence,
    this.way,
    required this.rest,
  });

  final FiguresBlock? figures;

  /// The figure that answers. Null where a register or a sentence does, or where none is known.
  final TileOf? lead;

  /// The lead is what a way from one amount to another ends with, and none of [figures]: it has its own name alone.
  final bool isEnd;

  /// Those counted in the same measure, drawn beside the lead on one scale.
  final List<TileOf> alike;
  final List<TileOf> others;
  final List<TileOf> unknown;

  /// The days the lead comes from or goes to, drawn under it where nothing is counted beside it.
  final CourseBlock? course;

  /// One question and the answer of each that is laid beside the others, where that is what the page is asked for.
  final (BesideBlock, QuestionOf)? beside;
  final TableBlock? register;

  /// The column of the register that is the answer, with the rows that have something in it. Without it the register
  /// leads with how many it holds.
  final (ColumnOf, List<RowOf>)? by;
  final SaidBlock? said;

  /// How many wait, the first of them by name, or the sentence that says what is to be looked at.
  final TileOf? signal;
  final (TableBlock, RowOf)? matter;
  final (SaidBlock, SentenceOf)? sentence;

  /// The first step, where nothing is known yet.
  final (LeadsBlock, LeadOf)? way;

  /// What is read after it, in the order of the server.
  final List<ViewBlock> rest;

  bool get waits => signal != null || matter != null || sentence != null || way != null;

  /// Nothing of its figures is known, and nothing else answers: then they lead, each over an empty place.
  bool get isOfUnknown =>
      lead == null && figures != null && register == null && beside == null && said == null;

  /// What is said of a part all of which was told above, so that no part of it is left to say it.
  Told? saysOf(ViewBlock? block) =>
      block == null || rest.any((one) => one.key == block.key) ? null : block.says;
}

/// Null where nothing of the page can lead it, and its parts stand as they came. [mayOpen] says of an address whether it
/// is this reader's: a first step that is not theirs is none.
Opening? openingOf(ViewAnswer told, {required bool Function(String? link) mayOpen}) {
  final blocks = _spoken(told);
  if (blocks.isEmpty) return null;
  final hint = _hints[told.view.key] ?? _hint();
  final figures = blocks
      .take(3)
      .whereType<FiguresBlock>()
      .where((one) => !one.holdsNothing)
      .firstOrNull;
  final first = blocks.first;
  final beside = first is BesideBlock ? _besideOf(first, hint) : null;
  // Several sentences are a list and lead nothing: the register they were read out of does, and the first of them
  // waits.
  final register = switch (first) {
    TableBlock() when first.rows.isNotEmpty => first,
    SaidBlock() when first.sentences.length > 1 =>
      blocks.whereType<TableBlock>().where((one) => one.rows.isNotEmpty).firstOrNull,
    _ => null,
  };
  final known = [...?figures?.tiles.where((one) => isTold(one.value))];
  final said = first is SaidBlock && !first.holdsNothing ? first : null;
  if (figures == null && register == null && said == null && beside == null) return null;

  // Steps end in the figure they were taken for, and the page may ask for that one.
  final way = known.any((one) => one.key == hint.lead)
      ? null
      : blocks
            .whereType<StepsBlock>()
            .where((one) => one.key == hint.lead && isTold(one.lines.last.value))
            .firstOrNull;
  final end = way == null ? null : TileOf({...mapOf(way.raw['to']), 'key': way.key});
  final begin = way == null ? null : TileOf({...mapOf(way.raw['from']), 'key': 'from'});

  final opensOnRows =
      beside == null &&
      end == null &&
      register != null &&
      !known.any((one) => one.key == hint.lead);
  // Its days are drawn though their sum is not known: then it leads with them, and no nought beside it does.
  final days = blocks.whereType<CourseBlock>().where((one) => !one.holdsNothing).firstOrNull;
  final asked = figures?.tiles.where((one) => one.key == hint.lead).firstOrNull;
  final lead = opensOnRows || beside != null
      ? null
      : end ??
            known.where((one) => one.key == hint.lead).firstOrNull ??
            known.where((one) => (placeOf(one.value) ?? 1) != 0).firstOrNull ??
            (known.isEmpty || days == null ? null : asked) ??
            known.firstOrNull;
  final leadsBySaid = lead == null && !opensOnRows && figures == null && beside == null;

  final matter = _matterOf(blocks, hint, opensOnRows ? register : null);
  final numbered = known
      .where((one) => one.key == hint.signal && one != lead && (placeOf(one.value) ?? 0) > 0)
      .firstOrNull;
  final (SaidBlock, SentenceOf)? sentence = matter != null
      ? null
      : [
          for (final block in blocks.whereType<SaidBlock>())
            if (!(leadsBySaid && block == said))
              for (final one in block.sentences)
                if (one.link != null && (one.tone == 'act' || one.tone == 'watch')) (block, one),
        ].firstOrNull;
  // A number nobody can go on from, and that names nobody, is one of the figures and no piece of its own.
  final signal = matter == null && sentence == null && numbered?.link == null ? null : numbered;
  final ways = lead == null && beside == null && !opensOnRows && matter == null && sentence == null
      ? [
          for (final block in blocks.whereType<LeadsBlock>())
            for (final one in block.leads)
              if (mayOpen(one.link)) (block, one),
        ].firstOrNull
      : null;

  final left = known.where((one) => one != lead && one != signal).toList();
  final isAlike = lead != null && !lead.value.isRange && (placeOf(lead.value) ?? -1) >= 0;
  final alike = [
    if (isAlike && _unitOf(lead.value) != 'percent')
      for (final one in [?begin, ...left])
        if (!one.value.isRange &&
            !_ofOne.hasMatch(one.key) &&
            _unitOf(one.value) == _unitOf(lead.value) &&
            (placeOf(one.value) ?? -1) >= 0)
          one,
  ];
  // Three beside it are read at a glance, those that hold something first; what waits stays in the first window.
  if (alike.length > 3) {
    final first = [
      ...alike.where((one) => placeOf(one.value)! > 0),
      ...alike.where((one) => placeOf(one.value)! == 0),
    ].take(3).toSet();
    alike.removeWhere((one) => !first.contains(one));
  }
  // One beside it is no scale.
  final drawn = alike.length > 1 && alike.any((one) => placeOf(one.value)! > 0)
      ? alike
      : <TileOf>[];

  final course = lead == null || drawn.isNotEmpty ? null : days;

  return Opening._(
    figures: figures,
    course: course,
    lead: lead,
    isEnd: end != null,
    alike: drawn,
    others: [
      for (final one in left)
        if (!drawn.contains(one)) one,
    ],
    unknown: [...?figures?.tiles.where((one) => one != lead && !isTold(one.value))],
    beside: beside,
    register: opensOnRows ? register : null,
    by: opensOnRows && hint.by != null ? _byOf(register, hint.by!) : null,
    said: leadsBySaid ? said : null,
    signal: signal,
    matter: matter,
    sentence: sentence,
    way: ways,
    rest: [
      for (final block in blocks)
        if (block == figures || block == course || (leadsBySaid && block == said))
          ...const <ViewBlock>[]
        else if (block == beside?.$1)
          ?_unasked(beside!.$1, hint)
        else if (block == matter?.$1)
          ?_without(matter!.$1, matter.$2)
        else if (block == sentence?.$1)
          ?_unsaid(sentence!.$1, sentence.$2)
        else if (block == ways?.$1)
          ?_unled(ways!.$1, ways.$2, mayOpen)
        else
          block,
    ],
  );
}

/// The parts of the page. Where it has none but ways on, what it says it does not know speaks first.
List<ViewBlock> _spoken(ViewAnswer told) {
  final gap = told.gaps.firstOrNull;
  if (gap == null || told.blocks.any((one) => one is! LeadsBlock)) return told.blocks;

  return [
    SaidBlock({
      'kind': 'said',
      'key': 'nothing_yet',
      'title': {'text': told.view.title.en, 'text_ar': told.view.title.ar},
      'sentences': [
        {
          'said': {'text': gap.en, 'text_ar': gap.ar},
        },
      ],
    }),
    ...told.blocks,
  ];
}

/// The question the page is asked for, where two or more answer it in one measure.
(BesideBlock, QuestionOf)? _besideOf(BesideBlock block, Hint hint) {
  final at = listOf(block.raw['questions']).indexWhere((one) => mapOf(one)['key'] == hint.lead);
  if (at < 0 || at >= block.questions.length) return null;
  final question = block.questions[at];
  final known = [
    for (final one in block.things)
      if (question.values[one.key] case final value?
          when value.isAvailable && (placeOf(value) ?? -1) >= 0)
        value,
  ];

  return known.length < 2 || known.map(_unitOf).toSet().length > 1 ? null : (block, question);
}

/// Null where the whole register is not here, or where nothing stands in the column.
(ColumnOf, List<RowOf>)? _byOf(TableBlock table, String key) {
  final column = table.columns.where((one) => one.key == key).firstOrNull;
  if (column == null || table.pages > 1) return null;
  final rows = [
    for (final row in table.rows)
      if (figureOf(row.cells[key]) case final value? when (placeOf(value) ?? 0) > 0) row,
  ];

  return rows.isEmpty ? null : (column, rows);
}

/// What is laid beside each other without the question that was answered above it.
BesideBlock? _unasked(BesideBlock block, Hint hint) {
  final rows = listOf(block.raw['questions']);

  return rows.length < 2
      ? null
      : BesideBlock({
          ...block.raw,
          'questions': [
            for (final one in rows)
              if (mapOf(one)['key'] != hint.lead) one,
          ],
        });
}

(TableBlock, RowOf)? _matterOf(List<ViewBlock> blocks, Hint hint, TableBlock? register) {
  final named = blocks.whereType<TableBlock>().where((one) => one.key == hint.waits).firstOrNull;
  final table = named ?? register;
  // Further on in a register what waits is not the first of it any more.
  if (table == null || table.page > 1) return null;
  final tone = named == null ? 'act' : hint.tone;
  final row = tone == null
      ? table.rows.firstOrNull
      : table.rows.where((one) => toneOfRow(table, one) == tone).firstOrNull;

  return row == null ? null : (table, row);
}

/// The table without the row that was told above it.
TableBlock? _without(TableBlock table, RowOf row) => table.rows.length < 2 && table.pages < 2
    ? null
    : TableBlock({
        ...table.raw,
        'rows': [
          for (final one in listOf(table.raw['rows']))
            if ('${mapOf(one)['key']}' != row.key) one,
        ],
      });

SaidBlock? _unsaid(SaidBlock block, SentenceOf told) {
  final rows = listOf(block.raw['sentences']);
  final at = block.sentences.indexOf(told);

  return rows.length < 2
      ? null
      : SaidBlock({
          ...block.raw,
          'sentences': [
            for (final (index, one) in rows.indexed)
              if (index != at) one,
          ],
        });
}

/// The other ways on. Where none of them is this reader's there is nothing beneath: it would say that there is no way at
/// all, under the one that was just shown.
LeadsBlock? _unled(LeadsBlock block, LeadOf told, bool Function(String? link) mayOpen) {
  final rows = listOf(block.raw['leads']);
  final at = block.leads.indexOf(told);

  return !block.leads.any((one) => one != told && mayOpen(one.link))
      ? null
      : LeadsBlock({
          ...block.raw,
          'leads': [
            for (final (index, one) in rows.indexed)
              if (index != at) one,
          ],
        });
}
