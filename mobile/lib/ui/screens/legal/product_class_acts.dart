/// How a market classes a product, each thing that can be recorded about it as the sheet that asks.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';

class ProductClassActs {
  ProductClassActs(BuildContext context, this.auth, this.file)
    : strings = Strings.of(context),
      asking = Asking(context, auth);

  final AuthController auth;
  final Json file;
  final Strings strings;
  final Asking asking;

  int get _id => idOf(file['id']);
  ProductFilesRepository get _api => ProductFilesRepository(auth.api);

  String _said(String key) => strings('legal.products.file.$key');
  String _shared(String key) => strings('legal.shared.$key');

  Future<Object?> _record(Json body) => _api.add(_id, 'classifications', body);

  /// What a class is made of. The schemes the rules here name are offered, or one letter off would
  /// leave a rule open.
  List<FormAsk> _asks() {
    final schemes = <String, String>{};
    for (final scheme in [
      ...listOf(file['schemes_asked_for']),
      for (final row in rowsOf(file['classifications'])) row['scheme'],
    ]) {
      schemes.putIfAbsent('$scheme'.toLowerCase(), () => '$scheme');
    }

    return [
      FormAsk.words(
        'scheme',
        _said('scheme'),
        offers: [for (final scheme in schemes.values) (scheme, scheme)],
        required: true,
      ),
      FormAsk.words('code', _said('code'), required: true),
      asking.acceptedText('source_version_id', label: _said('source'), required: true),
      FormAsk.day('effective_from', _shared('from'), hint: _said('dayNotKnown')),
      FormAsk.day('effective_to', _shared('until')),
    ];
  }

  Widget add() => AskSheet(
    title: _said('addClass'),
    body: _said('addClassIntro'),
    action: strings('app.save'),
    asks: (_) => _asks(),
    send: _record,
  );

  /// A class recorded by mistake: another took its place all along, or there never was one.
  Widget correct(Json held) {
    final another = ('another', _said('anotherClass'), null);

    return AskSheet(
      title: _said('correctClass'),
      about: isolated('${held['scheme']} ${held['code']}'),
      body: _said('correctClassIntro'),
      action: strings('app.save'),
      held: {
        for (final name in ['scheme', 'code', 'effective_from', 'effective_to']) name: held[name],
        'right': another,
        'source_version_id': ('${held['source_version_id']}', '${held['source'] ?? ''}', null),
      },
      asks: (answers) => [
        pickAsk(
          'right',
          _said('whatIsRight'),
          choices: [another, ('none', _said('noClass'), null)],
          required: true,
        ),
        if ((answers['right'] as Choice?)?.$1 == 'none')
          FormAsk.words('taken_back_because', _shared('why'), lines: 3, required: true)
        else
          ..._asks(),
      ],
      send: (body) => body.remove('right') == 'none'
          ? _api.change(_id, 'classifications', idOf(held['id']), body)
          : _record({...body, 'replaces': held['id']}),
    );
  }

  Widget end(Json held) => AskSheet(
    title: _said('endClass'),
    about: isolated('${held['scheme']} ${held['code']}'),
    body: _shared('endIntro'),
    action: _shared('end'),
    held: {'effective_to': today},
    asks: (_) => [FormAsk.day('effective_to', _shared('lastDay'), required: true)],
    send: (body) => _api.change(_id, 'classifications', idOf(held['id']), body),
  );
}
