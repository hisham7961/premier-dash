/// Who could take something over, and giving on what a colleague has in hand, answers for and was to review: each
/// to whoever fits, and what stayed is said with its reason.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' show EntryRow, openSheet;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart' show SectionedPage;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct, settledOn;
import '../../legal/form_asks.dart' show Choice;
import '../parts/asking.dart';
import '../parts/who.dart';
import '../quality/advised.dart';
import '../quality/quality_words.dart' show qualitySay;
import 'staff_words.dart';

/// `d13` for an employee and `u7` for a person, as the server reads one.
String? whoIs(Object? said) => switch (Somebody.from(said)) {
  final who? =>
    '${who.isAi ? 'd' : 'u'}${'${mapOf(said)['id']}'.replaceFirst(RegExp('^[du]'), '')}',
  null => null,
};

/// The number in [whoIs], where it is of that kind: `d` or `u`.
int? numberIn(Object? who, String kind) =>
    who is String && who.startsWith(kind) ? int.tryParse(who.substring(1)) : null;

/// Whoever could take work over: the employees that work here and the people who reach the office. [butNot] is
/// whoever gives it on.
Future<({List<Choice> employees, List<Choice> people})> whoTakesOver(
  Strings strings,
  StaffRepository staff, {
  required String butNot,
}) async {
  final (employees, people) = await (
    staff.employees({'per_page': '100'}, 1),
    staff.candidates(),
  ).wait;
  List<Choice> among(List<Json> all) => whoChoices(strings, [
    for (final one in all)
      if (whoIs(one) != butNot && one['state'] != 'retired') one,
  ], valueOf: (one) => whoIs(one)!);

  return (
    employees: among(rowsOf(employees['data'])),
    people: among([for (final one in people) asPerson(one)!]),
  );
}

/// What stayed where it was, each by its name with why.
List<(String, String)> _stayed(Strings strings, List<Json> left) => [
  for (final one in left)
    (
      switch (mapOrNull(one['order'])) {
        final order? => isolated(
          inLanguage(strings, order['title'], order['title_ar']) ??
              strings('workforce.parts.move.closedWork'),
        ),
        null => strings('workforce.parts.move.closedWork'),
      },
      [for (final why in rowsOf(one['why'])) ?inLanguage(strings, why['en'], why['ar'])].join(' '),
    ),
];

/// The same as sentences, where they stand in the way of what was asked.
List<String> whatStayed(Strings strings, List<Json> left) => [
  for (final (name, why) in _stayed(strings, left)) '$name: $why',
];

/// Reads the [page] again and says that it was handed over, or what stayed. Nothing is passed over in silence.
Future<void> _handedOver(BuildContext page, Strings strings, List<Json> left) async {
  String t(String key) => peopleSay(strings, 'person.$key');
  if (left.isEmpty) return settledOn(page, t('handed'));
  await SectionedPage.refresh(page);
  if (!page.mounted) return;
  await openSheet<void>(
    page,
    title: t('leftOver'),
    fits: true,
    builder: (_) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        for (final (name, why) in _stayed(strings, left)) EntryRow(name: name, about: why),
      ],
    ),
  );
}

/// [all] is one person as `colleagues/{user}` tells of them, and [id] their part in the office. What there is
/// none of is not asked about.
PageAct handOverAct(Strings strings, StaffRepository staff, Json all, {required int id}) {
  String t(String key, [Map<String, Object?>? args]) => peopleSay(strings, 'person.$key', args);
  bool has(String key) => (all[key] as num? ?? 0) > 0;
  // How much goes over with each answer, said where it is given.
  String much(String key) => strings.plural('workforce.phone.people.person.orders', idOf(all[key]));

  return PageAct.asking(t('handOver'), (page) async {
    final others = await whoTakesOver(strings, staff, butNot: whoIs(all['who']) ?? '');
    if (!page.mounted) return;
    final everybody = [...others.people, ...others.employees];
    final left = await showSheet<List<Json>>(
      page,
      FormSheet(
        title: t('handTitle', {'name': namedIn(strings, all['who'])}),
        body: t('handBody'),
        action: t('handAct'),
        mayWait: const {'open'},
        asks: (_) => [
          if (has('in_hand'))
            FormAsk.choice('to', t('to'), everybody, hint: much('in_hand'), required: true),
          if (has('answered_for'))
            FormAsk.choice(
              'answers',
              t('answers'),
              others.people,
              hint: much('answered_for'),
              required: true,
            ),
          if (has('to_review'))
            FormAsk.choice(
              'reviews',
              t('reviewsIt'),
              everybody,
              hint: much('to_review'),
              required: true,
            ),
          FormAsk.words('done', t('done'), required: true, lines: 3),
          FormAsk.words('open', t('open'), lines: 3),
        ],
        send: (answers) => staff.handOver(
          id,
          isPerson: true,
          to: answers['to'] as String?,
          answers: numberIn(answers['answers'], 'u'),
          reviews: answers['reviews'] as String?,
          done: '${answers['done']}',
          open: answers['open'] as String?,
        ),
      ),
    );
    if (left != null && page.mounted) await _handedOver(page, strings, left);
  });
}

/// Some of the open work of an employee to whoever an advice names: who takes it and which pieces are filled in, and
/// both may be changed. What it has in hand beyond them stays with it.
PageAct adviceHandOver(Strings strings, StaffRepository staff, Json one, Advised advice) {
  String t(String key, [Map<String, Object?>? args]) => peopleSay(strings, 'person.$key', args);
  final orders = rowsOf(advice.filled['orders']);

  return PageAct.asking(t('handOver'), (page) async {
    final others = await whoTakesOver(strings, staff, butNot: whoIs(one) ?? 'd${idOf(one['id'])}');
    if (!page.mounted) return;
    final left = await showSheet<List<Json>>(
      page,
      FormSheet(
        title: t('handTitle', {'name': namedIn(strings, one)}),
        head: [advice.reasons(strings)],
        action: t('handAct'),
        held: {
          'to': advice.filled['to'],
          'orders': {
            for (final order in orders)
              if (order['ticked'] == true) idOf(order['id']),
          },
        },
        asks: (_) => [
          FormAsk.choice('to', t('to'), [...others.employees, ...others.people], required: true),
          FormAsk.own(
            'orders',
            qualitySay(strings, 'advice.which'),
            (chosen, say, _) =>
                WhichWork(orders, chosen: chosen as Set<int>? ?? const {}, onChanged: say),
            required: true,
            isBlank: (chosen) => (chosen as Set<int>? ?? const {}).isEmpty,
          ),
          FormAsk.words('done', t('done'), required: true, lines: 3),
        ],
        send: (answers) => staff.handOver(
          idOf(one['id']),
          to: answers['to'] as String?,
          done: '${answers['done']}',
          orders: [...answers['orders'] as Set<int>],
        ),
      ),
    );
    if (left == null) return;
    await advice.done();
    if (page.mounted) await _handedOver(page, strings, left);
  });
}
