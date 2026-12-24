import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:nirmaan_mobile/api/api_client.dart';
import 'package:nirmaan_mobile/auth/auth_state.dart';
import 'package:nirmaan_mobile/screens/home_shell.dart';
import 'package:nirmaan_mobile/theme/nirmaan_theme.dart';
import 'package:shared_preferences/shared_preferences.dart';

Map<String, dynamic> _delivery(String material, String qty, String unit, String supplier, String no, bool billed) {
  return {
    'material': {'name': material},
    'supplier': {'name': supplier},
    'quantity': qty,
    'unit': unit,
    'number': no,
    'status': billed ? 'billed' : 'counted',
    'received_at': DateTime.now().toUtc().toIso8601String(),
  };
}

final _requests = <String>[];

void main() {
  setUp(() {
    _requests.clear();
    ApiClient.httpClient = MockClient((req) async {
      _requests.add(req.url.path);
      if (req.url.path.endsWith('/complaints/attention')) {
        return http.Response(
          jsonEncode({
            'data': [
              {'project_id': 1, 'project_name': 'Son Signature', 'open_count': 2},
              {'project_id': 2, 'project_name': 'Green Valley', 'open_count': 1},
            ],
            'meta': {'total_open': 3, 'total_overdue': 1},
          }),
          200,
        );
      }
      if (req.url.path.endsWith('/deliveries')) {
        return http.Response(
          jsonEncode({
            'data': [
              _delivery('Cement OPC 53', '500.00', 'bags', 'Mahalaxmi Traders', 'DL-00012', false),
              _delivery('TMT Steel 12mm', '2.50', 'tonne', 'Shree Steel', 'DL-00011', false),
              _delivery('Cement OPC 53', '100.00', 'bags', 'Mahalaxmi Traders', 'DL-00007', true),
            ],
          }),
          200,
        );
      }
      return http.Response('{}', 404);
    });
  });

  Future<void> pumpSupervisorHome(WidgetTester tester) async {
    SharedPreferences.setMockInitialValues({});
    NirmaanColors.use(nirmaanLight);
    tester.view.physicalSize = const Size(1170, 2532);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    final auth = AuthState()
      ..token = 'test'
      ..loading = false
      ..activeProjectId = 1
      ..user = AuthUser(
        id: 1,
        name: '',
        email: 'gj@nirmaan.local',
        roleCode: 'gj',
        roleName: 'Site Supervisor',
        projects: [
          {'id': 1, 'name': 'Son Signature'},
          {'id': 2, 'name': 'Green Valley'},
        ],
      );
    await tester.pumpWidget(
      MaterialApp(
        theme: buildNirmaanTheme(),
        home: HomeShell(auth: auth),
      ),
    );
    await tester.pump();
    await tester.pump();
  }

  testWidgets('Supervisor home shows the summary, actions and recent deliveries', (tester) async {
    await pumpSupervisorHome(tester);

    expect(find.text('Son Signature'), findsOneWidget);
    expect(find.text('Logged today'), findsOneWidget);
    // Three deliveries logged today and three open tickets.
    expect(find.text('3'), findsNWidgets(2));
    expect(find.text('1'), findsOneWidget);
    expect(find.text('Tickets on your other sites'), findsOneWidget);
    expect(find.text('Green Valley · 1 open'), findsOneWidget);
    expect(find.text('Log delivery'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('TMT Steel 12mm'), 240);
    expect(find.text('Cement OPC 53'), findsNWidgets(2));
    expect(find.text('Not billed'), findsNWidgets(2));
    expect(tester.takeException(), isNull);
  });

  testWidgets('Tabs load only when first opened', (tester) async {
    await pumpSupervisorHome(tester);
    final before = _requests.length;
    expect(_requests.where((p) => p.endsWith('/expenses')), isEmpty);

    await tester.tap(find.text('Material').last);
    await tester.pump();
    await tester.pump();

    expect(_requests.length, greaterThan(before));
    expect(find.text('Received this week'.toUpperCase()), findsOneWidget);
    expect(find.text('2 deliveries · 1 not billed'), findsOneWidget);
    expect(find.textContaining('2.5'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Sales home shows CRM actions instead of the web portal', (tester) async {
    SharedPreferences.setMockInitialValues({});
    NirmaanColors.use(nirmaanLight);
    tester.view.physicalSize = const Size(1170, 2532);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);

    ApiClient.httpClient = MockClient((req) async {
      final path = req.url.path;
      if (path.endsWith('/bookings/follow-ups')) {
        return http.Response(
          jsonEncode({
            'data': {
              'overdue': [],
              'today': [
                {
                  'kind': 'enquiry',
                  'id': 9,
                  'title': 'Ramesh Patil',
                  'customer_name': 'Ramesh Patil',
                  'customer_mobile': '9876501234',
                  'next_follow_up_task': 'Call about site visit',
                },
              ],
              'this_week': [],
            },
            'counts': {'overdue': 2, 'today': 1, 'this_week': 0, 'total': 3},
          }),
          200,
        );
      }
      if (path.endsWith('/enquiries')) {
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': 9,
                'name': 'Ramesh Patil',
                'mobile': '9876501234',
                'looking_for': ['2 BHK'],
                'interest': 'Hot',
                'status': 'new',
                'follow_up_badge': 'due',
              },
            ],
            'counts': {'all': 4, 'new': 2, 'in_talks': 1, 'visit_scheduled': 0, 'visited': 1, 'on_hold': 0, 'lost': 0, 'booked': 0},
          }),
          200,
        );
      }
      if (path.endsWith('/bookings')) {
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': 4,
                'customer_name': 'Mehta Family',
                'customer_mobile': '9898989898',
                'agreement_value': 4500000,
                'received_pct': 10,
                'stage': 'booked',
                'approval_status': 'pending',
                'flat': {'label': 'A-101'},
              },
            ],
            'summary': {'pending_bookings': 1},
            'stage_counts': {'booked': 1},
          }),
          200,
        );
      }
      if (path.endsWith('/complaints')) {
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': 7,
                'number': 'C-0007',
                'customer_name': 'Kiran Shah',
                'customer_mobile': '9811111111',
                'type': 'Leakage',
                'priority': 'high',
                'status': 'assigned',
                'fix_by': '2026-12-26',
                'is_overdue': false,
                'flat': {'label': 'B-202'},
              },
            ],
            'counts': {'open': 3},
          }),
          200,
        );
      }
      return http.Response('{}', 404);
    });

    final auth = AuthState()
      ..token = 'test'
      ..loading = false
      ..activeProjectId = 1
      ..user = AuthUser(
        id: 3,
        name: 'Sales',
        email: 'sales@nirmaan.local',
        roleCode: 'ps',
        roleName: 'Sales',
        projects: [
          {'id': 1, 'name': 'Son Signature'},
        ],
      );

    await tester.pumpWidget(
      MaterialApp(
        theme: buildNirmaanTheme(),
        home: HomeShell(auth: auth),
      ),
    );
    await tester.pump();
    await tester.pump();

    expect(find.text('Open web portal'), findsNothing);
    expect(find.text('New enquiry'), findsOneWidget);
    expect(find.text('Due today'), findsOneWidget);
    expect(find.text('Overdue'), findsOneWidget);
    expect(find.text('Booking'), findsNothing);
    expect(find.text('Complaint'), findsNothing);
    expect(find.text('Bookings'), findsWidgets);
    expect(find.text('Complaints'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Ramesh Patil'), 240);
    expect(find.text('Ramesh Patil'), findsOneWidget);
    expect(find.text('Leads'), findsOneWidget);
    expect(find.text('Follow-ups'), findsWidgets);

    await tester.tap(find.text('Leads'));
    await tester.pump();
    await tester.pump();
    expect(find.text('Ramesh Patil'), findsWidgets);
    expect(find.textContaining('2 BHK'), findsOneWidget);

    await tester.tap(find.text('Bookings'));
    await tester.pump();
    await tester.pump();
    expect(find.text('Mehta Family'), findsOneWidget);
    expect(find.text('Waiting for approval'), findsOneWidget);

    await tester.tap(find.text('Tickets'));
    await tester.pump();
    await tester.pump();
    expect(find.textContaining('Kiran Shah'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
