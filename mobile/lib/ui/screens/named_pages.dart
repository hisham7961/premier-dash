/// The pages that are called by what somebody typed, in either of the two languages.
///
/// Nobody has to be asked for them: what a page is called is written in this app, and only pages the
/// reader may open are handed in. The web and the server compare the words the same way.
library;

import 'dart:math' show min;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';

/// A page as the search finds it.
class NamedPage {
  const NamedPage({
    required this.title,
    required this.names,
    required this.open,
    this.within,
    this.sign,
  });

  /// By the keys of its names, of which it is shown by the first, and of where it stands. [title] is
  /// what this business calls it, where that is another word.
  factory NamedPage.called(
    Strings strings,
    List<String> keys, {
    List<String> within = const [],
    String? title,
    IconData? sign,
    required void Function(BuildContext context) open,
  }) => NamedPage(
    sign: sign,
    title: title ?? strings(keys.first),
    within: within.isEmpty ? null : strings(within.first),
    names: [
      if (title != null) (title, ''),
      for (final say in [strings, const Strings(Locale('ar')), const Strings(Locale('en'))])
        for (final key in keys) (say(key), [for (final place in within) say(place)].join(' ')),
    ],
    open: open,
  );

  /// The one it has in the menu, where it stands in one.
  final IconData? sign;
  final String title;
  final String? within;

  /// Each name with where the page stands, in the same language.
  final List<(String, String)> names;

  final void Function(BuildContext context) open;
}

/// One case, one spelling of each Arabic letter, and nothing but words.
String _plain(String words) => words
    .toLowerCase()
    .replaceAll(RegExp('[\u064B-\u0652\u0670\u0640]'), '')
    .replaceAll(RegExp('[أإآٱ]'), 'ا')
    .replaceAll(RegExp('[ىئ]'), 'ي')
    .replaceAll('ؤ', 'و')
    .replaceAll('ة', 'ه')
    .replaceAll('&', ' and ')
    .replaceAll(RegExp(r'[^\p{L}\p{N}]+', unicode: true), ' ')
    .trim();

const int _otherwise = 4;

/// How well a name answers, the best first: called exactly this, beginning with it, holding it, or
/// saying each word of it together with where the page stands.
int _rank(String name, String within, String asked) {
  if (name == asked) return 0;
  if (name.startsWith(asked)) return 1;
  if (name.contains(asked)) return 2;
  final words = asked.split(' ');

  return words.length > 1 && words.any(name.contains) && words.every('$within $name'.contains)
      ? 3
      : _otherwise;
}

/// Those of [pages] that are called by [term], the closest first and otherwise in the order given.
List<NamedPage> pagesCalled(Iterable<NamedPage> pages, String term) {
  final typed = _plain(term);
  if (min(typed.length, term.trim().length) < 2) return const [];
  // The Arabic article is put in or left out as people like.
  final asked = {
    typed,
    typed.replaceAllMapped(RegExp(r'(^| )ال(?=\p{L}{3})', unicode: true), (found) => found[1]!),
  };
  final ranks = [
    for (final page in pages)
      (
        [
          for (final (name, within) in page.names)
            for (final words in asked) _rank(_plain(name), _plain(within), words),
        ].fold(_otherwise, min),
        page,
      ),
  ];

  return [
    for (var at = 0; at < _otherwise; at++)
      for (final (rank, page) in ranks)
        if (rank == at) page,
  ];
}
