/// The other tax types on a handset — V4 §10.
///
/// The endpoint's whole point is that two of its three taxes arrive PRESENT and unavailable,
/// because a tax missing from a payload reads as a tax with nothing owed. Every test here asks
/// whether one of five things still holds.
///
/// **No tax is dropped and none reads as nought.** Payroll and customs are on the screen, with the
/// server's own sentence about what is missing, and no figure of nought anywhere.
///
/// **The two silences stay apart.** "A rule is in force and its base is not mirrored" and "no rule
/// exists" are different answers, and a reader deciding whether to chase an accountant needs the
/// right one.
///
/// **The estimate never reads as a determination.** The withholding base rests on supplier country
/// as a proxy for tax residence, and the sentence saying so is the server's, printed rather than
/// paraphrased.
///
/// **Excluded suppliers are counted on screen.** A base over two of three suppliers that does not
/// say so is a base that will be read as covering all three.
///
/// **A withheld figure is named, not dropped — and is not reported as a platform limit.** A reader
/// without the figure permissions must not be told the product cannot measure withholding.
library;

import 'dart:convert';

import 'package:flutter/rendering.dart' show RenderObject, RenderParagraph;
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/legal/other_taxes_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';


class _FakeStore extends SecureStore {
  @override
  Future<String?> readToken() async => 'fixture-token';

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<String?> readDeviceId() async => 'fixture-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

Map<String, dynamic> _estimated(String value, String basis, String basisAr) => {
  'state': 'estimated',
  'value': value,
  'currency': 'KWD',
  'decimals': 3,
  'basis': basis,
  'basis_ar': basisAr,
  'meta': const {'home_country': 'AE'},
};

Map<String, dynamic> _notMirrored(String tax, String detail, String detailAr) => {
  'state': 'unavailable',
  'value': null,
  'reason': 'base_not_mirrored',
  'detail': detail,
  'detail_ar': detailAr,
  'meta': {'tax': tax},
};

Map<String, dynamic> _withheld(String permission) => {
  'state': 'unavailable',
  'value': null,
  'reason': 'not_permitted',
  'detail': 'This figure needs the $permission permission.',
  'detail_ar': 'يتطلب هذا الرقم صلاحية $permission.',
  'meta': {'permission': permission},
};

Map<String, dynamic> _rule(String key, int version, String rate) => {
  'key': key,
  'rule_version_id': version,
  'rate': rate,
};

/// The real payload shape, captured from this application's own controller over a seeded ledger
/// and then reduced to what these assertions need. No real supplier, invoice or figure is in it.
Map<String, dynamic> _position({
  Map<String, dynamic>? withholding,
  bool omitCustoms = false,
  Map<String, dynamic>? excluded,
}) {
  final taxes = <String, dynamic>{
    'withholding':
        withholding ??
        {
          'tax': 'withholding',
          'base': _estimated(
            '1000.000',
            'Suppliers whose recorded country differs from this entity\u2019s. Country is a proxy '
                'for tax residence, not the legal test.',
            'المورّدون الذين تختلف دولتهم المسجَّلة عن دولة هذا الكيان. والدولة مؤشِّر على الإقامة '
                'الضريبية لا الاختبار القانوني.',
          ),
          'estimated': _estimated(
            '100.000',
            'The approved rate applied to a base derived from recorded supplier documents.',
            'النسبة المعتمدة مطبَّقة على وعاء مشتقّ من مستندات موردين مسجَّلة.',
          ),
          'rules_in_force': [_rule('withholding.services', 411, '10')],
          'excluded_for_unknown_residence': excluded,
        },
    'payroll': {
      'tax': 'payroll',
      'base': _notMirrored(
        'payroll',
        'This platform mirrors no employee or payroll records, so there is no wage base to measure '
            'payroll tax on.',
        'لا تعكس هذه المنصة سجلات موظفين أو رواتب، فلا يوجد وعاء أجور يُقاس عليه.',
      ),
      'estimated': _notMirrored(
        'payroll',
        'This platform mirrors no employee or payroll records, so there is no wage base to measure '
            'payroll tax on.',
        'لا تعكس هذه المنصة سجلات موظفين أو رواتب، فلا يوجد وعاء أجور يُقاس عليه.',
      ),
      'rules_in_force': [_rule('payroll.social', 413, '5')],
      'excluded_for_unknown_residence': null,
    },
    if (!omitCustoms)
      'customs': {
        'tax': 'customs',
        'base': _notMirrored(
          'customs',
          'This platform mirrors no customs values and no tariff codes.',
          'لا تعكس هذه المنصة قيماً جمركية ولا بنوداً تعريفية.',
        ),
        'estimated': _notMirrored(
          'customs',
          'This platform mirrors no customs values and no tariff codes.',
          'لا تعكس هذه المنصة قيماً جمركية ولا بنوداً تعريفية.',
        ),
        'rules_in_force': const <dynamic>[],
        'excluded_for_unknown_residence': null,
      },
  };

  return {
    'data': {
      'entity': {'id': 11, 'name': 'Northbridge Trading FZ-LLC', 'country_code': 'AE'},
      'period': {'from': '2026-10-01', 'to': '2026-12-31'},
      'currency': 'KWD',
      'taxes': taxes,
      'sales_tax_is_elsewhere': {
        'tax': 'vat',
        'note': 'The sales tax has its own position, with a recorded figure to compare the '
            'estimate against.',
        'note_ar': 'لضريبة المبيعات موقفها الخاص، ومعه رقم مسجَّل يُقارن به التقدير.',
      },
    },
    'meta': {
      'estimate_note': 'It is this platform\u2019s arithmetic over approved rules, not a return.',
      'unmeasured_note': 'Payroll and customs are reported as unavailable because this platform '
          'mirrors no employee records — not because a sync has failed.',
      'withholding_note': 'Country is a proxy for tax residence and not the legal test.',
      'may_read_recorded': true,
      'may_read_modelled': true,
    },
  };
}

class _Client extends http.BaseClient {
  _Client(this.position, {this.entities = const [1]});

  final Map<String, dynamic> position;
  final List<int> entities;
  final paths = <String>[];
  final queries = <String, Map<String, String>>{};

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    paths.add(path);
    queries[path] = request.url.queryParameters;

    final body = switch (path) {
      '/auth/me' => {
        'data': {
          'id': 1,
          'name': 'Owner',
          'email': 'owner@example.test',
          'locale': 'ar',
          'permissions': const ['legal.view'],
          'companies': <dynamic>[],
        },
      },
      '/companies' => {'data': <dynamic>[]},
      '/legal/entities' => {
        'data': [
          for (final id in entities)
            {
              'id': 10 + id,
              'name': 'Northbridge Trading FZ-LLC',
              'name_ar': 'نورثبريدج للتجارة',
              'country_code': 'AE',
            },
        ],
      },
      _ =>
        path.endsWith('/other-taxes')
            ? position
            : {'data': <dynamic>[], 'meta': <String, dynamic>{}},
    };

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

/// Text as a reader sees it, with the bidirectional isolates stripped and spans flattened.
String plain(String value) => value.replaceAll('\u2066', '').replaceAll('\u2069', '');

Iterable<String> _raw(WidgetTester tester) => tester
    .widgetList<Text>(find.byType(Text))
    .map((widget) => widget.data ?? widget.textSpan?.toPlainText() ?? '');

Iterable<String> _texts(WidgetTester tester) => _raw(tester).map(plain);

bool hasText(WidgetTester tester, String needle) =>
    _texts(tester).any((text) => text.contains(needle));


/// Every label on the screen that was given fewer lines than its text needs.
///
/// `layout_fit.dart`'s `clippedIn` answers the same question and cannot be used here: it reads
/// `node.maxLines!`, and a paragraph with no line limit that exceeded its box — which the entity
/// menu's own item does at one and a half times the text size — makes it throw rather than report.
/// Reported rather than worked around, because the helper is shared.
///
/// A paragraph with no `maxLines` is skipped: it was not clipped by a line limit, and whether it
/// fits its box vertically is what the overflow assertion beside this one answers.
List<String> _clippedLabels(WidgetTester tester) {
  final out = <String>[];

  void walk(RenderObject node) {
    final limit = node is RenderParagraph ? node.maxLines : null;

    if (node is RenderParagraph && limit != null && node.didExceedMaxLines) {
      final wanted = node.getMaxIntrinsicWidth(double.infinity);
      final given = node.size.width * limit;

      if (wanted > given) {
        out.add('"${node.text.toPlainText()}" had ${given.toStringAsFixed(0)}pt '
            'over $limit line(s) and wanted ${wanted.toStringAsFixed(0)}pt');
      }
    }

    node.visitChildren(walk);
  }

  for (final element in find.byType(OtherTaxesScreen).evaluate()) {
    final render = element.renderObject;
    if (render != null) walk(render);
  }

  return out;
}

void main() {
  /// A fixed day inside Q4 2026, so the period the screen asks for is stated by the test rather
  /// than by the day it runs.
  final now = DateTime.utc(2026, 11, 14);

  Future<_Client> open(
    WidgetTester tester,
    Map<String, dynamic> position, {
    String locale = 'en',
    List<int> entities = const [1],
    Size size = const Size(900, 6000),
    double textScale = 1.0,
    ThemeData? theme,
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    final client = _Client(position, entities: entities);
    final auth = AuthController(store: _FakeStore(), httpClient: client);
    await auth.bootstrap(biometricRequired: false);

    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      MediaQuery(
        data: MediaQueryData(size: size, textScaler: TextScaler.linear(textScale)),
        child: MaterialApp(
          theme: theme ?? AppTheme.light(),
          locale: Locale(locale),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: OtherTaxesScreen(auth: auth, now: now, filters: FiltersController()),
        ),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    return client;
  }

  group('Every tax is on the screen', () {
    testWidgets('including the two this platform cannot measure', (tester) async {
      await open(tester, _position());

      expect(find.text('Withholding tax'), findsWidgets);
      expect(find.text('Payroll tax'), findsWidgets);
      expect(find.text('Customs duty'), findsWidgets);

      // And the reason, in the server's own words, rather than a generic "not available".
      expect(hasText(tester, 'no wage base to measure'), isTrue);
      expect(hasText(tester, 'no customs values and no tariff codes'), isTrue);
    });

    testWidgets('and not one of them reads as nought', (tester) async {
      await open(tester, _position());

      /*
       * The single substitution this whole endpoint exists to prevent. A zero anywhere on this
       * screen would be a figure nobody computed, presented as a tax.
       *
       * Matched as a whole figure rather than as a substring: "1,000.000 KWD" ends in "0.000 KWD",
       * and an assertion that did not say so would fail on the one honest figure on the screen.
       */
      final zero = RegExp(r'(^|[^\d.,])0(\.0+)?\s*(KWD|AED)');

      for (final text in _texts(tester)) {
        expect(zero.hasMatch(text), isFalse, reason: text);
      }
    });

    testWidgets('a tax the payload omits says so rather than vanishing', (tester) async {
      await open(tester, _position(omitCustoms: true));

      // Still three taxes: a row quietly absent is indistinguishable from a tax that does not
      // exist, and this one does.
      expect(find.text('Customs duty'), findsWidgets);
      expect(hasText(tester, 'The server sent nothing about this tax'), isTrue);
      expect(find.text('Nothing on record'), findsOneWidget);
    });
  });

  group('The two silences stay apart', () {
    testWidgets('a rule we cannot apply is not the same word as no rule at all', (tester) async {
      await open(tester, _position());

      // Payroll: a rate is in force and the base is not mirrored. Customs: neither.
      expect(find.text('Rules only'), findsOneWidget);
      expect(find.text('Nothing on record'), findsOneWidget);

      // The rate this platform cannot apply is still listed, with the version id §33 asks for.
      expect(hasText(tester, 'payroll.social'), isTrue);
      expect(hasText(tester, '5.00%'), isTrue);
      expect(hasText(tester, 'v413'), isTrue);

      // And where no rule exists, that is said in words rather than left as an empty list.
      expect(hasText(tester, 'No approved rule states a rate for this tax'), isTrue);

      // The refusal once per tax, not twice. Payroll's estimate inherits the base's reason, and
      // printing it under both headings makes one refusal look like two separate problems.
      expect(
        _texts(tester).where((text) => text.contains('no wage base to measure')).length,
        1,
      );
    });
  });

  group('The lead figure', () {
    testWidgets('is the withholding estimate, in full, with its proxy basis', (tester) async {
      await open(tester, _position());

      // Three decimals, because the dinar takes three. A global two would print 100.00 and lose
      // the fils, which is a different figure.
      expect(hasText(tester, '100.000'), isTrue);
      expect(hasText(tester, 'KWD'), isTrue);
      expect(find.text('Estimated'), findsOneWidget);

      // The sentence that stops the estimate being read as a determination.
      expect(hasText(tester, 'proxy for tax residence'), isTrue);
      expect(hasText(tester, 'not a return'), isTrue);

      // The base is shown beside it rather than instead of it: one is the measurement the rate was
      // applied to, the other is the result.
      expect(hasText(tester, '1,000.000'), isTrue);
    });

    testWidgets('reads as unavailable when nothing can be estimated, and the region stays', (
      tester,
    ) async {
      await open(
        tester,
        _position(
          withholding: {
            'tax': 'withholding',
            'base': _notMirrored(
              'withholding',
              'This legal entity records no country, so there is nothing to measure a supplier '
                  'against.',
              'لا يسجّل هذا الكيان القانوني دولة.',
            ),
            'estimated': _notMirrored(
              'withholding',
              'This legal entity records no country.',
              'لا يسجّل هذا الكيان القانوني دولة.',
            ),
            'rules_in_force': const <dynamic>[],
            'excluded_for_unknown_residence': null,
          },
        ),
      );

      // Named, not blank: a hero that disappears leaves a gap, and a gap where a figure was reads
      // as nought.
      expect(find.text('Not available'), findsOneWidget);
      expect(hasText(tester, 'nothing to measure a supplier against'), isTrue);
      expect(hasText(tester, '100.000'), isFalse);
    });
  });

  group('Suppliers excluded for an unrecorded country', () {
    testWidgets('are counted on the screen, with their amount and its currency', (tester) async {
      await open(
        tester,
        _position(
          excluded: {
            'supplier_document_groups': 3,
            'amount': '400.000',
            'reason': 'These supplier documents name a partner whose country is not recorded, so '
                'this platform cannot say whether they are resident.',
            'reason_ar': 'هذه مستندات موردين لا تسجَّل دولة شركائها.',
          },
        ),
      );

      expect(find.text('Excluded for unrecorded country'), findsOneWidget);
      expect(hasText(tester, '3 supplier documents'), isTrue);
      // The block carries no currency of its own; the code comes from the payload one level up,
      // and a figure in a mixed-currency product without its code is a guess waiting to be made.
      expect(hasText(tester, '400.000'), isTrue);
      expect(hasText(tester, 'cannot say whether they are resident'), isTrue);
    });

    testWidgets('keep their count when their amount could not be added up', (tester) async {
      await open(
        tester,
        _position(
          excluded: {
            'supplier_document_groups': 2,
            'amount': null,
            'reason': 'Excluded rather than assumed either way.',
            'reason_ar': 'مستبعَدة لا مفترَضة في أحد الاتجاهين.',
          },
        ),
      );

      expect(hasText(tester, '2 supplier documents'), isTrue);
      expect(hasText(tester, 'cannot be added together'), isTrue);

      // Not nought, and not a dropped block: a base short of suppliers has to say so. A whole
      // figure again, because the withholding base on this same screen is 1,000.000.
      final zero = RegExp(r'(^|[^\d.,])0(\.0+)?\s*KWD');

      for (final text in _texts(tester)) {
        expect(zero.hasMatch(text), isFalse, reason: text);
      }
    });

    testWidgets('are absent entirely when the server sent none', (tester) async {
      await open(tester, _position());

      // No exclusion is not an exclusion of nought.
      expect(find.text('Excluded for unrecorded country'), findsNothing);
    });
  });

  group('A reader without the figure permissions', () {
    testWidgets('sees the figures named, and is not told the platform cannot measure them', (
      tester,
    ) async {
      await open(
        tester,
        _position(
          withholding: {
            'tax': 'withholding',
            'base': _withheld('finance.view_tax'),
            'estimated': _withheld('legal.view_financial_exposure'),
            'rules_in_force': [_rule('withholding.services', 411, '10')],
            'excluded_for_unknown_residence': null,
          },
        ),
      );

      expect(find.text('Permission needed'), findsOneWidget);
      expect(hasText(tester, '1,000.000'), isFalse);

      // BOTH grants, because the two halves cost different ones: naming only the base's would
      // send a reader to ask for the wrong permission.
      expect(hasText(tester, 'finance.view_tax'), isTrue);
      expect(hasText(tester, 'legal.view_financial_exposure'), isTrue);

      /*
       * Two, not three. A figure this reader may not see is not a figure the platform cannot
       * derive, and counting it as one makes a claim about the product out of a claim about them.
       */
      expect(hasText(tester, '2 of 3 cannot be measured'), isTrue);
      expect(hasText(tester, '3 of 3'), isFalse);
    });
  });

  group('In Arabic', () {
    testWidgets('the states, the sentences and the notes are the reader own language', (
      tester,
    ) async {
      await open(tester, _position(), locale: 'ar');

      expect(find.text('القواعد فقط'), findsOneWidget);
      expect(find.text('لا شيء مسجَّل'), findsOneWidget);
      expect(find.text('ضريبة الاستقطاع'), findsWidgets);
      expect(hasText(tester, 'لا يوجد وعاء أجور'), isTrue);
      expect(hasText(tester, 'لضريبة المبيعات موقفها الخاص'), isTrue);
    });

    testWidgets('a figure inside Arabic prose is isolated', (tester) async {
      await open(tester, _position(), locale: 'ar');

      // Without the isolate the bidirectional algorithm moves the digits' neighbours to the far
      // end of the line, which looks like a bug and sometimes is a different number. Asserted on
      // the RAW text, before the isolates are stripped.
      final isolated = _raw(
        tester,
      ).where((text) => text.contains('\u2066') && text.contains('\u2069'));

      expect(isolated, isNotEmpty, reason: 'no composed sentence carries a bidi isolate');
      expect(
        isolated.any((text) => text.contains('من')),
        isTrue,
        reason: 'the denominator sentence is not isolated',
      );
    });
  });

  group('What it asks the server', () {
    testWidgets('one period, both dates, and no company selection', (tester) async {
      final client = await open(tester, _position());

      // The server requires both and defaults neither: the first thing anybody does with a tax
      // figure is copy it onto a return, and a figure under a period nobody chose is the worst
      // thing to copy. Q4 2026, from the date this test states.
      expect(client.queries['/legal/entities/11/other-taxes'], {
        'from': '2026-10-01',
        'to': '2026-12-31',
      });

      // Which companies count is the server's answer, not the reader's.
      expect(client.queries['/legal/entities/11/other-taxes']!.containsKey('companies'), isFalse);
    });
  });

  group('With no legal entity', () {
    testWidgets('it is a different screen, not three taxes nobody is measured against', (
      tester,
    ) async {
      await open(tester, _position(), entities: const []);

      expect(find.text('No legal entity yet'), findsOneWidget);
      expect(find.text('Withholding tax'), findsNothing);
    });
  });

  group('In the dark theme', () {
    testWidgets('the same words are on the screen, in Arabic too', (tester) async {
      /*
       * A tint that reads as attention on white often disappears on #0B1120, and a border that
       * structures a light layout vanishes in dark. The words are what this screen is carried by,
       * so the assertion is that none of them is lost — and this is the cheap half: a dark theme
       * is still judged by looking, and these fixtures are what a reviewer renders.
       */
      await open(tester, _position(), locale: 'ar', theme: AppTheme.dark());

      expect(tester.takeException(), isNull);
      expect(find.text('القواعد فقط'), findsOneWidget);
      expect(find.text('لا شيء مسجَّل'), findsOneWidget);
      expect(hasText(tester, '100.000'), isTrue);
      expect(hasText(tester, 'لا يوجد وعاء أجور'), isTrue);
    });
  });

  group('On a real handset', () {
    testWidgets('nothing overflows at one and a half times the text size', (tester) async {
      // A finance app's audience often reads at larger than default sizes, and a Flutter overflow
      // is a thrown exception rather than a quietly clipped pixel.
      await open(
        tester,
        _position(
          excluded: {
            'supplier_document_groups': 3,
            'amount': '400.000',
            'reason': 'These supplier documents name a partner whose country is not recorded.',
            'reason_ar': 'هذه مستندات موردين لا تسجَّل دولة شركائها.',
          },
        ),
        size: const Size(390, 7000),
        textScale: 1.5,
      );

      expect(tester.takeException(), isNull);
      expect(_clippedLabels(tester), isEmpty);
    });
  });
}
