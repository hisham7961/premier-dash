/// Contacts in the books that may be a company of the group, for somebody to say once which company
/// each of them is. Beneath them is what was said before, with who said it and how they knew, and it
/// can be said anew.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/paper_pieces.dart' show RecordAct;
import 'group_pieces.dart';

class GroupContacts extends StatelessWidget {
  const GroupContacts(this.desk, {super.key, required this.load});

  final GroupDesk desk;

  /// Asks for all of them, and tells the page how many wait.
  final Future<Json> Function() load;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.contacts.$key');

    return GroupRecord(
      load: load,
      none: strings('consolidation.matches.states.contacts'),
      regions: (context, answer) {
        final all = rowsOf(answer['data']);
        List<Widget> rows({required bool open}) => [
          for (final contact in all)
            if ((contact['is_open'] == true) == open) _Contact(desk, contact),
        ];
        final settled = rows(open: false);

        return [
          GroupRows(
            title: word('open'),
            about: word('body'),
            rows: rows(open: true),
            empty: word('noneOpen'),
          ),
          if (settled.isNotEmpty) GroupRows(title: word('settled'), rows: settled, empty: ''),
        ];
      },
    );
  }
}

/// What is sent for a contact that is no company of the group. The server takes null for it, which a
/// form reads as a question nobody has answered.
const _none = 'none';

class _Contact extends StatelessWidget {
  const _Contact(this.desk, this.contact);

  final GroupDesk desk;
  final Json contact;

  bool get _isOpen => contact['is_open'] == true;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.contacts.$key', args);
    List<String> names(Object? companies) => [
      for (final company in rowsOf(companies)) named(company['name']),
    ];

    final name = switch ('${contact['name'] ?? ''}') {
      '' => word('noName'),
      final written => named(written),
    };
    final (books, mayBe) = (names(contact['in_books_of']), names(contact['may_be']));
    final signs = [for (final sign in rowsOf(contact['signs'])) inSentence(strings, sign)];
    final before = mapOrNull(contact['settled']);
    final note = before?['note'];

    return FoldRow(
      name: name,
      about: before == null || _isOpen
          ? mayBe.isEmpty
                ? null
                : word('mayBe', {'companies': formats.choice(mayBe)})
          : _said(before, word),
      isOpen: _isOpen,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final line in [
            if (books.isNotEmpty) word('inBooks', {'companies': formats.list(books)}),
            if (_isOpen && signs.isNotEmpty) word('signs', {'signs': formats.list(signs)}),
            if (before != null) ...[
              if (_isOpen) '${word('saidBefore')} ${_said(before, word)}',
              word('saidBy', {
                'name': named(before['by']),
                'on': isolated(formats.date('${before['at']}')),
              }),
            ],
          ])
            ProseText(line, style: context.type.bodySmall),
          if (note != null) ProseText(isolated('$note'), style: context.type.bodySmall),
          if (desk.prepares)
            GroupActs([
              RecordAct.asking(
                _isOpen ? word('settle') : strings('app.edit'),
                () => FormSheet(
                  title: word('settleTitle', {'name': name}),
                  body: word('settleBody'),
                  action: strings('app.save'),
                  asks: (_) => [
                    FormAsk.choice('company', word('company'), _choices(strings), required: true),
                    FormAsk.words('note', word('note'), lines: 3, required: true),
                  ],
                  send: (answers) async {
                    await desk.repository.settleContact(
                      idOf(contact['id']),
                      company: answers['company'] == _none ? null : idOf(answers['company']),
                      note: '${answers['note']}'.trim(),
                    );

                    return word('saved');
                  },
                ),
                quiet: !_isOpen,
              ),
            ]),
        ],
      ),
    );
  }

  /// Which company it was said to be, or that it is none of them.
  static String _said(
    Json before,
    String Function(String key, [Map<String, Object?>? args]) word,
  ) => switch (mapOrNull(before['is'])) {
    final company? => word('is', {'company': named(company['name'])}),
    null => word('isNone'),
  };

  /// The companies it may be come first, and the rest of the group after them.
  List<Named> _choices(Strings strings) {
    final likely = {for (final company in rowsOf(contact['may_be'])) '${company['id']}'};
    final all = companyChoices(strings, desk.companies);

    return [
      ...all.where((company) => likely.contains(company.$1)),
      ...all.where((company) => !likely.contains(company.$1)),
      (_none, strings('consolidation.contacts.none'), null),
    ];
  }
}
