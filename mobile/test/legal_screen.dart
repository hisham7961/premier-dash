/// Opening one page of the Legal & Compliance Center in a test and reading it as a reader would.
///
/// The page stands in its real frame, on the app's own request layer, over answers the test states;
/// the web's `testing/openPage.mjs` is the same thing there. A request nobody answered fails the
/// test, because a page drawn over a refusal nobody meant proves nothing about the page.
///
/// ```dart
/// final page = await openLegalScreen(tester, LegalModule.thresholds, answers: {
///   '/legal/entities/1/thresholds': {'data': {…}, 'meta': {…}},
///   'POST /legal/obligations': (request) => {'data': {'id': 7}},
///   '/legal/entities/1/thresholds/forecast': 403,
/// }, locale: 'ar');
///
/// expect(page.says('Limit reached'), isTrue);
/// expect(page.driftingFigures(), isEmpty);
/// ```
library;

import 'dart:async';
import 'dart:convert';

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
import 'package:premier_dashboard/ui/kit/bar.dart' show PlaceKey;
import 'package:premier_dashboard/ui/kit/kit.dart'
    show RegisterLine, RoundAct, ScopePick, Signs, StateLine;
import 'package:premier_dashboard/ui/screens/center/title_of_whom.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'adviser_doors.dart';
import 'fonts.dart';
import 'reader_pages.dart';

/// One request the page made.
typedef Asked = ({String method, String path, Map<String, String> query, Object? body, Uri url});

/// `GET /legal/entities`: the entities the reader may choose between. The first has books.
Map<String, dynamic> legalEntities([List<Map<String, dynamic>> entities = const [{}]]) => {
  'data': [
    for (final (index, entity) in entities.indexed)
      {
        'id': index + 1,
        'kind': 'registered',
        'status': 'active',
        'name': 'First Trading Company W.L.L.',
        'name_ar': 'شركة الأولى للتجارة ذ.م.م',
        'country_code': 'KW',
        'functional_currency': 'KWD',
        'company_links': [
          {'id': 1, 'company_id': 1, 'company_name': 'First Trading', 'link_state': 'verified'},
        ],
        ...entity,
      },
  ],
  'meta': {'registered': entities.length, 'planned': 0},
};

/// The names pages about the whole entity are given to an adviser under, as the server has them.
const wholePages = [
  'compliance_standing',
  'tax_position',
  'tax_registrations',
  'tax_thresholds',
  'corporate_file',
  'governance',
  'risk_picture',
  'law',
  'report:requirements',
];

/// An engagement as `/auth/me` names it to the adviser from outside it was given to: with the first
/// of [legalEntities], for its papers, and standing.
Map<String, dynamic> engagement([Map<String, dynamic> over = const {}]) => {
  'id': 4,
  'state': 'standing',
  'state_label': {'name': 'In force', 'name_ar': 'سارٍ'},
  'discipline': 'law',
  'discipline_label': {'name': 'Law', 'name_ar': 'القانون'},
  'purpose': 'Reading the contracts of the year before they are renewed.',
  'from': '2026-01-01',
  'until': '2026-12-31',
  'areas': const ['documents'],
  // Every page about the whole entity that can be given by name, unless a test says which.
  'pages': wholePages,
  'pages_to_take': const <String>[],
  'opens': const <String>[],
  'copies': false,
  'ended_at': null,
  'entity': const {
    'id': 1,
    'name': 'First Trading Company W.L.L.',
    'name_ar': 'شركة الأولى للتجارة ذ.م.م',
  },
  'permissions': const ['legal.view'],
  ...over,
};

/// `GET /auth/me`: somebody who works here, or an adviser from outside with what they were engaged for.
/// [given] is what somebody who works here was given for named companies only.
Map<String, dynamic> signedIn({
  String locale = 'en',
  List<String> permissions = const ['legal.view'],
  Map<String, List<int>> given = const {},
  List<Map<String, dynamic>> companies = const [],
  List<Map<String, dynamic>>? engagements,
}) => {
  'data': withPages({
    'id': 1,
    'name': 'Reader',
    'email': 'reader@example.test',
    'locale': locale,
    'permissions': permissions,
    'company_permissions': given,
    'companies': companies,
    if (engagements != null) ...{'from_outside': true, 'engagements': engagements},
  }),
};

/// What a record the legal officer made says of that, as every kind of record carries it.
Map<String, dynamic> fromTheOfficer({
  Map<String, String> because = const {
    'code': 'letters',
    'en': 'Letters to answer',
    'ar': 'خطابات تنتظر الرد',
  },
  Map<String, String> standsAs = const {'code': 'draft', 'en': 'Draft', 'ar': 'مسودة'},
}) => {
  'part': const {'code': 'made', 'en': 'Made', 'ar': 'أنشأه'},
  'stands_as': standsAs,
  'because': because,
  'rests_on': null,
  'at': '2026-12-20T08:00:00+00:00',
  'run': const {'id': 5, 'to': '/legal/officer/runs/5?entity=1'},
};

/// `GET /legal/choices/view`: the places and the activities a register can be narrowed to.
Map<String, dynamic> legalChoices() => {
  'data': {
    'places': [
      for (final (id, parent, level, name, nameAr, own) in const [
        (1, null, 'country', 'Kuwait', 'الكويت', true),
        (2, null, 'country', 'Oman', 'عُمان', false),
        (3, null, 'country', 'United Arab Emirates', 'الإمارات العربية المتحدة', true),
        (4, 3, 'emirate', 'Dubai', 'دبي', true),
        (5, 4, 'free_zone', 'Example Free Zone', 'المنطقة الحرة المثال', false),
      ])
        {
          'id': id,
          'parent_id': parent,
          'level': level,
          'name': name,
          'name_ar': nameAr,
          'is_yours': own,
        },
    ],
    'activities': const [
      {'code': 'cosmetics', 'label': 'Cosmetics', 'label_ar': 'مستحضرات التجميل'},
      {'code': 'import_export', 'label': 'Import and export', 'label_ar': 'الاستيراد والتصدير'},
    ],
  },
};

/// `GET /legal/product-priorities`, for one Odoo account unless told of more: nothing lacking and
/// nothing without a file.
Map<String, dynamic> productPriorities([List<Map<String, dynamic>> accounts = const [{}]]) => {
  'data': [
    for (final (index, account) in accounts.indexed)
      {
        'id': index + 1,
        'name': 'Example account ${index + 1}',
        'companies': const ['First Trading'],
        'sales': const {
          'from': '2025-12-23',
          'to': '2026-12-22',
          'ranked': 5,
          'read_from': null,
          'withheld': null,
        },
        'purchases': const {'withheld': null},
        'on_file': const {'total': 0, 'rows': <dynamic>[]},
        'without_a_file': const {'total': 0, 'rows': <dynamic>[]},
        ...account,
      },
  ],
  'meta': const {'as_of': '2026-12-22', 'most': 50},
};

/// A figure as the server sends one.
Map<String, dynamic> money(String value, [Map<String, dynamic> over = const {}]) => {
  'state': 'ok',
  'value': value,
  'currency': 'KWD',
  'decimals': 3,
  ...over,
};

Map<String, dynamic> estimate(
  String value, {
  String basis = 'Approved rates applied to recorded sales.',
  String basisAr = 'نِسب معتمدة على مبيعات مسجَّلة.',
}) => money(value, {'state': 'estimated', 'basis': basis, 'basis_ar': basisAr});

Map<String, dynamic> unavailable(String reason, [String? detail, String? detailAr]) => {
  'state': 'unavailable',
  'value': null,
  'reason': reason,
  'detail': detail,
  'detail_ar': detailAr,
};

var _fontsAreLoaded = false;

/// The page of [module] as somebody holding [permissions] opens it, or as an adviser from outside
/// does under [engagements]. Theirs asks for nothing that the server would refuse every adviser.
///
/// [answers] maps a path, or a method and a path, to what the server sends: a payload, a status, a
/// status and the payload it arrived with, or a function of the request that returns any of them.
/// [otherwise] is the answer to everything they leave out, for a test of what no answer tells.
Future<LegalScreen> openLegalScreen(
  WidgetTester tester,
  LegalModule module, {
  required Map<String, Object> answers,
  Object? otherwise,
  Widget Function(AuthController auth, FiltersController filters)? page,
  String locale = 'en',
  List<String> permissions = const ['legal.view'],
  Map<String, List<int>> given = const {},
  List<Map<String, dynamic>>? engagements,
  List<Map<String, dynamic>> companies = const [],
  Map<String, dynamic>? entities,
  Size size = const Size(390, 6000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) async {
  // Off the test's own clock: reading a font waits for the disk, which that clock never reaches.
  if (!_fontsAreLoaded) await tester.runAsync(loadTestFonts);
  _fontsAreLoaded = true;

  SharedPreferences.setMockInitialValues({
    'premier.server_base': 'https://fixtures.test/api/v1',
    'premier.locale': locale,
  });

  final server = _Server({
    '/auth/me': signedIn(
      locale: locale,
      permissions: permissions,
      given: given,
      companies: companies,
      engagements: engagements,
    ),
    '/companies': {'data': <dynamic>[]},
    '/legal/entities': entities ?? legalEntities(),
    // Where the app reports a failure, so that a failing test says one thing and not two.
    'POST /client-errors': <String, dynamic>{},
    ...answers,
  }, otherwise);
  final auth = AuthController(store: _Store(), httpClient: server);
  final filters = FiltersController();
  auth.companiesOnShow = () => filters.companiesOnShow;
  await auth.bootstrap(biometricRequired: false);
  server.asked.clear();

  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  addTearDown(
    () => expect(server.unanswered, isEmpty, reason: 'the page asked for what no answer was given'),
  );
  if (engagements != null) {
    addTearDown(
      () => expect(
        [
          for (final one in server.asked)
            if (!answersAdvisers(one.method, one.path)) '${one.method} ${one.path}',
        ],
        isEmpty,
        reason: 'the server refuses these to an adviser, and writes down that they asked',
      ),
    );
  }

  await tester.pumpWidget(
    MaterialApp(
      // A test that opens the app twice opens it twice, and not the second time on top of what the
      // first left in the navigator.
      key: UniqueKey(),
      theme: withTestFont(brightness == Brightness.light ? AppTheme.light() : AppTheme.dark()),
      locale: Locale(locale),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      builder: (context, child) => MediaQuery(
        data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
        child: child!,
      ),
      home: page?.call(auth, filters) ?? module.screen(auth, filters),
    ),
  );

  final screen = LegalScreen._(tester, server);
  await screen.settle();

  return screen;
}

class LegalScreen {
  LegalScreen._(this.tester, this._server);

  final WidgetTester tester;
  final _Server _server;

  /// What the page has asked the server for since it was opened, in order.
  List<Asked> get asked => _server.asked;

  /// Until what is on its way has arrived and been drawn.
  Future<void> settle() async {
    for (var i = 0; i < 12; i++) {
      await tester.pump(const Duration(milliseconds: 80));
    }
  }

  static String _written(Text text) => text.data ?? text.textSpan?.toPlainText() ?? '';

  /// Without the marks that hold a figure together and without the space that holds a count to the word
  /// it counts. Both are typesetting and neither is a word of the sentence: a test reads what is said,
  /// and `strings_test.dart` is where it is held that the count and its word stay on one line.
  static String _plain(Text text) => _bare(_written(text));

  /// The same for a word that is not drawn by a `Text` of its own: the name or the answer of a choice.
  static String _bare(String said) =>
      said.replaceAll(RegExp('[\u200b\u2066-\u2069]'), '').replaceAll('\u00A0', ' ');

  Iterable<Text> get _texts => tester.widgetList<Text>(find.byType(Text));

  Iterable<String> get _lines => _texts.map(_written);

  /// Every line on the screen, without the invisible marks that hold a figure together, and every choice of
  /// what the page is shown for, as whoever hears the page hears it: the name of the choice, then what it
  /// is set to. The eye reads the value in the pill and the name from its place on the line; the ear is
  /// told both, which is what `ScopePick` puts in its own label.
  List<String> get lines => [
    ..._texts.map(_plain),
    // What the one line of a register holds folded. A screen reader hears all of it at once and a finger
    // opens it, so it is on the screen whether or not this test has pressed it.
    for (final cautions in [
      for (final one in tester.widgetList<StateLine>(find.byType(StateLine))) one.cautions,
      for (final one in tester.widgetList<RegisterLine>(find.byType(RegisterLine))) one.cautions,
    ])
      for (final caution in cautions) ...[
        caution.title.replaceAll('\u00A0', ' '),
        for (final said in caution.body.split('\n')) said.replaceAll('\u00A0', ' '),
      ],
    // A pick is a control, not something the page says: what it stands for is read from its own name.
    // Its answer is not a line of the page — a test that asks what a page says while the server has
    // refused it would otherwise read the company the reader picked as a thing the page told them.
    for (final one in tester.widgetList<ScopePick>(find.byType(ScopePick))) _bare(one.label),
    for (final one in tester.widgetList<TitleOfWhom>(find.byType(TitleOfWhom)))
      _bare(one.whose.label),
  ];

  /// What one folded line holds as points of its own, which a screen reader hears with it as well.
  Iterable<String> get _points => [
    for (final one in tester.widgetList<StateLine>(find.byType(StateLine)))
      for (final caution in one.cautions)
        for (final said in caution.points) said.replaceAll('\u00A0', ' '),
  ];

  bool says(String words) => [...lines, ..._points].any((line) => line.contains(words));

  /// How many lines contain these words.
  int times(String words) => lines.where((line) => line.contains(words)).length;

  /// The figures an Arabic sentence would rearrange: a sign, a per-cent sign or a currency code
  /// beside digits that nothing keeps apart from the words around them. Empty on a sound page.
  ///
  /// A sentence set apart whole is read like any other: the marks around it keep nothing inside it
  /// in order.
  List<String> driftingFigures() {
    final innermost = RegExp('[\u2066-\u2068]([^\u2066-\u2069]*)\u2069');
    final figure = RegExp(r'[-+−]\d[\d.,]*|\d[\d.,]*\s?%|\d[\d.,]*\s[A-Z]{3}\b');
    final found = <String>[];
    void read(String words) {
      if (RegExp('[\u0600-\u06ff]').hasMatch(words)) {
        found.addAll([for (final match in figure.allMatches(words)) match[0]!]);
      }
    }

    for (var line in _lines) {
      for (var held = innermost.firstMatch(line); held != null; held = innermost.firstMatch(line)) {
        read(held[1]!);
        line = line.replaceRange(held.start, held.end, ' ');
      }
      read(line);
    }

    return found;
  }

  /// What says exactly this, but for the invisible marks [lines] leaves out as well.
  Finder _saying(String label) => find.byWidgetPredicate(
    (widget) =>
        widget is Text && _plain(widget) == label ||
        widget is ScopePick && widget.label == label ||
        // Whose records are read stands under the name of the page, and is pressed there.
        widget is Tooltip && (widget.message?.startsWith('$label: ') ?? false) ||
        // The bar writes the name of the place that is read, and draws the others by their signs.
        widget is PlaceKey && widget.place.name == label ||
        // A round button is a sign, and says what it does to whoever hears the page or rests on it.
        widget is RoundAct && widget.says == label,
    description: 'text "$label"',
  );

  /// Looks for something in a register. The field stands in a sheet behind the choice that says what can
  /// be looked for, so it costs no row of the page to the readers — most of them — who are not typing.
  Future<void> look(String words) async {
    final pick = find.byWidgetPredicate(
      (widget) => widget is ScopePick && widget.sign == Signs.search,
      description: 'the choice that searches',
    );
    expect(pick, findsWidgets, reason: 'this register cannot be searched');
    await tester.tap(pick.last);
    await settle();
    await tester.enterText(find.byType(TextField).last, words);
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await settle();
  }

  /// Reads on in a register: the reader comes down the page, and the next page comes while they are
  /// looking at the rows above it. A register no longer keeps a button at its foot for this.
  Future<void> readOn() async {
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -2000));
    await tester.pump();
    await settle();
  }

  /// What one choice of a register's line narrows it to, or its own name where it narrows nothing.
  ///
  /// A pick is a control, so it is asked after by name rather than read out of [lines]: what a page says
  /// is what it tells the reader, and not the company or the state the reader picked.
  String? narrowedTo(String label) {
    final picks = tester
        .widgetList<ScopePick>(find.byType(ScopePick))
        .where((one) => _bare(one.label) == label);
    expect(picks, isNotEmpty, reason: 'no choice of the line says "$label"');

    return _bare(picks.first.value);
  }

  /// Takes back what one choice of a register's line narrows it to, by the press that choice carries. A
  /// register is widened from the choice that narrowed it, which is where a reader's eye and thumb are,
  /// and no longer from a button at the head of the sheet below.
  Future<void> widen(String label) async {
    final pick = find.byWidgetPredicate(
      (widget) => widget is ScopePick && widget.label == label,
      description: 'the choice "$label"',
    );
    expect(pick, findsWidgets, reason: 'no choice of the line says "$label"');
    final clear = find.descendant(of: pick.last, matching: find.byType(IconButton));
    expect(
      clear,
      findsWidgets,
      reason: 'the choice "$label" is not set, so there is nothing to take back',
    );
    await tester.tap(clear.last);
    await settle();
  }

  /// The last that says it, or the [first].
  Future<void> tap(String label, {bool first = false}) async {
    final every = _saying(label);
    expect(every, findsWidgets, reason: 'nothing to press says "$label"');
    final found = first ? every.first : every;
    // What is in view is pressed where it stands: a day of a calendar would be moved out of its month.
    if (found.last.hitTestable().evaluate().isEmpty) {
      await tester.ensureVisible(found.last);
      // The page or the sheet has moved for it, and it is pressed where it stands afterwards.
      await tester.pump();
    }
    await tester.tap(found.last);
    await settle();
  }

  /// Presses what sends a file. It is read from the disk, which the test's own clock never reaches.
  ///
  /// How long that takes is up to the machine, so this waits for what is asked of the server and
  /// then for it to fall quiet. Where nothing is asked it gives up after three seconds.
  Future<void> send(String label) async {
    final before = asked.length;
    await tester.runAsync(() async {
      await tap(label);

      var seen = before;
      var quiet = 0;
      for (var i = 0; i < 75 && (seen == before || quiet < 5); i++) {
        await Future<void>.delayed(const Duration(milliseconds: 40));
        quiet = asked.length == seen ? quiet + 1 : 0;
        seen = asked.length;
      }
    });
    await settle();
  }

  /// Fills in the field with this label, which stands in the field or, where it is long, above it.
  Future<void> enter(String label, String value) async {
    final inside = find.ancestor(of: _saying(label), matching: find.byType(TextField));
    final under = find.descendant(
      of: find.byWidgetPredicate(
        (widget) => widget is Semantics && widget.properties.label == label,
      ),
      matching: find.byType(TextField),
    );
    final field = inside.evaluate().isEmpty ? under : inside;
    expect(field, findsOneWidget, reason: 'there is no field labelled "$label"');
    await tester.enterText(field, value);
    await settle();
  }
}

class _Server extends http.BaseClient {
  _Server(this._answers, this._otherwise);

  final Map<String, Object> _answers;
  final Object? _otherwise;
  final asked = <Asked>[];
  final unanswered = <String>{};

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    final Asked question = (
      method: request.method,
      path: path,
      query: request.url.queryParameters,
      body: switch (request) {
        final http.Request sent when sent.body.isNotEmpty => jsonDecode(sent.body),
        // A file and what was written about it, under the names they were sent by.
        final http.MultipartRequest sent => {
          ...sent.fields,
          for (final file in sent.files) file.field: file.filename,
        },
        _ => null,
      },
      url: request.url,
    );
    asked.add(question);

    final known =
        _answers['${request.method} $path'] ??
        (request.method == 'GET' ? _answers[path] : null) ??
        (path.startsWith('/auth/pages/') ? whyClosed(path.split('/').last) : null) ??
        _otherwise;
    final answer = known is Function
        ? await (known as FutureOr<Object> Function(Asked))(question)
        : known;
    if (answer == null) unanswered.add('${request.method} $path');

    final (status, body) = switch (answer) {
      null => (500, {'message': 'No answer for ${request.method} $path'}),
      final int refused => (refused, {'message': 'Refused'}),
      final (int, Object) refused => refused,
      final Object sent => (200, sent),
    };

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      status,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

class _Store extends SecureStore {
  String? _recovery;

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

  @override
  Future<String?> readRecovery() async => _recovery;

  @override
  Future<void> writeRecovery(String kept) async => _recovery = kept;

  @override
  Future<void> clearRecovery() async => _recovery = null;
}
