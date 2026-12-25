/// What the studio is answered, as `StudioPages` of the server printed it for the web: the same file, so that
/// both clients stand on one shape.
library;

import 'dart:convert';
import 'dart:io';

import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';

final Json _records = mapOf(
  jsonDecode(File('../backend/resources/js/testing/workforceStudio.json').readAsStringSync()),
);

/// A copy of its own, to be changed at will.
Json studioRecord(String name) => mapOf(jsonDecode(jsonEncode(_records[name])));

const studioOffice = '/workforce/offices/21';

/// The versions of the records: Reem, a draft of a role; Dana, begun from nothing; Bilal, waiting for a review;
/// and a later version of his.
const reem = 247;
const dana = 249;
const bilal = 248;
const later = 253;

List<Json> get _skills => {
  for (final record in const ['builder', 'reviewed'])
    for (final one in rowsOf(mapOf(studioRecord(record)['names'])['skills']))
      one['key']: <String, dynamic>{
        ...one,
        'purpose': null,
        'purpose_ar': null,
        'ready': one['key'] != 'tax_position',
        'why': one['key'] == 'tax_position' ? 'something_is_missing' : null,
        'said': null,
      },
}.values.toList();

Json employed(int id, String name, String nameAr, [Json more = const {}]) => {
  ...mapOf(rowsOf(rowsOf(studioRecord('studio')['stages']).first['employees']).first['employee']),
  'id': id,
  'employee_id': id + 100,
  'name': name,
  'name_ar': nameAr,
  'state': 'active',
  'lock_version': 4,
  'may': const <String>[],
  ...more,
};

Json proposal([Json more = const {}]) => {
  'key': 'appoint:receivables_analyst',
  'kind': {'key': 'appoint', 'name': 'Take in an employee', 'name_ar': 'تعيين موظف'},
  'weight': 60,
  'role': {
    'key': 'receivables_analyst',
    'name': 'Receivables Analyst',
    'name_ar': 'محلل الذمم المدينة',
    'about': 'Follows what customers owe.',
    'about_ar': 'يتابع ما على العملاء.',
  },
  'skill': null,
  'employees': const <Object>[],
  'reasons': [
    {
      'key': 'overdue_receivables',
      'name': '14 invoices are overdue by more than 30 days',
      'name_ar': '14 فاتورة تأخر سدادها أكثر من 30 يوماً',
      'count': 14,
      'as_of': '2026-12-22',
    },
  ],
  'skills': [
    {
      'key': 'receivables_review',
      'name': 'Receivables review',
      'name_ar': 'مراجعة الذمم المدينة',
      'ready': true,
    },
  ],
  'level': 2,
  'risk': {'key': 'medium', 'name': 'Medium', 'name_ar': 'متوسطة'},
  'cost': {
    'state': 'estimated',
    'usual': '3.200',
    'most': '9.500',
    'currency': 'KWD',
    'said': null,
    'said_ar': null,
  },
  'instead': {'here': const <Object>[], 'shared': const <Object>[]},
  'may': ['begin', 'put_aside'],
  ...more,
};

Json person(int id, String name, String nameAr) => {
  'kind': 'person',
  'id': id,
  'name': name,
  'name_ar': nameAr,
  'may_review': true,
};

Map<String, Object> studioAnswers() {
  final compare = studioRecord('compare');

  return {
    '$studioOffice/studio': {'data': studioRecord('studio')},
    '$studioOffice/studio/choices': {'data': studioRecord('choices')},
    '$studioOffice/studio/roles': {'data': studioRecord('roles')},
    '$studioOffice/studio/beginning': {'data': studioRecord('beginning')},
    '$studioOffice/studio/templates': {'data': _records['templates'] as Object},
    '$studioOffice/studio/templates/4': {'data': studioRecord('template')},
    '$studioOffice/studio/approvers': {'data': studioRecord('approvers')},
    '$studioOffice/studio/approvers/candidates': {
      'data': [person(294, 'Omar Nasser', 'عمر ناصر')],
    },
    '$studioOffice/studio/proposals': {
      'data': {
        'as_of': '2026-12-22',
        'proposals': [proposal()],
        'more': 0,
        'put_aside': const <Object>[],
      },
    },
    '$studioOffice/skills': {
      'data': {'skills': _skills},
    },
    '$studioOffice/employees/pool': {'data': const <Object>[]},
    '$studioOffice/people/candidates': {
      'data': [person(294, 'Omar Nasser', 'عمر ناصر'), person(295, 'Huda Salem', 'هدى سالم')],
    },
    '$studioOffice/employees': {
      'data': [employed(12, 'Mariam', 'مريم'), employed(13, 'Salem', 'سالم')],
      'meta': {'total': 2, 'current_page': 1, 'per_page': 100, 'last_page': 1},
    },
    for (final record in const ['builder', 'bare', 'reviewed'])
      ...() {
        final one = studioRecord(record);
        final id = mapOf(one['version'])['id'];

        return <String, Object>{
          '$studioOffice/versions/$id/builder': {'data': one},
          '$studioOffice/versions/$id/preview': {
            'data': {
              ...studioRecord('preview'),
              'employee': one['employee'],
              'version': one['version'],
            },
          },
        };
      }(),
    '$studioOffice/versions/$later/compare': {'data': compare},
    '$studioOffice/deployments/${mapOf(compare['employee'])['id']}/versions': {
      'data': _records['versions'] as Object,
    },
    '$studioOffice/deployments/${mapOf(compare['employee'])['id']}/history': historyAnswer(),
  };
}

/// Two things that were done, and more before them.
Json historyAnswer({bool more = true}) => {
  'data': [
    {
      'seq': 9,
      'type': 'deployment.placed',
      'at': '2027-05-04T09:00:00+00:00',
      'about': null,
      'facts': {'reviewer_changed': true},
      'who': person(1, 'Lina Haddad', 'لينا حداد'),
      'said': 'صار عملها صحيحاً منذ ربع سنة.',
      'level': 3,
      'department': {'id': 2, 'name': 'Purchasing', 'name_ar': 'المشتريات'},
      'department_from': {'id': 1, 'name': 'Finance', 'name_ar': 'المالية'},
    },
    {
      'seq': 4,
      'type': 'deployment.stage',
      'at': '2027-05-02T09:00:00+00:00',
      'about': null,
      'facts': {'from': 'testing', 'to': 'active', 'why': 'person_left'},
      'who': person(1, 'Lina Haddad', 'لينا حداد'),
      'said': null,
      'level': null,
      'department': null,
      'department_from': null,
    },
  ],
  'meta': {'more': more},
};
