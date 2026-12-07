import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../../core/theme/app_theme.dart';
import '../../../data/models/order_model.dart';
import 'order_detail_screen.dart';
import '../../auth/application/auth_provider.dart';

class HistoryScreen extends StatefulWidget {
  const HistoryScreen({super.key});

  @override
  State<HistoryScreen> createState() => _HistoryScreenState();
}

class _HistoryScreenState extends State<HistoryScreen> with SingleTickerProviderStateMixin {
  late TabController _tab;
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
      if (mounted && ModalRoute.of(context)?.isCurrent == true &&
          WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed) {
        unawaited(_load(background: true));
      }
    });
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    _tab.dispose();
    super.dispose();
  }

  Future<void> _load({bool background = false}) async {
    if (_fetching) return;
    _fetching = true;
    if (!background) {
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
      setState(() {
        _error = e.toString().replaceFirst('Exception: ', '');
        _loading = false;
      });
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
      const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
      return '${months[int.parse(p[1]) - 1]} ${p[0]}';
    } catch (_) {
      return ym;
    }
  }

  String _dayLabel(String ymd) {
    try {
      final p = ymd.split('-');
      const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
      return '${int.parse(p[2])} ${months[int.parse(p[1]) - 1]} ${p[0]}';
    } catch (_) {
      return ymd;
    }
  }

  Widget _statCard(String title, String value, {Color? valueColor, String? subtitle}) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(14),
          boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.04), blurRadius: 8, offset: const Offset(0, 2))],
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: const TextStyle(fontSize: 12, color: AppColors.textMuted)),
            const SizedBox(height: 6),
            Text(
              value,
              style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: valueColor ?? AppColors.textDark),
            ),
            if (subtitle != null) ...[
              const SizedBox(height: 2),
              Text(subtitle, style: const TextStyle(fontSize: 11, color: AppColors.textMuted)),
            ],
          ],
        ),
      ),
    );
  }

  Widget _rowCard({
    required String title,
    required String delivered,
    required String cash,
    required String cashOrders,
    String? items,
    String? codLine,
    String? clearLine,
  }) {
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.04), blurRadius: 6, offset: const Offset(0, 2))],
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                const SizedBox(height: 4),
                Text('$delivered delivered · $cashOrders COD', style: const TextStyle(fontSize: 12, color: AppColors.textMuted)),
                if (clearLine != null)
                  Text(clearLine, style: const TextStyle(fontSize: 12, color: AppColors.textMuted)),
              ],
            ),
          ),
          Text(cash, style: const TextStyle(fontWeight: FontWeight.w800, color: AppColors.green, fontSize: 14)),
        ],
      ),
    );
  }

  Widget _orderHistory() {
    return ListView.builder(
      physics: const AlwaysScrollableScrollPhysics(),
      itemCount: _orders.isEmpty ? 1 : _orders.length,
      itemBuilder: (context, index) {
        if (_orders.isEmpty) {
          return const ListTile(title: Text('No completed or cancelled orders'));
        }
        final order = _orders[index];
        final cancelled = order.status == 'CANCELLED';
        final payment = order.isClear
            ? 'Paid online'
            : order.codCollected
                ? 'Cash collected'
                : order.prepaidAmount > 0
                    ? 'Split payment'
                    : 'COD pending';
        return ListTile(
          title: Text('#${order.id} · ${order.customerName}'),
          subtitle: Text([
            cancelled ? 'Cancelled' : 'Completed',
            payment,
            if (cancelled && order.cancelReason?.isNotEmpty == true) order.cancelReason!,
          ].join(' · ')),
          trailing: const Icon(Icons.chevron_right),
          onTap: () async {
            await Navigator.push<void>(context, MaterialPageRoute(builder: (_) =>
              OrderDetailScreen(orderId: order.id, preview: order),
            ));
            if (mounted) await _load();
          },
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = _summary;

    return Scaffold(
      backgroundColor: AppColors.bg,
      appBar: AppBar(
        backgroundColor: AppColors.navy,
        title: const Text('My History'),
        bottom: TabBar(
          controller: _tab,
          indicatorColor: AppColors.gold,
          labelColor: Colors.white,
          unselectedLabelColor: Colors.white54,
          tabs: const [
            Tab(text: 'By Month'),
            Tab(text: 'By Day'),
            Tab(text: 'Orders'),
          ],
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: AppColors.navy))
          : _error != null
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Padding(padding: const EdgeInsets.all(24), child: Text(_error!, textAlign: TextAlign.center)),
                      ElevatedButton(onPressed: _load, child: const Text('Retry')),
                    ],
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _load,
                  color: AppColors.navy,
                  child: Column(
                    children: [
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
                        child: Column(
                          children: [
                            Row(
                              children: [
                                _statCard('Delivered', '${s?['total_completed'] ?? 0}'),
                                const SizedBox(width: 10),
                                _statCard(
                                  'Pending cash',
                                  _money(s?['total_cash']),
                                  valueColor: AppColors.green,
                                  subtitle: '${s?['total_cod_orders'] ?? 0} COD orders',
                                ),
                              ],
                            ),
                            const SizedBox(height: 10),
                            Row(
                              children: [
                                _statCard('Clear (paid)', '${s?['total_clear'] ?? 0}'),
                                const SizedBox(width: 10),
                                _statCard('COD orders', '${s?['total_cod_orders'] ?? 0}'),
                              ],
                            ),
                          ],
                        ),
                      ),
                      Expanded(
                        child: TabBarView(
                          controller: _tab,
                          children: [
                            ListView(
                              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                              children: _byMonth.isEmpty
                                  ? [
                                      const SizedBox(height: 40),
                                      const Center(child: Text('No monthly data yet', style: TextStyle(color: AppColors.textMuted))),
                                    ]
                                  : _byMonth.map((row) {
                                      final m = Map<String, dynamic>.from(row as Map);
                                      return _rowCard(
                                        title: _monthLabel('${m['month']}'),
                                        delivered: '${m['completed_count'] ?? 0}',
                                        items: '${m['items_count'] ?? 0}',
                                        codLine: 'COD: ${m['cod_orders'] ?? m['cash_orders'] ?? 0} ord / ${m['cod_items'] ?? 0} items',
                                        clearLine: 'Paid: ${m['clear_orders'] ?? 0} ord / ${m['clear_items'] ?? 0} items',
                                        cashOrders: '${m['cash_orders'] ?? 0}',
                                        cash: _money(m['cash_amount']),
                                      );
                                    }).toList(),
                            ),
                            ListView(
                              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                              children: _byDay.isEmpty
                                  ? [
                                      const SizedBox(height: 40),
                                      const Center(child: Text('No daily data yet', style: TextStyle(color: AppColors.textMuted))),
                                    ]
                                  : _byDay.map((row) {
                                      final d = Map<String, dynamic>.from(row as Map);
                                      return _rowCard(
                                        title: _dayLabel('${d['day']}'),
                                        delivered: '${d['completed_count'] ?? 0}',
                                        items: '${d['items_count'] ?? 0}',
                                        codLine: 'COD: ${d['cod_orders'] ?? d['cash_orders'] ?? 0} ord / ${d['cod_items'] ?? 0} items',
                                        clearLine: 'Paid: ${d['clear_orders'] ?? 0} ord / ${d['clear_items'] ?? 0} items',
                                        cashOrders: '${d['cash_orders'] ?? 0}',
                                        cash: _money(d['cash_amount']),
                                      );
                                    }).toList(),
                            ),
                            _orderHistory(),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
    );
  }
}
