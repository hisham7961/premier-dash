/// What is written about several companies on a phone: a choice of them, an order that is kept, how two uses
/// of capital belong together, and how far something came. A what if and working together are written on the
/// web.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/strategy/group_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import 'group_frame.dart';
import 'group_words.dart';

const criteria = ['worth', 'worst_case', 'payback', 'certainty', 'law'];
const _ties = ['depends_on', 'conflicts', 'same_investment', 'instead_of', 'helps'];

/// Sends what a form asked for. Somebody can have been quicker, or it moved: then the page is read again
/// behind the reason.
Future<T> sending<T>(BuildContext page, Future<T> Function() send) async {
  try {
    return await send();
  } on ApiException catch (cause) {
    if (const {404, 409, 422}.contains(cause.status) && page.mounted) {
      SectionedPage.refresh(page).ignore();
    }
    rethrow;
  }
}

/// Opens a form over [page]. Once it is done the page says so and asks again.
Future<bool> _ask(BuildContext page, FormSheet sheet, {String said = 'write.saved'}) async {
  final done = await showSheet<Object>(page, sheet) != null;
  if (done && page.mounted) await settledOn(page, told(page, said));

  return done;
}

/// A record of several companies that is begun: its name, the companies it is about and a note.
class _RecordSheet extends StatelessWidget {
  _RecordSheet(this.desk, this.kind, {this.content = const {}});

  final GroupDesk desk;
  final String kind;
  final Json content;

  /// The same for as long as the sheet is open, however often it is sent.
  final _key = newKey();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final called = calledIn(context, desk.companies);

    return FormSheet(
      title: told(context, 'write.new.$kind'),
      body: told(context, 'write.companiesHint'),
      action: told(context, 'write.keep'),
      held: {for (final one in desk.companies) 'company_${one['id']}': true},
      asks: (_) => [
        FormAsk.words('name', told(context, 'write.name'), required: true),
        for (final one in desk.companies) FormAsk.yes('company_${one['id']}', called(one['id'])),
        FormAsk.words('note', told(context, 'write.note'), lines: 3),
      ],
      wrong: (name, answers) =>
          name == 'company_${desk.companies.last['id']}' && _chosen(answers).length < 2
          ? strings('strategy.web.several.least')
          : null,
      send: (answers) => desk.repository.keep(kind, {
        'name': typed(answers['name']),
        'language': strings.locale.languageCode,
        'company_ids': _chosen(answers),
        'note': typed(answers['note']),
        'request_key': _key,
        ...content,
      }),
    );
  }

  List<Object?> _chosen(Json answers) => [
    for (final one in desk.companies)
      if (answers['company_${one['id']}'] == true) one['id'],
  ];
}

/// Writes down a record and opens it.
Future<void> _begin(
  BuildContext page,
  GroupDesk desk,
  String kind, {
  Json content = const {},
}) async {
  final made = await showSheet<Json>(page, _RecordSheet(desk, kind, content: content));
  if (made == null || !page.mounted) return;
  sayDone(page, told(page, 'write.saved'));
  final open = desk.tap(page, '/strategy/portfolio/records/${made['id']}');
  open == null ? await SectionedPage.refresh(page) : open();
}

PageAct keepChoice(BuildContext context, GroupDesk desk) =>
    PageAct.asking(told(context, 'portfolio.keep'), (page) => _begin(page, desk, 'selection'));

/// Keeps the order as it was laid, with the options that are in it.
PageAct keepOrder(BuildContext context, GroupDesk desk, Json by, List<Object?> options) =>
    PageAct.asking(
      told(context, 'capital.keep'),
      (page) => _begin(page, desk, 'comparison', content: {...by, 'option_ids': options}),
    );

/// Changes the name and the note of a choice of companies. What else is written down is changed on the web.
PageAct changeChoice(BuildContext context, GroupDesk desk, Json one) =>
    PageAct.asking(told(context, 'record.change'), (page) async {
      await _ask(
        page,
        FormSheet(
          title: told(page, 'write.changeTitle'),
          about: isolated('${one['name']}'),
          action: told(page, 'write.save'),
          held: {'name': one['name'], 'note': mapOf(one['content'])['note']},
          asks: (_) => [
            FormAsk.words('name', told(page, 'write.name'), required: true),
            FormAsk.words('note', told(page, 'write.note'), lines: 3),
            FormAsk.words('because', told(page, 'write.because')),
          ],
          send: (answers) => sending(page, () async {
            await desk.repository.change(one, {
              'name': typed(answers['name']),
              'language': one['language'],
              'note': typed(answers['note']),
              'because': typed(answers['because']),
            });

            return true;
          }),
        ),
      );
    });

/// What two companies begin together passes by the law first. Where that is not settled, somebody may say why it goes
/// on.
const _together = ['agreed', 'running'];
const _forward = ['proposed', 'under_review', 'agreed', 'running'];

/// The steps the server says are next, the one that leads on before the others.
List<PageAct> stepsOf(BuildContext context, GroupDesk desk, Json one) {
  final next = [for (final to in listOf(one['next'])) '$to'];
  // What puts it away comes after what goes on with it.
  int order(String to) => _forward.contains(to)
      ? 0
      : to == 'set_aside'
      ? 2
      : 1;

  return [
    for (final rank in const [0, 1, 2])
      for (final to in next)
        if (order(to) == rank) _step(context, desk, one, to),
  ];
}

PageAct _step(BuildContext context, GroupDesk desk, Json one, String to) {
  final isTogether = _together.contains(to);
  final name = told(
    context,
    'record.steps.${one['state'] == 'proposed' && to == 'draft' ? 'reopen' : to}',
  );

  return PageAct.asking(name, (page) async {
    await _ask(
      page,
      FormSheet(
        title: name,
        about: isolated('${one['name']}'),
        body: told(page, isTogether ? 'record.togetherBody' : 'record.stepBody'),
        action: name,
        danger: to == 'set_aside',
        asks: (_) => [
          FormAsk.words('because', told(page, 'record.because')),
          if (isTogether)
            FormAsk.words(
              'despite',
              told(page, 'record.despite'),
              hint: told(page, 'record.despiteHint'),
              lines: 3,
            ),
        ],
        send: (answers) => sending(page, () async {
          await desk.repository.step(
            one,
            to,
            because: typed(answers['because']),
            despite: typed(answers['despite']),
          );

          return true;
        }),
      ),
    );
  });
}

/// A step of one use of capital. It notes what was decided and says so before the step that sounds like
/// money.
PageAct optionStep(BuildContext context, CapitalOptionsRepository options, Json one, String to) {
  final name = told(context, 'option.steps.$to');

  return PageAct.asking(name, (page) async {
    await _ask(
      page,
      FormSheet(
        title: name,
        about: isolated('${one['title']}'),
        body: to == 'went_ahead' ? told(page, 'option.aheadBody') : null,
        action: name,
        danger: to == 'turned_down',
        asks: (_) => [
          if (to != 'asked')
            FormAsk.words('because', told(page, 'record.because'), required: true, lines: 3),
        ],
        send: (answers) => sending(page, () async {
          await options.step(one, to, because: typed(answers['because']));

          return true;
        }),
      ),
    );
  });
}

/// How options are weighed: the currency, what there is, and what each criterion counts.
Future<Json?> askForOrder(BuildContext context, {required Json held, required Json weights}) =>
    showSheet<Json>(
      context,
      FormSheet(
        title: told(context, 'write.orderTitle'),
        body: told(context, 'write.orderBody'),
        action: told(context, 'write.orderAct'),
        held: {
          'currency': held['currency'],
          'available': held['available'],
          for (final one in criteria)
            if ((mapOrNull(held['weights']) ?? weights)[one] case final weight?)
              'weight_$one': '$weight',
        },
        // They have their usual value: what they are set to is said on the line they stand under.
        usual: {for (final one in criteria) 'weight_$one'},
        waitsUnder: told(context, 'capital.weighed'),
        asks: (_) => [
          FormAsk.words(
            'currency',
            told(context, 'write.currency'),
            hint: told(context, 'write.currencyHint'),
            required: true,
          ),
          FormAsk.words(
            'available',
            told(context, 'write.available'),
            hint: told(context, 'write.availableHint'),
            number: true,
          ),
          for (final (index, one) in criteria.indexed)
            FormAsk.words(
              'weight_$one',
              told(context, 'weights.$one'),
              hint: index == 0 ? told(context, 'write.weightHint') : null,
              number: true,
            ),
        ],
        send: (answers) async {
          final said = {for (final one in criteria) one: ?typed(answers['weight_$one'])};

          return <String, dynamic>{
            'currency': typed(answers['currency'])!.toUpperCase(),
            'available': ?typed(answers['available']),
            // One that was left empty counts nothing beside the others.
            if (said.isNotEmpty) 'weights': {for (final one in criteria) one: said[one] ?? '0'},
          };
        },
      ),
    );

/// How two options belong together. [held] is what the center only supposes. What can be chosen is asked for
/// when the form is opened.
PageAct tieAct(BuildContext context, GroupDesk desk, String name, {Json held = const {}}) =>
    PageAct.asking(name, (page) async {
      final options = await desk.repository.options();
      if (!page.mounted) return;
      final called = calledIn(page, desk.companies);
      final all = [
        for (final one in options) ('${one['id']}', '${one['title']}', called(one['company_id'])),
      ];
      await _ask(
        page,
        FormSheet(
          title: told(page, 'write.tieTitle'),
          body: told(page, 'write.tieBody'),
          action: told(page, 'write.tieAct'),
          held: held,
          asks: (_) => [
            FormAsk.choice('option_id', told(page, 'write.first'), all, required: true),
            FormAsk.choice('kind', told(page, 'write.tie'), required: true, [
              for (final one in _ties) (one, told(page, 'ties.$one'), null),
            ]),
            FormAsk.choice('other_option_id', told(page, 'write.second'), all, required: true),
            FormAsk.words('because', told(page, 'write.tieWhy'), required: true),
          ],
          send: (answers) => sending(page, () async {
            await desk.repository.tie({
              'option_id': int.parse('${answers['option_id']}'),
              'other_option_id': int.parse('${answers['other_option_id']}'),
              'kind': answers['kind'],
              'because': typed(answers['because']),
              'language': Strings.of(page).locale.languageCode,
            });

            return true;
          }),
        ),
      );
    });

/// Takes back how two belong together. [named] says which two.
PageAct untieAct(BuildContext context, GroupDesk desk, Json tie, {required String named}) =>
    PageAct.asking(told(context, 'laid.untie'), (page) async {
      await _ask(
        page,
        said: 'write.untied',
        FormSheet(
          title: told(page, 'write.untieTitle'),
          about: named,
          action: told(page, 'write.untie'),
          danger: true,
          asks: (_) => [FormAsk.words('because', told(page, 'write.tieWhy'), required: true)],
          send: (answers) => sending(page, () async {
            await desk.repository.untie(tie['id'], typed(answers['because'])!);

            return true;
          }),
        ),
      );
    });
