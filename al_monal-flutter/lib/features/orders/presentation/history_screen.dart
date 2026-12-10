import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../../core/theme/app_theme.dart';
import '../../../data/models/order_model.dart';
import 'closed_order_card.dart';
import 'order_detail_screen.dart';
import '../../auth/application/auth_provider.dart';

class HistoryScreen extends StatefulWidget {
  const HistoryScreen({super.key});

  @override
  State<HistoryScreen> createState() => _HistoryScreenState();
}

class _HistoryScreenState extends State<HistoryScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tab;
  final _search = TextEditingController();
  bool _loading = true;
  String? _error;
  Map<String, dynamic>? _summary;
  List<dynamic> _byMonth = [];
  List<dynamic> _byDay = [];
  List<OrderModel> _orders = [];
  Timer? _refreshTimer;
  bool _fetching = false;

  @override
  void initState() {
    super.initState();
    _tab = TabController(length: 3, vsync: this);
    _load();
    _refreshTimer = Timer.periodic(const Duration(seconds: 15), (_) {
      if (mounted &&
          ModalRoute.of(context)?.isCurrent == true &&
          WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed) {
        unawaited(_load(background: true));
      }
    });
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    _tab.dispose();
    _search.dispose();
    super.dispose();
  }

  Future<void> _load({bool background = false}) async {
    if (_fetching) return;
    _fetching = true;
    if (!background && _summary == null) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final api = context.read<AuthProvider>().api;
      final (data, orders) = await (
        api.getRiderHistory(),
        api.getOrders(status: 'done'),
      ).wait;
      if (!mounted) return;
      setState(() {
        _summary = Map<String, dynamic>.from(data['summary'] as Map? ?? {});
        _byMonth = List.from(data['by_month'] as List? ?? []);
        _byDay = List.from(data['by_day'] as List? ?? []);
        _orders = orders;
        _error = null;
        _loading = false;
      });
    } catch (e) {
      if (!mounted || background) return;
      final message = e is Exception
          ? e.toString().replaceFirst('Exception: ', '')
          : 'Could not load history. Please try again.';
      if (_summary != null) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(message)));
      } else {
        setState(() {
          _error = message;
          _loading = false;
        });
      }
    } finally {
      _fetching = false;
    }
  }

  String _money(dynamic v) {
    final n = double.tryParse('$v') ?? 0;
    final cur = _summary?['currency'] ?? 'SAR';
    return '$cur ${n.toStringAsFixed(2)}';
  }

  String _monthLabel(String ym) {
    try {
      final p = ym.split('-');
      const months = [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'May',
        'Jun',
        'Jul',
        'Aug',
        'Sep',
        'Oct',
        'Nov',
        'Dec'
      ];
      return '${months[int.parse(p[1]) - 1]} ${p[0]}';
    } catch (_) {
      return ym;
    }
  }

  String _dayLabel(String ymd) {
    try {
      final p = ymd.split('-');
      const months = [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'May',
        'Jun',
        'Jul',
        'Aug',
        'Sep',
        'Oct',
        'Nov',
        'Dec'
      ];
      return '${int.parse(p[2])} ${months[int.parse(p[1]) - 1]} ${p[0]}';
    } catch (_) {
      return ymd;
    }
  }

  Widget _surface({required Widget child, Color color = AppColors.card}) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: color,
        border: Border.all(color: AppColors.line),
        borderRadius: BorderRadius.circular(16),
      ),
      child: child,
    );
  }

  Widget _metric(String label, String value) {
    return Expanded(
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 6),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: const TextStyle(color: AppColors.textMuted)),
            const SizedBox(height: 4),
            Text(value,
                style: const TextStyle(
                  fontSize: 19,
                  color: AppColors.textDark,
                  fontWeight: FontWeight.w800,
                )),
          ],
        ),
      ),
    );
  }

  Widget _settlementSummary() {
    final summary = _summary;
    return _surface(
      color: AppColors.greenBg,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Awaiting settlement',
              style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 8),
          LayoutBuilder(
            builder: (context, constraints) {
              final metrics = [
                _metric('Pending cash', _money(summary?['total_cash'])),
                _metric('Delivered', '${summary?['total_completed'] ?? 0}'),
                _metric('Paid online', '${summary?['total_clear'] ?? 0}'),
                _metric('COD orders', '${summary?['total_cod_orders'] ?? 0}'),
              ];
              if (constraints.maxWidth >= 600) return Row(children: metrics);
              return Column(
                children: [
                  Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: metrics.sublist(0, 2)),
                  Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: metrics.sublist(2)),
                ],
              );
            },
          ),
        ],
      ),
    );
  }

  Widget _sectionHeading(String title, {String? supportingText}) {
    return Padding(
      padding: const EdgeInsets.only(top: 22, bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: Theme.of(context).textTheme.titleLarge),
          if (supportingText != null)
            Text(supportingText,
                style: const TextStyle(color: AppColors.textMuted)),
        ],
      ),
    );
  }

  Widget _emptyState(IconData icon, String message) {
    return _surface(
      child: Column(
        children: [
          Icon(icon, color: AppColors.primary, size: 28),
          const SizedBox(height: 8),
          Text(message, textAlign: TextAlign.center),
        ],
      ),
    );
  }

  Widget _historyList(String name, List<Widget> slivers) {
    return RefreshIndicator(
      onRefresh: _load,
      child: CustomScrollView(
        key: PageStorageKey(name),
        physics: const AlwaysScrollableScrollPhysics(),
        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
        slivers: [
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
            sliver: SliverToBoxAdapter(child: _settlementSummary()),
          ),
          ...slivers,
          const SliverToBoxAdapter(child: SizedBox(height: 24)),
        ],
      ),
    );
  }

  Widget _ordersTab() {
    final query = _search.text.trim().toLowerCase();
    final orderNumber = query.replaceFirst(RegExp(r'^(?:order\s+)?#?\s*'), '');
    final orders = query.isEmpty
        ? _orders
        : _orders
            .where((order) =>
                (orderNumber.isNotEmpty &&
                    order.id.toString().contains(orderNumber)) ||
                order.customerName.toLowerCase().contains(query))
            .toList();
    return _historyList('order-history', [
      SliverPadding(
        padding: const EdgeInsets.symmetric(horizontal: 16),
        sliver: SliverToBoxAdapter(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _sectionHeading(
                'Order history',
                supportingText:
                    '${orders.length} ${orders.length == 1 ? 'order' : 'orders'}',
              ),
              if (_orders.isNotEmpty) ...[
                TextField(
                  controller: _search,
                  textInputAction: TextInputAction.search,
                  onChanged: (_) => setState(() {}),
                  decoration: InputDecoration(
                    labelText: 'Search by order number or customer',
                    prefixIcon: const Icon(Icons.search_rounded),
                    suffixIcon: _search.text.isEmpty
                        ? null
                        : IconButton(
                            tooltip: 'Clear search',
                            icon: const Icon(Icons.close_rounded),
                            onPressed: () => setState(_search.clear),
                          ),
                  ),
                ),
                const SizedBox(height: 12),
              ],
              if (orders.isEmpty)
                _emptyState(
                  Icons.receipt_long_outlined,
                  query.isEmpty
                      ? 'No completed or cancelled orders yet.'
                      : 'No orders match your search.',
                ),
            ],
          ),
        ),
      ),
      SliverPadding(
        padding: const EdgeInsets.symmetric(horizontal: 16),
        sliver: SliverList(
          delegate: SliverChildBuilderDelegate(
            (context, index) {
              final order = orders[index];
              return Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: ClosedOrderCard(
                  key: ValueKey(order.id),
                  order: order,
                  onTap: () async {
                    await Navigator.push<void>(
                      context,
                      MaterialPageRoute(
                        builder: (_) => OrderDetailScreen(
                            orderId: order.id, preview: order),
                      ),
                    );
                    if (mounted) await _load(background: true);
                  },
                ),
              );
            },
            childCount: orders.length,
          ),
        ),
      ),
    ]);
  }

  Widget _periodTab({required bool monthly}) {
    final periods = monthly ? _byMonth : _byDay;
    return _historyList(monthly ? 'monthly-history' : 'daily-history', [
      SliverPadding(
        padding: const EdgeInsets.symmetric(horizontal: 16),
        sliver: SliverList(
          delegate: SliverChildListDelegate([
            _sectionHeading(monthly ? 'Monthly totals' : 'Daily totals'),
            if (periods.isEmpty)
              _emptyState(
                  Icons.calendar_month_outlined, 'No deliveries recorded yet.'),
            for (final row in periods)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: _periodCard(Map<String, dynamic>.from(row as Map),
                    monthly: monthly),
              ),
          ]),
        ),
      ),
    ]);
  }

  Widget _periodCard(Map<String, dynamic> period, {required bool monthly}) {
    final label = monthly
        ? _monthLabel('${period['month']}')
        : _dayLabel('${period['day']}');
    return _surface(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 6),
          Wrap(
            spacing: 16,
            runSpacing: 4,
            children: [
              Text('${period['completed_count'] ?? 0} delivered'),
              Text('${period['cod_orders'] ?? period['cash_orders'] ?? 0} COD'),
              Text(
                  '${period['clear_orders'] ?? 0} paid online / ${period['clear_items'] ?? 0} items'),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            '${_money(period['cash_amount'])} cash collected',
            style: const TextStyle(
                color: AppColors.primary, fontWeight: FontWeight.w700),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('My History'),
        actions: [
          IconButton(
            tooltip: 'Refresh history',
            onPressed: _loading ? null : () => _load(),
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(52),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 880),
              child: TabBar(
                controller: _tab,
                indicatorColor: AppColors.gold,
                indicatorWeight: 3,
                labelColor: Colors.white,
                unselectedLabelColor: Colors.white70,
                tabs: const [
                  Tab(text: 'Orders'),
                  Tab(text: 'By Day'),
                  Tab(text: 'By Month'),
                ],
              ),
            ),
          ),
        ),
      ),
      body: SafeArea(
        top: false,
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 880),
            child: _loading
                ? const CircularProgressIndicator(
                    semanticsLabel: 'Loading history')
                : _error != null
                    ? SingleChildScrollView(
                        padding: const EdgeInsets.all(24),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            _emptyState(Icons.cloud_off_outlined, _error!),
                            const SizedBox(height: 12),
                            FilledButton(
                                onPressed: _load, child: const Text('Retry')),
                          ],
                        ),
                      )
                    : TabBarView(
                        controller: _tab,
                        children: [
                          _ordersTab(),
                          _periodTab(monthly: false),
                          _periodTab(monthly: true),
                        ],
                      ),
          ),
        ),
      ),
    );
  }
}
