/// What a company asked its banks for: which papers each wants, which it has, and what it answered.
///
/// Only an answer that opened an account puts one on the record. Nothing here is sent to a bank.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'common_asks.dart' show Asking;
import 'company_forms.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'form_asks.dart' show rowsAsk;
import 'paper_pieces.dart';

class BankRequests extends StatelessWidget {
  const BankRequests(this.forms, {super.key, required this.onWritten});

  final RecordForms forms;

  /// An answer can put an account on the page around it.
  final Future<void> Function() onWritten;

  static const _marks = <String, Mark>{
    'requested': Mark.info,
    'in_review': Mark.info,
    'opened': Mark.good,
    'refused': Mark.bad,
  };

  /// The bank has still to answer it.
  static bool _isOpen(Json request) => const {'requested', 'in_review'}.contains(request['status']);

  static RecordRow _row(Strings strings, Json request) {
    final mayRead = request['masked'] != true;
    final toSend = (request['still_to_send'] as num? ?? 0).toInt();

    return RecordRow(
      record: request,
      name: bankName(strings, request),
      standing: (
        label: nameOf(strings, request['status_name']) ?? '',
        mark: _marks[request['status']] ?? Mark.none,
      ),
      about: _isOpen(request) && toSend > 0
          ? strings.plural('legal.bank.stillToSend', toSend)
          : strings('legal.bank.asked', {'on': dayIn(strings, request['requested_on'])}),
      lines: [
        if (mayRead) (label: strings('legal.bank.purpose'), value: request['purpose'] as String?),
        (
          label: strings('legal.record.place.where'),
          value: nameOf(strings, request['jurisdiction']),
        ),
        (
          label: strings('legal.frame.currency'),
          value: switch (request['currency']) {
            final String code => currencyIn(strings, code),
            _ => null,
          },
        ),
        (label: strings('legal.bank.requestedOn'), value: dayIn(strings, request['requested_on'])),
        (
          label: strings('legal.bank.reviewOn'),
          value: dayIn(strings, request['review_started_on']),
        ),
        (label: strings('legal.bank.answeredOn'), value: dayIn(strings, request['decided_on'])),
        if (mayRead) ...[
          (label: strings('legal.shared.why'), value: request['decision_reason'] as String?),
          for (final line in rowsOf(request['checklist']))
            (
              label: isolated('${line['what']}'),
              value: together(strings, [
                _handedOver(strings, line),
                paperName(strings, mapOrNull(line['document'])),
              ]),
            ),
        ],
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final desk = forms.desk;
    final strings = Strings.of(context);
    // A bank is a sensitive party: whoever may not read its name writes nothing about it either.
    final may = desk.mayWrite && desk.may('legal.view_sensitive_parties');

    return AsyncSection<Json>(
      load: desk.record.lifecycle,
      builder: (context, answer) {
        final requests = rowsOf(mapOf(answer['data'])['bank_openings']);

        return RecordPanel(
          title: strings('legal.bank.title'),
          note: strings('legal.bank.body'),
          rows: [
            for (final request in requests)
              if (_isOpen(request)) _row(strings, request),
          ],
          earlier: [
            for (final request in requests)
              if (!_isOpen(request)) _row(strings, request),
          ],
          empty: strings('legal.bank.none'),
          onWritten: onWritten,
          acts: (row) => [
            if (may) ...[
              RecordAct(
                strings('legal.bank.answer'),
                () => forms.enterBankAnswer(context, row.record),
                primary: true,
              ),
              RecordAct(
                strings('legal.bank.updateList'),
                () => forms.changeBankPapers(context, row.record),
              ),
            ],
          ],
          foot: may ? RecordAct(strings('legal.bank.ask'), () => forms.askBank(context)) : null,
        );
      },
    );
  }
}

String _handedOver(Strings strings, Json line) => switch (dayIn(strings, line['sent_on'])) {
  final day? => strings('legal.bank.sentOn', {'on': day}),
  null => strings('legal.bank.notSent'),
};

/// What an account that was opened is kept with.
const _ofTheAccount = ['account_label', 'identifier'];

extension BankForms on RecordForms {
  Future<Object?> askBank(BuildContext context) => open(
    context,
    (strings, offered) => BoxSheet(
      title: strings('legal.bank.ask'),
      body: strings('legal.bank.askBody'),
      action: strings('app.save'),
      boxes: [
        Box.words('bank_name', strings('legal.bank.name'), required: true),
        Box.choice(
          'jurisdiction_id',
          strings('legal.record.place.where'),
          required: true,
          choices: placeChoices(strings, offered.places),
        ),
        Box.choice('currency', strings('legal.frame.currency'), choices: currencies(strings)),
        Box.day('requested_on', strings('legal.bank.requestedOn'), required: true),
        Box.words('purpose', strings('legal.bank.purpose')),
        _papers(context, strings),
        ...decision(strings, offered, (act) => act['kind'] == 'bank_account_opening'),
      ],
      held: {'requested_on': todayHere()},
      send: (said) => desk.record.askBank({...said, 'checklist': _listed(said['checklist'])}),
    ),
  );

  /// What the bank asked to see, and what it was given since.
  Future<Object?> changeBankPapers(BuildContext context, Json request) {
    final strings = Strings.of(context);

    return showSheet<Object>(
      context,
      BoxSheet(
        title: strings('legal.bank.papers'),
        action: strings('app.save'),
        boxes: [_papers(context, strings)],
        held: {
          'checklist': [
            for (final line in rowsOf(request['checklist']))
              {
                'what': line['what'],
                'sent_on': ?line['sent_on'],
                if (line['document_id'] case final id?)
                  'document_id': (
                    '$id',
                    paperName(strings, mapOrNull(line['document'])) ??
                        strings('legal.record.paperWithheld'),
                    null,
                  ),
              },
          ],
        },
        send: (said) => desk.record.changeBankRequest(idOf(request['id']), {
          'checklist': _listed(said['checklist']),
        }),
      ),
    );
  }

  Future<Object?> enterBankAnswer(BuildContext context, Json request) {
    final strings = Strings.of(context);
    final isOpened = answered('status', const {'opened'});

    return showSheet<Object>(
      context,
      BoxSheet(
        title: strings('legal.bank.answer'),
        action: strings('app.save'),
        boxes: [
          Box.choice(
            'status',
            strings('legal.bank.said'),
            required: true,
            choices: [
              for (final state in const ['in_review', 'opened', 'refused', 'withdrawn'])
                if (state != request['status']) Choice(state, strings('legal.bank.answers.$state')),
            ],
          ),
          Box.day('on', strings('legal.shared.date'), required: true),
          Box.words(
            'reason',
            strings('legal.shared.why'),
            required: true,
            when: answered('status', const {'refused', 'withdrawn'}),
          ),
          Box.words('account_label', strings('legal.bank.accountLabel'), when: isOpened),
          Box.words(
            'identifier',
            strings('legal.bank.accountNumber'),
            hint: strings('legal.bank.accountHint'),
            when: isOpened,
          ),
          paper(strings, when: isOpened),
          source(strings, when: isOpened),
        ],
        held: {'on': todayHere()},
        send: (said) => desk.record.bankAnswered(idOf(request['id']), {
          for (final MapEntry(:key, :value) in said.entries)
            if (!_ofTheAccount.contains(key)) key: value,
          if (said['status'] == 'opened')
            'account': {for (final key in _ofTheAccount) key: ?said[key]},
        }),
      ),
    );
  }

  /// A line for each document the bank asked for, with the day it was handed over.
  Box _papers(BuildContext context, Strings strings) => Box.asked(
    rowsAsk(
      'checklist',
      strings('legal.bank.papers'),
      add: strings('legal.bank.addPaper'),
      hint: strings('legal.bank.papersHint'),
      of: (_) => [
        FormAsk.words('what', strings('legal.bank.what'), required: true),
        FormAsk.day('sent_on', strings('legal.bank.sent')),
        Asking(
          context,
          desk.auth,
        ).paper(desk.id, name: 'document_id', label: strings('legal.record.paper')),
      ],
      said: (row) => named(row['what']),
      detail: (row) => _handedOver(strings, row),
    ),
  );
}

/// The lines as the server keeps them, each with the number of its document.
List<Json> _listed(Object? lines) => [
  for (final line in rowsOf(lines))
    {
      'what': '${line['what']}'.trim(),
      'sent_on': ?line['sent_on'],
      if (line['document_id'] case (final String id, String _, String? _))
        'document_id': int.parse(id),
    },
];
