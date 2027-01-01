/// A page of the connectivity center as the server tells it: what was asked, how far the answer can be believed, and
/// its parts, each of one of sixteen kinds (`Enterprise\Views\Blocks` on the server).
///
/// Strict where a wrong value would show a wrong amount: a figure that does not read as one is not shown, and says
/// so. Forgiving where a newer server says more than this app knows: a part of an unknown kind is an [UnknownBlock],
/// and one that cannot be read harms itself alone.
library;

import 'dart:math' show max;

import '../l10n/enterprise/ground_phone.dart';
import '../l10n/strings.dart';
import 'json.dart';
import 'metric.dart';
import 'papers.dart' show Json, inLanguage;

/// Words in both languages, or a name that is the same in each.
class Told {
  const Told(this.en, this.ar, {this.isName = false});

  final String? en;
  final String? ar;

  /// A name somebody gave, which keeps its own direction in a sentence of the other language.
  final bool isName;

  static Told? from(Object? raw) => switch (raw) {
    final String name when name.isNotEmpty => Told(name, name, isName: true),
    {'text': final String text} => Told(text, _wordsOf(raw['text_ar'])),
    {'en': final String text} => Told(text, _wordsOf(raw['ar'])),
    _ => null,
  };

  static String? _wordsOf(Object? raw) => raw is String && raw.isNotEmpty ? raw : null;

  String of(Strings strings) => inLanguage(strings, en, ar) ?? '';
}

/// The units a figure is counted in (`Enterprise\Views\Unit`). An amount has a currency instead, and a number of
/// things has neither.
const _units = {'percent', 'percentage_points', 'times', 'minutes', 'hours', 'days'};
final _written = RegExp(r'^-?\d+(\.\d+)?$');

bool _isFigure(Object? raw, {required bool ofMoney}) => switch (raw) {
  final int _ => true,
  // A fraction that went through a machine number has lost its last places, which no amount may.
  final double value => !ofMoney && value.isFinite,
  final String value => _written.hasMatch(value),
  _ => false,
};

const _unreadWords = 'enterprise.ground.phone.unread';
final _unreadFigure = Metric(
  state: MetricState.unavailable,
  detail: groundPhoneEn[_unreadWords],
  detailAr: groundPhoneAr[_unreadWords],
);

/// A figure of the answer, null where there is none in its place. One in a unit, a currency or a writing this app
/// cannot vouch for is told as missing, for as a bare number it would be a wrong one.
Metric? figureOf(Object? node) {
  if (node == null) return null;
  if (node is! Map) return _unreadFigure;
  final currency = node['currency'];
  final unit = mapOf(node['meta'])['unit'];
  final isKnown =
      (currency == null || (currency is String && currency.isNotEmpty)) &&
      (unit == null || _units.contains(unit)) &&
      (node['decimals'] == null || node['decimals'] is int);
  bool reads(Object? raw) => isKnown && _isFigure(raw, ofMoney: currency != null);

  final isRead = switch (node['state']) {
    'ok' || 'estimated' => reads(node['value']),
    'range' => reads(node['low']) && reads(node['high']),
    'unavailable' => true,
    _ => false,
  };

  return isRead ? Metric.from(node) : _unreadFigure;
}

Metric _figure(Object? node) => figureOf(node) ?? _unreadFigure;

/// Where a figure stands in a picture. This is the one place a figure becomes a machine number, and only to be drawn;
/// one that is not known stands nowhere, and least of all at nought.
double? placeOf(Metric? metric) => metric == null || !metric.isAvailable
    ? null
    : switch (double.tryParse('${metric.raw}')) {
        final double place when place.isFinite => place,
        _ => null,
      };

String _key(Json raw) =>
    raw['key'] is String ? raw['key'] as String : throw const FormatException();
String? _wordOf(Object? raw) => raw is String && raw.isNotEmpty ? raw : null;
List<Json> _rows(Json raw, String name) => switch (raw[name]) {
  final List<dynamic> rows => [
    for (final row in rows) mapOrNull(row) ?? (throw const FormatException()),
  ],
  _ => throw const FormatException(),
};
Told _title(Json raw) => Told.from(raw['title']) ?? const Told(null, null);
int _count(Object? raw) => raw is int ? raw : throw const FormatException();
String? _share(Object? raw) => _isFigure(raw, ofMoney: false) ? '$raw' : null;

/// One part of a page.
sealed class ViewBlock {
  ViewBlock(this.raw)
    : key = '${raw['key'] ?? ''}',
      title = _title(raw),
      says = Told.from(raw['says']);

  final Json raw;
  final String key;
  final Told title;
  final Told? says;

  /// There is nothing in it for what was asked, which is not the same as a figure that is missing.
  bool get holdsNothing => false;

  factory ViewBlock.from(Json raw) {
    try {
      return switch (raw['kind']) {
        'figures' => FiguresBlock(raw),
        'course' => CourseBlock(raw),
        'bars' => BarsBlock(raw),
        'shares' => SharesBlock(raw),
        'steps' => StepsBlock(raw),
        'funnel' => FunnelBlock(raw),
        'table' => TableBlock(raw),
        'cohorts' => CohortsBlock(raw),
        'points' => PointsBlock(raw),
        'paths' => PathsBlock(raw),
        'beside' => BesideBlock(raw),
        'timeline' => TimelineBlock(raw),
        'found' => FoundBlock(raw),
        'said' => SaidBlock(raw),
        'trust' => TrustBlock(raw),
        'leads' => LeadsBlock(raw),
        _ => UnknownBlock(raw),
      };
    } on Object {
      return UnreadBlock(raw);
    }
  }
}

/// A kind this app does not know. Its rows are shown where it has some.
class UnknownBlock extends ViewBlock {
  UnknownBlock(super.raw) : table = _tableIn(raw);

  final TableBlock? table;

  static TableBlock? _tableIn(Json raw) {
    if (raw['columns'] is! List || raw['rows'] is! List) return null;
    try {
      return TableBlock({'page': 1, 'pages': 1, 'all': (raw['rows'] as List).length, ...raw});
    } on Object {
      return null;
    }
  }
}

/// A kind this app knows, in a form it cannot read.
class UnreadBlock extends ViewBlock {
  UnreadBlock(super.raw);
}

class TileOf {
  TileOf(Json raw)
    : key = _wordOf(raw['key']) ?? '',
      title = _title(raw),
      value = _figure(raw['value']),
      before = figureOf(raw['before']),
      change = figureOf(raw['change']),
      isMoreBetter = raw['is_more_better'] is bool ? raw['is_more_better'] as bool : null,
      course = [
        for (final one in listOf(raw['course']))
          _isFigure(one, ofMoney: false) ? double.tryParse('$one') : null,
      ],
      link = _wordOf(raw['link']),
      says = Told.from(raw['says']);

  final String key;
  final Told title;
  final Metric value;
  final Metric? before;
  final Metric? change;
  final bool? isMoreBetter;

  /// Where it stood, to be drawn. A gap stays one.
  final List<double?> course;
  final String? link;
  final Told? says;

  /// Whether the movement is welcome. Null where nobody said which way is better or nothing moved.
  bool? get isWelcome {
    final moved = change?.decimal;
    if (!(change?.isAvailable ?? false) || isMoreBetter == null || moved == null || moved.isZero) {
      return null;
    }

    return !moved.negative == isMoreBetter;
  }
}

class FiguresBlock extends ViewBlock {
  FiguresBlock(super.raw) : tiles = [for (final one in _rows(raw, 'tiles')) TileOf(one)];

  final List<TileOf> tiles;

  @override
  bool get holdsNothing => tiles.isEmpty;
}

typedef LineOf = ({Told title, List<Metric> values});
typedef MarkOf = ({String day, Told said, String? link, int? at});
typedef BandOf = ({String low, String high});

class CourseBlock extends ViewBlock {
  CourseBlock(super.raw)
    : every = '${raw['every']}',
      steps = [for (final one in listOf(raw['steps'])) '$one'],
      lines = [
        for (final one in _rows(raw, 'lines'))
          (title: _title(one), values: [for (final value in listOf(one['values'])) _figure(value)]),
      ],
      band = [
        for (final one in listOf(raw['band']))
          switch (mapOf(one)) {
            {'low': final low, 'high': final high}
                when _isFigure(low, ofMoney: true) && _isFigure(high, ofMoney: true) =>
              (low: '$low', high: '$high'),
            _ => null,
          },
      ] {
    if (lines.any((line) => line.values.length != steps.length)) throw const FormatException();
    marks = [
      for (final one in _rows(raw, 'marks'))
        (
          day: '${one['day']}',
          said: Told.from(one['said']) ?? const Told(null, null),
          link: _wordOf(one['link']),
          at: _stepOf('${one['day']}'),
        ),
    ];
  }

  /// `hour`, `day`, `week`, `month`, `quarter` or `year`.
  final String every;
  final List<String> steps;
  final List<LineOf> lines;
  late final List<MarkOf> marks;

  /// What was expected of the first line, step by step. Empty where nothing was.
  final List<BandOf?> band;

  /// Any figure of it, which says what the whole picture is counted in.
  Metric? get unit =>
      lines.expand((line) => line.values).where((one) => one.isAvailable).firstOrNull;

  /// The step a day lies in: the last one that began by then. None before the first, and none after the last ended.
  int? _stepOf(String day) {
    final at = steps.lastIndexWhere((step) => step.compareTo(day) <= 0);
    if (at < 0) return null;
    final (began, on) = (DateTime.tryParse(steps[at]), DateTime.tryParse(day));
    if (began == null || on == null) return null;
    final longest = switch (every) {
      'hour' || 'day' => 1,
      'week' => 7,
      'month' => 31,
      'quarter' => 92,
      _ => 366,
    };

    return at < steps.length - 1 || on.difference(began).inDays < longest ? at : null;
  }

  @override
  bool get holdsNothing => steps.isEmpty;
}

typedef BarOf = ({Told title, Metric value, Metric? beside, String? link});

class BarsBlock extends ViewBlock {
  BarsBlock(super.raw)
    : measure = Told.from(raw['measure']),
      second = Told.from(raw['second']),
      rest = Told.from(raw['rest']),
      bars = [
        for (final one in _rows(raw, 'bars'))
          (
            title: _title(one),
            value: _figure(one['value']),
            beside: figureOf(one['beside']),
            link: _wordOf(one['link']),
          ),
      ];

  final Told? measure;
  final Told? second;
  final Told? rest;
  final List<BarOf> bars;

  @override
  bool get holdsNothing => bars.isEmpty;
}

typedef PartOf = ({String key, Told title, Metric value, String? share, String? link});

class SharesBlock extends ViewBlock {
  SharesBlock(super.raw)
    : whole = _figure(raw['whole']),
      parts = [
        for (final one in _rows(raw, 'parts'))
          (
            key: _key(one),
            title: _title(one),
            value: _figure(one['value']),
            share: _share(one['share']),
            link: _wordOf(one['link']),
          ),
      ];

  final Metric whole;
  final List<PartOf> parts;

  @override
  bool get holdsNothing => parts.isEmpty;
}

typedef StepOf = ({Told title, Metric value, String? share, String? link, bool isTotal});

class StepsBlock extends ViewBlock {
  StepsBlock(super.raw)
    : lines = [
        _end(raw['from']),
        for (final one in _rows(raw, 'steps'))
          (
            title: _title(one),
            value: _figure(one['value']),
            share: _share(one['share']),
            link: _wordOf(one['link']),
            isTotal: false,
          ),
        _end(raw['to']),
      ];

  /// The amount it begins with, each step with its sign, and the amount it ends with.
  final List<StepOf> lines;

  static StepOf _end(Object? raw) => switch (mapOrNull(raw)) {
    final end? => (
      title: _title(end),
      value: _figure(end['value']),
      share: null,
      link: null,
      isTotal: true,
    ),
    null => throw const FormatException(),
  };

  @override
  bool get holdsNothing => lines.length == 2;
}

typedef StageOf = ({Told title, Metric value, Metric? ofBefore, String? link});

class FunnelBlock extends ViewBlock {
  FunnelBlock(super.raw)
    : stages = [
        for (final one in _rows(raw, 'stages'))
          (
            title: _title(one),
            value: _figure(one['value']),
            ofBefore: figureOf(one['of_before']),
            link: _wordOf(one['link']),
          ),
      ];

  final List<StageOf> stages;

  @override
  bool get holdsNothing => stages.isEmpty;
}

/// What a column holds: `words`, `figure`, `day`, `moment` or `state`. [isMain] is one of the two or three that are
/// read before a row is opened.
typedef ColumnOf = ({String key, Told title, String type, bool isMain, String? sort});
typedef RowOf = ({String key, Json cells, String? link, String? tone});

class TableBlock extends ViewBlock {
  TableBlock(super.raw)
    : columns = [
        for (final one in _rows(raw, 'columns'))
          (
            key: _key(one),
            title: _title(one),
            type: '${one['type']}',
            isMain: one['is_main'] == true,
            sort: _wordOf(one['sort']),
          ),
      ],
      rows = [
        for (final one in _rows(raw, 'rows'))
          (
            key: '${one['key']}',
            cells: mapOf(one['cells']),
            link: _wordOf(one['link']),
            tone: _wordOf(one['tone']),
          ),
      ],
      page = _count(raw['page']),
      pages = _count(raw['pages']),
      // A list that has no pages does not say how many there are: those it holds are all of them.
      all = raw['all'] == null ? _rows(raw, 'rows').length : _count(raw['all']),
      sums = {
        for (final MapEntry(:key, :value) in mapOf(raw['sums']).entries) key: ?figureOf(value),
      } {
    if (columns.isEmpty) throw const FormatException();
  }

  final List<ColumnOf> columns;
  final List<RowOf> rows;
  final int page;
  final int pages;
  final int all;

  /// Only where a sum is true, by the key of its column.
  final Map<String, Metric> sums;

  @override
  bool get holdsNothing => rows.isEmpty && all == 0;
}

typedef CohortOf = ({String began, int number, List<Metric?> values});

class CohortsBlock extends ViewBlock {
  CohortsBlock(super.raw)
    : every = '${raw['every']}',
      after = [for (final one in listOf(raw['after'])) int.parse('$one')],
      rows = [
        for (final one in _rows(raw, 'rows'))
          (
            began: '${one['began']}',
            number: _count(one['number']),
            values: [for (final value in listOf(one['values'])) figureOf(value)],
          ),
      ];

  final String every;

  /// How many steps after the beginning each value stands.
  final List<int> after;

  /// Null in the values is a step that has not come yet.
  final List<CohortOf> rows;

  @override
  bool get holdsNothing => rows.isEmpty;
}

typedef PointOf = ({
  Told title,
  Metric across,
  Metric up,
  Metric? size,
  String? tone,
  String? link,
});

class PointsBlock extends ViewBlock {
  PointsBlock(super.raw)
    : across = Told.from(raw['across']) ?? const Told(null, null),
      up = Told.from(raw['up']) ?? const Told(null, null),
      size = Told.from(raw['size']),
      points = [
        for (final one in _rows(raw, 'points'))
          (
            title: _title(one),
            across: _figure(one['across']),
            up: _figure(one['up']),
            size: figureOf(one['size']),
            tone: _wordOf(one['tone']),
            link: _wordOf(one['link']),
          ),
      ];

  final Told across;
  final Told up;
  final Told? size;
  final List<PointOf> points;

  @override
  bool get holdsNothing => points.isEmpty;
}

typedef ActivityOf = ({String key, Told title, int number, Metric? takes});
typedef WayOf = ({String from, String to, int number, Metric? waits, bool? isPlanned});

class PathsBlock extends ViewBlock {
  PathsBlock(super.raw)
    : activities = [
        for (final one in _rows(raw, 'activities'))
          (
            key: _key(one),
            title: _title(one),
            number: _count(one['number']),
            takes: figureOf(one['takes']),
          ),
      ],
      ways = [
        for (final one in _rows(raw, 'ways'))
          (
            from: '${one['from']}',
            to: '${one['to']}',
            number: _count(one['number']),
            waits: figureOf(one['waits']),
            isPlanned: one['is_planned'] is bool ? one['is_planned'] as bool : null,
          ),
      ];

  final List<ActivityOf> activities;
  final List<WayOf> ways;

  /// How many ways lie before each activity, by its key: two that follow the same one stand side by side. Only ways
  /// that lead on decide it, and one back moves nothing. The web's `layersOf` (`lib/enterprise/layers.js`).
  late final Map<String, int> steps = _stepsOf();

  Map<String, int> _stepsOf() {
    final place = {for (final (at, one) in activities.indexed) one.key: at};
    final steps = {for (final one in activities) one.key: 0};
    // In the order of the server every way on leads to a later one, so one walk is enough.
    for (final one in activities) {
      for (final way in ways) {
        final to = place[way.to];
        if (way.from != one.key || to == null || to <= place[one.key]!) continue;
        steps[way.to] = max(steps[way.to]!, steps[one.key]! + 1);
      }
    }

    return steps;
  }

  @override
  bool get holdsNothing => activities.isEmpty;
}

typedef ThingOf = ({String key, Told title, String? link});
typedef QuestionOf = ({Told title, Map<String, Metric> values, String? better});

class BesideBlock extends ViewBlock {
  BesideBlock(super.raw)
    : things = [
        for (final one in _rows(raw, 'things'))
          (key: _key(one), title: _title(one), link: _wordOf(one['link'])),
      ],
      questions = [
        for (final one in _rows(raw, 'questions'))
          (
            title: _title(one),
            values: {
              for (final MapEntry(:key, :value) in mapOf(one['values']).entries)
                key: ?figureOf(value),
            },
            better: _wordOf(one['better']),
          ),
      ];

  final List<ThingOf> things;
  final List<QuestionOf> questions;

  @override
  bool get holdsNothing => things.isEmpty;
}

typedef EntryOf = ({String at, Told title, Told? says, String? tone, Told? source, String? link});

class TimelineBlock extends ViewBlock {
  TimelineBlock(super.raw)
    : entries = [
        for (final one in _rows(raw, 'entries'))
          (
            at: '${one['at']}',
            title: _title(one),
            says: Told.from(one['says']),
            tone: _wordOf(one['tone']),
            source: Told.from(one['source']),
            link: _wordOf(one['link']),
          ),
      ];

  final List<EntryOf> entries;

  @override
  bool get holdsNothing => entries.isEmpty;
}

typedef FindingOf = ({
  Told title,
  String severity,
  String state,
  String since,
  Metric? value,
  String? link,
});

class FoundBlock extends ViewBlock {
  FoundBlock(super.raw)
    : found = [
        for (final one in _rows(raw, 'found'))
          (
            title: _title(one),
            severity: '${one['severity']}',
            state: '${one['state']}',
            since: '${one['since']}',
            value: figureOf(one['value']),
            link: _wordOf(one['link']),
          ),
      ],
      all = _count(raw['all']);

  /// Nothing open is an answer, and the part says it itself.
  final List<FindingOf> found;
  final int all;
}

typedef SentenceOf = ({Told said, String? tone, String? link});

class SaidBlock extends ViewBlock {
  SaidBlock(super.raw)
    : sentences = [
        for (final one in _rows(raw, 'sentences'))
          (
            said: Told.from(one['said']) ?? const Told(null, null),
            tone: _wordOf(one['tone']),
            link: _wordOf(one['link']),
          ),
      ];

  final List<SentenceOf> sentences;

  @override
  bool get holdsNothing => sentences.isEmpty;
}

/// A source something rests on, and how well it carries it.
class Covered {
  Covered(Json raw)
    : company = raw['company'] is int ? raw['company'] as int : null,
      name = Told.from(raw['name']) ?? const Told(null, null),
      state = '${raw['state']}',
      from = _wordOf(raw['from']),
      to = _wordOf(raw['to']),
      seenAt = _wordOf(raw['seen_at']),
      share = _share(raw['share']),
      why = Told.from(raw['why']);

  final int? company;
  final Told name;
  final String state;
  final String? from;
  final String? to;
  final String? seenAt;
  final String? share;
  final Told? why;
}

class TrustBlock extends ViewBlock {
  TrustBlock(super.raw) : sources = [for (final one in _rows(raw, 'sources')) Covered(one)];

  final List<Covered> sources;

  @override
  bool get holdsNothing => sources.isEmpty;
}

typedef LeadOf = ({Told title, Told? says, String? link});

class LeadsBlock extends ViewBlock {
  LeadsBlock(super.raw)
    : leads = [
        for (final one in _rows(raw, 'leads'))
          (title: _title(one), says: Told.from(one['says']), link: _wordOf(one['link'])),
      ];

  final List<LeadOf> leads;

  @override
  bool get holdsNothing => leads.isEmpty;
}

/// A page as the list of its area names it.
class ViewHead {
  ViewHead(Json raw)
    : key = _key(raw),
      area = '${raw['area']}',
      title = _title(raw),
      about = Told.from(raw['about']),
      filters = {for (final one in listOf(raw['filters'])) '$one'},
      isOfDays = raw['is_of_days'] == true,
      isExported = raw['is_exported'] == true,
      fits = raw['fits'] != false;

  final String key;
  final String area;
  final Told title;
  final Told? about;

  /// What it can be narrowed by.
  final Set<String> filters;
  final bool isOfDays;
  final bool isExported;

  /// Whether it is usual for this kind of business. One that is not can be opened all the same.
  final bool fits;
}

typedef Days = ({String start, String end});
typedef ChoiceOf = ({String value, Told title});

/// A whole answer.
class ViewAnswer {
  ViewAnswer(this.raw)
    : view = ViewHead(mapOf(raw['view'])),
      state = '${raw['state']}',
      asOf = _wordOf(raw['as_of']),
      method = Told.from(raw['method']),
      blocks = [for (final one in _rows(raw, 'blocks')) ViewBlock.from(one)],
      coverage = [for (final one in _rows(raw, 'coverage')) Covered(one)],
      gaps = [for (final one in listOf(raw['gaps'])) ?Told.from(one)],
      withheld = [for (final one in listOf(raw['withheld'])) ?Told.from(one)],
      companies = [for (final one in listOf(mapOf(raw['asked'])['companies'])) mapOf(one)],
      leftOut = [for (final one in listOf(mapOf(raw['asked'])['left_out'])) mapOf(one)],
      days = _daysIn(mapOf(raw['asked'])['days']),
      against = _daysIn(mapOf(raw['asked'])['against']),
      againstIs = _wordOf(mapOf(raw['asked'])['against_is']),
      currency = _wordOf(mapOf(raw['asked'])['currency']),
      taxBasis = '${mapOf(raw['asked'])['tax_basis']}',
      choices = {
        for (final MapEntry(:key, :value) in mapOf(raw['choices']).entries)
          key: [
            for (final one in listOf(value).map(mapOf))
              if (Told.from(one['title']) case final title?)
                (value: '${one['value']}', title: title),
          ],
      };

  final Json raw;
  final ViewHead view;

  /// `ready`, `partial`, `stale`, `empty`, `withheld`, `unavailable`, or one a newer server knows.
  final String state;
  final String? asOf;
  final Told? method;
  final List<ViewBlock> blocks;
  final List<Covered> coverage;
  final List<Told> gaps;
  final List<Told> withheld;
  final List<Json> companies;
  final List<Json> leftOut;
  final Days? days;
  final Days? against;
  final String? againstIs;
  final String? currency;
  final String taxBasis;
  final Map<String, List<ChoiceOf>> choices;

  static Days? _daysIn(Object? raw) => switch (mapOf(raw)) {
    {'start': final String start, 'end': final String end} => (start: start, end: end),
    _ => null,
  };
}
