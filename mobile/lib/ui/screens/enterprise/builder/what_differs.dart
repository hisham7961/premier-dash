/// What differs in a version of a connector from the one before it, by weight.
library;

import 'dart:convert';

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figure_text.dart' show isolateFigure;
import '../../../widgets/primitives.dart' show isolated;
import '../trust/trust_words.dart' show wordsOf;
import 'builder_parts.dart';

/// Whom it asks, for what and with which right reach outside and come before what a value means.
const _outside = ['host', 'question', 'right'];
const _weights = [..._outside, 'meaning', 'field', 'rest'];

/// A strip of all that differs, as long for each weight as there are things in it, and under it every weight by its name:
/// what reaches outside stands open where it is short, and a long one opens by the kind of data.
class WhatDiffers extends StatelessWidget {
  const WhatDiffers(this.its, {super.key});

  /// `GET builder/versions/{version}`.
  final Json its;

  static const _short = 6;

  static HueStep Function(Spectrum hues) _hueOf(String what) =>
      _outside.contains(what) ? (hues) => hues.amber : (hues) => hues.mute;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('enterprise.builder.version.$key', args);
    final all = rowsOf(its['difference']);
    final isNew = its['follows'] == null;
    final hidden = idOf(its['not_shown'] ?? 0);
    final weights = [
      for (final what in _weights)
        (
          what: what,
          rows: [
            for (final one in all)
              if (one['what'] == what) one,
          ],
        ),
      // A weight this release does not know is still said.
      (
        what: '',
        rows: [
          for (final one in all)
            if (!_weights.contains(one['what'])) one,
        ],
      ),
    ].where((one) => one.rows.isNotEmpty).toList();

    return RowPanel(
      title: isNew ? t('allNew') : t('differs', {'n': '${its['follows']}'}),
      about: all.isEmpty ? t('same') : t('differsSays'),
      beside: all.isEmpty
          ? null
          : Text(
              strings.plural('enterprise.builder.version.changesN', all.length),
              style: context.type.bodySmall,
            ),
      foot: hidden > 0
          ? Text(t('notShown', {'n': '$hidden'}), style: context.type.bodySmall)
          : null,
      children: [
        if (all.isNotEmpty)
          ExcludeSemantics(
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.two),
              child: SizedBox(
                height: Space.four,
                child: Row(
                  spacing: 3,
                  children: [
                    for (final one in weights)
                      Expanded(
                        flex: one.rows.length,
                        child: DecoratedBox(
                          decoration: BoxDecoration(
                            color: _hueOf(one.what)(context.hues).hue,
                            borderRadius: BorderRadius.circular(Corner.mark),
                          ),
                          child: const SizedBox.expand(),
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ),
        for (final one in weights)
          FoldRow(
            key: ValueKey('differs.${one.what}'),
            name: wordsOf(strings, one.rows.first['what_label']),
            lead: HueMark(_hueOf(one.what)),
            figureText: '${one.rows.length}',
            isOpen: _outside.contains(one.what) && one.rows.length <= _short,
            // Under the name of the weight, and not under its mark.
            within: (context) => Padding(
              padding: const EdgeInsetsDirectional.only(start: HueMark.usual + Space.three),
              child: _Things(one.rows, isNew: isNew),
            ),
          ),
      ],
    );
  }
}

/// The things of one weight. Many of them stand under the kind of data they are of, which the server says before each.
class _Things extends StatelessWidget {
  const _Things(this.rows, {required this.isNew});

  final List<Json> rows;

  /// All of it is new, which the name of the piece says for every row.
  final bool isNew;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    Widget thing(Json one, String name) => _Thing(one, name: name, isNew: isNew);
    if (rows.length <= WhatDiffers._short) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [for (final one in rows) thing(one, wordsOf(strings, one['where']))],
      );
    }

    final sets = <String, List<(Json, String)>>{};
    for (final one in rows) {
      final where = wordsOf(strings, one['where']);
      final at = where.indexOf(': ');
      final (set, rest) = at < 0 ? ('', where) : (where.substring(0, at), where.substring(at + 2));
      (sets[set] ??= []).add((one, rest));
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final MapEntry(key: set, value: its) in sets.entries)
          if (set.isEmpty || its.length == 1)
            for (final (one, _) in its) thing(one, wordsOf(strings, one['where']))
          else
            FoldRow(
              key: ValueKey('differs.${rows.first['what']}.${its.first.$1['at']}'),
              name: set,
              figureText: '${its.length}',
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final (one, rest) in its) thing(one, rest)],
              ),
            ),
      ],
    );
  }
}

/// One thing: where it is written, and what stands there. What stood there before is struck through over it.
class _Thing extends StatelessWidget {
  const _Thing(this.one, {required this.name, required this.isNew});

  final Json one;
  final String name;
  final bool isNew;

  static String _written(Object value) => value is String ? value : jsonEncode(value);

  /// An address within words of Arabic keeps its own order: "https://", and not its signs before it.
  static String _addressesApart(String words) => words.replaceAllMapped(
    RegExp(r'[A-Za-z][A-Za-z0-9+.-]*://[A-Za-z0-9./_-]*'),
    (one) => isolateFigure(one[0]!),
  );

  /// What holds several things has each of them on a line of its own, by its place and what stands there.
  static String _laidOut(Object value) {
    Object? held = value;
    if (value is String && value.startsWith('{')) {
      try {
        held = jsonDecode(value);
      } on FormatException {
        // Only a part of it was sent, or it is no such text: it stands as it came.
        return value;
      }
    }
    if (held is! Map) return _written(value);
    List<String> leaves(String at, Object? one) => one is Map && one.isNotEmpty
        ? [for (final MapEntry(:key, :value) in one.entries) ...leaves('$at.$key', value)]
        : ['${at.substring(1)}: ${isolated(one is String ? _addressesApart(one) : jsonEncode(one))}'];

    return leaves('', held).join('\n');
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;
    String t(String key) => strings('enterprise.builder.version.$key');
    final quiet = context.type.bodySmall?.copyWith(color: shades.text2);

    return MergeSemantics(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            Text(
              isNew
                  ? isolated(name)
                  : '${isolated(name)}${strings.isArabic ? '، ' : ', '}${isolated(amidLine(wordsOf(strings, one['change_label'])))}',
              style: quiet,
            ),
            if (one['before'] case final before?)
              CodeText(
                _laidOut(before),
                says: '${t('before')} ${_written(before)}',
                style: context.type.bodyMedium?.copyWith(
                  color: shades.text3,
                  decoration: TextDecoration.lineThrough,
                ),
              ),
            if (one['now'] case final now?)
              CodeText(_laidOut(now), says: isNew ? null : '${t('now')} ${_written(now)}'),
            if (one['is_part'] == true) Text(t('isPart'), style: quiet),
          ],
        ),
      ),
    );
  }
}
