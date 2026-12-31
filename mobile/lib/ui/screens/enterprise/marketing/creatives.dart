/// The creatives of a page put together by what they say. A platform counts every form of a text as a creative of its own, so
/// one text comes back once for each picture, film and account it ran in; what it is about is the same in all of them.
library;

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart' show isolated;

String idOfCreative(Json one) => '${one['source']}:${one['key']}';

/// One text and all that carry it. A creative without a text of its own stands alone under its key.
class CreativeText {
  CreativeText(this.key, this.name);

  final String key;
  final String name;
  final List<Json> creatives = [];

  int get without => creatives.where((one) => one['theme'] == null).length;

  /// What is ticked when a word is given: those that have none, or all of them where each has one.
  List<Json> get toBeSaid => [
    for (final one in creatives)
      if (without == 0 || one['theme'] == null) one,
  ];
}

/// One entry for each text, in the order the server named them.
List<CreativeText> textsOf(List<Json> rows) {
  final texts = <String, CreativeText>{};
  for (final one in rows) {
    final said = one['headline'] as String?;
    final id = said ?? '\u0000${idOfCreative(one)}';
    texts.putIfAbsent(id, () => CreativeText(id, said ?? '${one['key']}')).creatives.add(one);
  }

  return [...texts.values];
}

/// Each word that was said and how many carry it, the most used first.
List<({String name, int count})> wordsOf(List<Json> creatives) {
  final counts = <String, int>{};
  for (final one in creatives) {
    if (one['theme'] case final String word) counts[word] = (counts[word] ?? 0) + 1;
  }

  return [for (final MapEntry(:key, :value) in counts.entries) (name: key, count: value)]
    ..sort((a, b) => b.count.compareTo(a.count));
}

/// The text that most creatives without a word share.
CreativeText? nextOf(List<CreativeText> texts) {
  CreativeText? most;
  for (final one in texts) {
    if (one.without > (most?.without ?? 0)) most = one;
  }

  return most;
}

/// Where they ran and in which forms: a line for each account.
List<String> formsOf(Strings strings, List<Json> creatives) {
  String t(String key, [Map<String, Object?>? args]) =>
      strings('enterprise.marketing.themes.$key', args);
  final accounts = <String, Map<String, int>>{};
  for (final one in creatives) {
    final forms = accounts.putIfAbsent('${one['account']}', () => {});
    final form = t('formats.${one['format'] ?? 'unknown'}');
    forms[form] = (forms[form] ?? 0) + 1;
  }

  return [
    for (final MapEntry(key: account, value: forms) in accounts.entries)
      t('formsIn', {
        'account': isolated(account),
        'forms': [
          for (final MapEntry(key: form, value: n) in forms.entries)
            n > 1 ? t('formTimes', {'form': form, 'n': n}) : form,
        ].join(strings.isArabic ? '، ' : ', '),
      }),
  ];
}

/// The accounts of [creatives], each with its keys.
List<({Object? source, List<Object?> keys})> byAccount(List<Json> creatives) {
  final sources = <Object?, List<Object?>>{};
  for (final one in creatives) {
    sources.putIfAbsent(one['source'], () => []).add(one['key']);
  }

  return [
    for (final MapEntry(key: source, value: keys) in sources.entries) (source: source, keys: keys),
  ];
}
