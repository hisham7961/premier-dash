/// Which model is good enough for which kind of work, drawn: a rail for each kind on one scale, teal from where an
/// answer is good enough, and every model where its right answers put it. What the answer for one kind rests on is
/// told beside it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show amountSaid;
import '../parts/amounts.dart' show CountedDisc;
import '../parts/moments.dart' show dayOf;
import 'quality_words.dart';

String _say(BuildContext context, String key, [Map<String, Object?>? args]) =>
    qualitySay(Strings.of(context), 'models.$key', args);

double? _shareOf(Json model) => double.tryParse('${model['share']}');

bool isGoodEnough(Json model) => mapOf(model['state'])['code'] == 'good_enough';

/// The one that answered most right first; those that were not asked enough last.
List<Json> bestFirst(List<Json> models) =>
    [...models]..sort((one, other) => (_shareOf(other) ?? -1).compareTo(_shareOf(one) ?? -1));

HueStep _hueOf(Spectrum hues, Json model) => switch (mapOf(model['state'])['code']) {
  'good_enough' => hues.teal,
  'not_good_enough' => hues.coral,
  _ => hues.mute,
};

String _named(Strings strings, Json model) => isolated(namedIn(strings, model));

/// The lead: every kind with who is good enough for it, over its rail. A press tells the kind. Where no model is approved
/// the rails say what each kind asks for, and there is nothing to press.
class ModelLevels extends StatelessWidget {
  const ModelLevels(
    this.kinds, {
    super.key,
    this.chosen,
    required this.guarded,
    this.onChoose,
    this.grip,
  });

  /// The lines of `GET quality/models`.
  final List<Json> kinds;
  final String? chosen;

  /// Those that are never handed to a cheaper model.
  final List<Object?> guarded;
  final ValueChanged<String>? onChoose;
  final Cuts? grip;

  static String codeOf(Json one) => '${mapOf(one['kind'])['code']}';

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: _say(context, 'overview'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final hasAny = kinds.any((one) => rowsOf(one['models']).any(isGoodEnough));
        final models = [for (final one in kinds) ...rowsOf(one['models'])];
        final shares = [...models.map(_shareOf).nonNulls];
        final floors = [for (final one in kinds) double.tryParse('${one['floor']}') ?? 100];
        // It begins a step under the lowest that stands on it, so that what lies close together is told apart.
        final from = math.max(
          0.0,
          ([...shares, ...floors].reduce(math.min) / 10).floor() * 10.0 - 10,
        );
        // Whoever was asked about no kind at all stands on no rail, and is named once under them.
        final known = {
          for (final one in models)
            if (one['share'] != null) one['id'],
        };
        final never = {
          for (final one in models)
            if (!known.contains(one['id'])) one['id']: _named(strings, one),
        };
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (!hasAny)
              Text(
                _say(context, models.isEmpty ? 'noneApproved' : 'noneAnywhere'),
                style: FigureSize.high.words(context),
              ),
            if (models.isEmpty) ProseText(_say(context, 'noneMeans'), style: quiet),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in kinds)
                  _Kind(
                    one,
                    from: from,
                    known: known,
                    isChosen: codeOf(one) == chosen,
                    isGuarded: guarded.contains(codeOf(one)),
                    saysWho: hasAny,
                    onTap: onChoose == null ? null : () => onChoose!(codeOf(one)),
                  ),
              ],
            ),
            Wrap(
              spacing: Space.four,
              runSpacing: Space.one,
              children: [
                _Key(
                  _Zone(width: 18, height: 12, color: context.hues.teal.hue),
                  _say(context, 'zone'),
                ),
                if (guarded.isNotEmpty)
                  _Key(
                    Icon(Signs.lock, size: TypeStep.one, color: context.shades.text2),
                    _say(context, 'neverCheaper'),
                  ),
              ],
            ),
            if (never.isEmpty)
              AboveGrip(grip)
            else
              AboveGrip(
                grip,
                child: ProseText(
                  _say(context, 'neverAsked', {
                    'names': formatsOf(context).list([...never.values]),
                  }),
                  style: quiet,
                ),
              ),
          ],
        );
      },
    ),
  );
}

class _Key extends StatelessWidget {
  const _Key(this.mark, this.words);

  final Widget mark;
  final String words;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      mark,
      Flexible(
        child: Text(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ),
    ],
  );
}

/// Where an answer is good enough: from its edge on.
class _Zone extends StatelessWidget {
  const _Zone({this.width, this.height, required this.color});

  final double? width;
  final double? height;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    width: width,
    height: height,
    decoration: BoxDecoration(
      color: color.withValues(alpha: 0.28),
      border: BorderDirectional(start: BorderSide(color: color, width: 2)),
    ),
  );
}

class _Kind extends StatelessWidget {
  const _Kind(
    this.one, {
    required this.from,
    required this.known,
    required this.isChosen,
    required this.isGuarded,
    required this.saysWho,
    required this.onTap,
  });

  final Json one;
  final double from;
  final Set<Object?> known;
  final bool isChosen;
  final bool isGuarded;

  /// Where nobody is good enough for any kind that is said once over them all.
  final bool saysWho;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final models = rowsOf(one['models']);
    final good = [
      for (final model in models)
        if (isGoodEnough(model)) _named(strings, model),
    ];
    final who = good.isEmpty ? _say(context, 'noneFits') : formatsOf(context).list(good);
    final floor = double.tryParse('${one['floor']}') ?? 100;
    double at(double share) => ((share - from) / (100 - from)).clamp(0.0, 1.0);
    const high = 26.0;
    const bead = 16.0;
    // The best is laid last, over those it stands close to.
    final beads = [...bestFirst(models).reversed.where((model) => known.contains(model['id']))];
    final heard = [
      if (isGuarded) _say(context, 'neverCheaper'),
      '${_say(context, 'fits')}: $who',
      '${_say(context, 'floor')}: ${shareSaid(context, one['floor']) ?? ''}',
      for (final model in beads.reversed)
        '${_named(strings, model)}: ${shareSaid(context, model['share']) ?? _say(context, 'never')}',
    ].join('. ');

    return Semantics(
      button: onTap != null,
      selected: onTap == null ? null : isChosen,
      label: '${saidIn(strings, one['kind']) ?? ''}. $heard',
      onTap: onTap,
      child: ExcludeSemantics(
        child: InkWell(
          key: ValueKey('kind:${ModelLevels.codeOf(one)}'),
          onTap: onTap,
          borderRadius: BorderRadius.circular(Corner.inner),
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.two,
                  children: [
                    Flexible(
                      flex: 3,
                      child: Text.rich(
                        TextSpan(
                          children: [
                            TextSpan(text: saidIn(strings, one['kind']) ?? ''),
                            for (final (sign, ink) in [
                              if (isGuarded) (Signs.lock, context.shades.text2),
                              if (isChosen) (Signs.check, context.shades.signal),
                            ])
                              WidgetSpan(
                                alignment: PlaceholderAlignment.middle,
                                child: Padding(
                                  padding: const EdgeInsetsDirectional.only(start: Space.two),
                                  child: Icon(sign, size: TypeStep.two, color: ink),
                                ),
                              ),
                          ],
                        ),
                        style: isChosen || onTap == null
                            ? context.type.titleMedium
                            : context.type.titleMedium?.copyWith(color: context.shades.text2),
                      ),
                    ),
                    if (saysWho)
                      Flexible(
                        flex: 2,
                        child: Text(
                          who,
                          textAlign: TextAlign.end,
                          style: context.type.titleSmall?.copyWith(
                            color: good.isEmpty ? context.shades.text2 : context.hues.teal.ink,
                          ),
                        ),
                      ),
                  ],
                ),
                LayoutBuilder(
                  builder: (context, room) {
                    final wide = room.maxWidth;
                    final edge = wide * at(floor);

                    return SizedBox(
                      height: high,
                      child: Stack(
                        clipBehavior: Clip.none,
                        children: [
                          PositionedDirectional(
                            start: 0,
                            end: 0,
                            top: (high - 14) / 2,
                            height: 14,
                            child: DecoratedBox(
                              decoration: BoxDecoration(
                                color: context.hues.mute.hue.withValues(alpha: 0.22),
                                borderRadius: BorderRadius.circular(Corner.pill),
                              ),
                            ),
                          ),
                          PositionedDirectional(
                            start: edge,
                            end: 0,
                            top: 0,
                            height: high,
                            child: _Zone(color: context.hues.teal.hue),
                          ),
                          PositionedDirectional(
                            end: wide - edge + Space.two,
                            top: 0,
                            height: high,
                            child: Center(
                              child: Text(
                                shareSaid(context, one['floor']) ?? '',
                                textScaler: TextScaler.noScaling,
                                style: context.type.labelSmall?.copyWith(
                                  color: context.shades.text2,
                                ),
                              ),
                            ),
                          ),
                          for (final model in beads)
                            PositionedDirectional(
                              start: (wide - bead) * at(_shareOf(model) ?? from),
                              top: (high - bead) / 2,
                              child: CountedDisc(
                                _hueOf(context.hues, model).hue,
                                isWhole: _shareOf(model) != null,
                                size: bead,
                              ),
                            ),
                        ],
                      ),
                    );
                  },
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// What the answer for one kind rests on: each model with whether it is good enough and why, how many cases it answered
/// right, how long it takes and what a case costs beside the others. Of one that was asked too little the cases it
/// still wants are drawn, and of one that was never asked nothing else is said.
class ModelEvidence extends StatelessWidget {
  const ModelEvidence(this.kind, {super.key, required this.mayCost, this.mostDays, this.grip});

  /// A line of `GET quality/models`.
  final Json kind;
  final bool mayCost;
  final Object? mostDays;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) {
        final models = bestFirst(rowsOf(kind['models']));
        final head = Headline(saidIn(Strings.of(context), kind['kind']) ?? '');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            if (models.isEmpty) Text(_say(context, 'none'), style: context.type.titleMedium),
            for (final model in models)
              _Model(model, among: models, least: kind['least_cases'], mayCost: mayCost),
            ProseText(
              [
                if (models.any((one) => !_isAsked(one))) _say(context, 'onceAsked'),
                _say(context, 'least', {
                  'n': countOf(context, kind['least_cases']),
                  'days': countOf(context, mostDays),
                }),
                _say(context, 'agreeing'),
              ].join(' '),
              style: context.type.bodySmall,
            ),
          ],
        );
      },
    ),
  );
}

bool _isAsked(Json model) =>
    model['evaluated_on'] != null || (model['cases'] is num && (model['cases'] as num) > 0);

class _Model extends StatelessWidget {
  const _Model(this.model, {required this.among, required this.least, required this.mayCost});

  final Json model;
  final List<Json> among;
  final Object? least;
  final bool mayCost;

  /// How much of the most of them all, where there is another to lay beside it.
  double? _part(String key) {
    final all = [
      for (final one in among)
        if (one[key] case final num value) value,
    ];
    final own = model[key];
    if (all.length < 2 || own is! num || all.reduce(math.max) <= 0) return null;

    return own / all.reduce(math.max);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(context, key, args);
    final missing = strings('strategy.parts.notKnown');
    final work = mapOf(model['work']);
    final reviewed = (work['looked_at'] as num? ?? 0) > 0
        ? t('accepted', {
            'n': countOf(context, work['accepted']),
            'all': countOf(context, work['looked_at']),
          })
        : null;
    final (cases, all) = (model['cases'], least);
    final isAsked = _isAsked(model);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        MergeSemantics(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              NameText(namedIn(strings, model), style: context.type.titleLarge),
              if (model['provider'] case final provider?)
                NameText('$provider', style: context.type.bodySmall),
              saidMark(strings, 'fit', model['state']),
              if (saidIn(strings, model['why']) case final why?)
                ProseText(why, style: context.type.bodySmall),
            ],
          ),
        ),
        if (cases is int && all is int && cases < all)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (all <= 60)
                ExcludeSemantics(
                  child: Wrap(
                    spacing: Space.one,
                    runSpacing: Space.one,
                    children: [
                      for (var n = 0; n < all; n++)
                        CountedDisc(context.shades.text, isWhole: n < cases, size: 14),
                    ],
                  ),
                ),
              ProseText(
                t('casesAsked', {'n': countOf(context, cases), 'all': countOf(context, all)}),
                style: context.type.bodySmall,
              ),
            ],
          ),
        if (isAsked) ...[
          _Told(
            t('right'),
            shareSaid(context, model['share']) ?? missing,
            isLarge: true,
            under: together(strings, [
              countsSaid(context, {'numerator': model['right'], 'denominator': cases}),
              if (model['broke'] case final int many when many > 0)
                t('broke', {'n': countOf(context, many)}),
            ]),
          ),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.four,
            children: [
              Expanded(
                child: _Told(t('time'), switch (model['milliseconds']) {
                  final num length => t('seconds', {
                    'n': isolated(
                      formatsOf(context)
                          .decimal(Decimal.tryParse((length / 1000).toStringAsFixed(1)), places: 1),
                    ),
                  }),
                  _ => missing,
                }, part: _part('milliseconds')),
              ),
              if (mayCost)
                Expanded(
                  child: _Told(t('cost'), switch (model['cost_micros']) {
                    final num micros => amountSaid(
                      context,
                      (micros / 1e6).toStringAsFixed(6),
                      'USD',
                    ),
                    _ => missing,
                  }, part: _part('cost_micros')),
                ),
            ],
          ),
          Pairs([
            (t('reviewed'), reviewed ?? t('notReviewed')),
            (
              t('where'),
              t(
                model['evaluated_on'] == null
                    ? 'whereUnknown'
                    : model['is_local'] == true
                    ? 'inside'
                    : 'outside',
              ),
            ),
            (
              t('asked'),
              model['evaluated_on'] == null ? t('never') : dayOf(context, model['evaluated_on']),
            ),
          ]),
        ] else if (reviewed != null)
          Pairs([(t('reviewed'), reviewed)]),
      ],
    );
  }
}

/// A figure under its name, with how much of the largest it is.
class _Told extends StatelessWidget {
  const _Told(this.name, this.said, {this.under, this.part, this.isLarge = false});

  final String name;
  final String said;
  final String? under;
  final double? part;
  final bool isLarge;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(name, style: context.type.bodySmall),
        Text(said, style: isLarge ? FigureSize.high.style(context) : context.type.titleMedium),
        if (under case final more? when more.isNotEmpty)
          ProseText(more, style: context.type.bodySmall),
        if (part case final share?)
          Bullet(value: share, of: 1, color: context.shades.text, high: 6),
      ],
    ),
  );
}
