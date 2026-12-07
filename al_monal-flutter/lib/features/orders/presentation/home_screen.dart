import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:provider/provider.dart';

import '../../../core/location/location_helper.dart';
import '../../../core/theme/app_theme.dart';
import '../../../data/models/order_model.dart';
import '../../auth/application/auth_provider.dart';
import '../../profile/presentation/rider_profile_button.dart';
import '../data/local_db.dart';
import 'history_screen.dart';
import 'order_detail_screen.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> with SingleTickerProviderStateMixin {
  late TabController _tab;
  int _selectedTab = 0;
  bool _changingDuty = false;
  List<OrderModel> _available = [];
  List<OrderModel> _active = [];
  List<CompletedDayGroup> _completedDays = [];
  int _totalCompleted = 0;
  final _loadedTabs = <int>{};
  final _tabErrors = <int, String>{};
  bool _cacheRestored = false;
  bool _openingOrder = false;
  bool _signingOut = false;
  final _jobSearch = TextEditingController();
  String _jobQuery = '';
  final _accepting = <int>{};
  final Set<int> _expandedDates = {};
  Timer? _locationTimer;
  Timer? _assignmentTimer;
  late final AppLifecycleListener _lifecycle;
  bool _refreshIncludesCompleted = false;
  Future<void>? _refreshInFlight;
  bool _syncingLocation = false;

  @override
  void initState() {
    super.initState();
    _tab = TabController(length: 4, vsync: this)..addListener(_updateTabSelection);
    _startLocationPulse();
    _lifecycle = AppLifecycleListener(onResume: _refreshAssignments);
    _assignmentTimer = Timer.periodic(const Duration(seconds: 15), (_) {
      _refreshAssignments();
    });
    _loadAll();
    _syncGps();
  }

  @override
  void dispose() {
    _locationTimer?.cancel();
    _assignmentTimer?.cancel();
    _lifecycle.dispose();
    _jobSearch.dispose();
    _tab.removeListener(_updateTabSelection);
    _tab.dispose();
    super.dispose();
  }

  Future<void> _syncGps() async {
    if (_syncingLocation) return;
    _syncingLocation = true;
    try {
      final ready = await LocationHelper.isLocationReady();
      if (!ready) return;
      final pos = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.high,
          timeLimit: Duration(seconds: 10),
        ),
      );
      if (!mounted) return;
      await context.read<AuthProvider>().syncLocation(pos.latitude, pos.longitude);
    } catch (_) {
      // Refreshing jobs is independent of GPS availability.
    } finally {
      _syncingLocation = false;
    }
  }

  void _refreshAssignments() {
    if (!mounted || _signingOut ||
        WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed ||
        ModalRoute.of(context)?.isCurrent != true) {
      return;
    }
    unawaited(_loadAll(includeCompleted: _selectedTab == 3));
  }

  Future<void> _loadAll({bool includeCompleted = true}) {
    if (!mounted || _signingOut) return Future.value();
    final running = _refreshInFlight;
    if (running != null) {
      if (includeCompleted && !_refreshIncludesCompleted) {
        return running.then((_) => _loadAll());
      }
      return running;
    }
    _refreshIncludesCompleted = includeCompleted;
    return _refreshInFlight = _refreshOrders(includeCompleted: includeCompleted).whenComplete(() {
      _refreshInFlight = null;
    });
  }

  Future<void> _restoreCache(LocalDb? cache) async {
    if (cache == null || _cacheRestored) return;
    _cacheRestored = true;
    try {
      final available = await cache.loadOrders('available');
      final active = await cache.loadOrders('active');
      if (!mounted) return;
      setState(() {
        if (!_loadedTabs.contains(0) && available.isNotEmpty) {
          _available = available.map(OrderModel.fromJson).toList();
          _loadedTabs.add(0);
        }
        if (!_loadedTabs.contains(1) && active.isNotEmpty) {
          _active = active.map(OrderModel.fromJson).toList();
          _loadedTabs.add(1);
        }
      });
    } catch (_) {
      // Local cache is optional.
    }
  }

  Future<void> _refreshOrders({required bool includeCompleted}) async {
    final auth = context.read<AuthProvider>();
    final riderId = auth.rider?.id;
    final cache = !kIsWeb && riderId != null ? LocalDb.forRider(riderId) : null;
    final restore = _restoreCache(cache);
    final api = auth.api;
    await Future.wait([
      _refreshTab(0, () async {
        final orders = await api.getAvailableOrders();
        final unique = {for (final order in orders) order.id: order}.values.toList();
        return () => _available = unique;
      }),
      _refreshTab(1, () async {
        final orders = await api.getOrders(status: 'active');
        return () => _active = orders;
      }),
      if (includeCompleted) _refreshTab(2, () async {
        final completed = await api.getCompletedByDate();
        return () {
          _completedDays = completed.days;
          _totalCompleted = completed.total;
        };
      }),
    ]);
    await restore;
    if (!mounted || cache == null) return;
    try {
      if (!_tabErrors.containsKey(0)) {
        await cache.saveOrders('available', _available.map((o) => o.toJson()).toList());
      }
      if (!_tabErrors.containsKey(1)) {
        await cache.saveOrders('active', _active.map((o) => o.toJson()).toList());
      }
    } catch (_) {
      // Keep the live lists usable if local storage is unavailable.
    }
  }

  Future<void> _refreshTab(int index, Future<VoidCallback> Function() load) async {
    try {
      final apply = await load();
      if (!mounted) return;
      setState(() {
        apply();
        _loadedTabs.add(index);
        _tabErrors.remove(index);
      });
    } catch (error) {
      if (!mounted) return;
      setState(() => _tabErrors[index] = error.toString().replaceFirst('Exception: ', ''));
    }
  }

  Widget _jobsTab(int index, Widget content) {
    final error = _tabErrors[index];
    if (!_loadedTabs.contains(index) && error == null) {
      return const Center(child: CircularProgressIndicator(color: AppColors.navy));
    }
    if (error != null) {
      return Column(
        children: [
          ListTile(
            title: Text(error, maxLines: 2, overflow: TextOverflow.ellipsis),
            trailing: TextButton(onPressed: _loadAll, child: const Text('Retry')),
          ),
          if (_loadedTabs.contains(index))
            Expanded(child: RefreshIndicator(onRefresh: _loadAll, child: content)),
        ],
      );
    }
    return RefreshIndicator(onRefresh: _loadAll, child: content);
  }

  Future<void> _openOrder(OrderModel order) async {
    if (_openingOrder) return;
    _openingOrder = true;
    try {
      await Navigator.push<void>(context, MaterialPageRoute(builder: (_) => OrderDetailScreen(
        orderId: order.id,
        preview: order,
      )));
    } finally {
      _openingOrder = false;
    }
    if (mounted) await _loadAll();
  }

  String _formatDateTitle(String ymd) {
    try {
      final p = ymd.split('-');
      final d = DateTime(int.parse(p[0]), int.parse(p[1]), int.parse(p[2]));
      const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
      const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
      return '${weekdays[d.weekday - 1]}, ${d.day} ${months[d.month - 1]} ${d.year}';
    } catch (_) {
      return ymd;
    }
  }

  Widget _distanceBadge(OrderModel o) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: AppColors.gold.withOpacity(0.15),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.near_me, size: 14, color: AppColors.gold),
          const SizedBox(width: 4),
          Text(
            o.distanceLabel,
            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: AppColors.gold),
          ),
        ],
      ),
    );
  }

  Widget _jobCard({required Widget child, VoidCallback? onTap}) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      child: Material(
        color: AppColors.card,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: const BorderSide(color: AppColors.line),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(padding: const EdgeInsets.all(16), child: child),
        ),
      ),
    );
  }

  String _paymentSummary(OrderModel order) {
    if (order.isClear) return 'Paid online';
    if (order.codCollected) return 'Cash collected';
    return '${order.money(order.codDue)} cash due';
  }

  Widget _paymentLabel(OrderModel order) {
    final paid = order.isClear || order.codCollected;
    final ink = paid ? AppColors.primary : const Color(0xFF80510E);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: paid ? AppColors.greenBg : const Color(0xFFFAF0DC),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 5),
        child: Text(_paymentSummary(order), style: TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 12)),
      ),
    );
  }

  Widget _stopLine(IconData icon, String label, String address) {
    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 18, color: AppColors.primary),
          const SizedBox(width: 8),
          Expanded(
            child: Text.rich(
              TextSpan(children: [
                TextSpan(text: '$label · ', style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.textDark)),
                TextSpan(text: address),
              ]),
              style: const TextStyle(fontSize: 13, color: AppColors.textMuted),
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ],
      ),
    );
  }

  Widget _availableCard(OrderModel order, bool onDuty) {
    final accepting = _accepting.contains(order.id);
    return _jobCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 8,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text('Order #${order.id}', style: const TextStyle(fontWeight: FontWeight.w700)),
              _paymentLabel(order),
              if (order.distanceKm != null) _distanceBadge(order),
            ],
          ),
          if (order.cityPriority)
            const Padding(
              padding: EdgeInsets.only(top: 10),
              child: Text('In your service area', style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.w700, fontSize: 12)),
            ),
          const SizedBox(height: 8),
          Text(order.customerName, style: Theme.of(context).textTheme.titleMedium),
          _stopLine(Icons.trip_origin, 'Pickup', order.pickupAddress),
          _stopLine(Icons.location_on_outlined, 'Drop-off', order.destinationAddress),
          const SizedBox(height: 14),
          Row(
            children: [
              Expanded(child: OutlinedButton(onPressed: () => _openOrder(order), child: const Text('Details'))),
              const SizedBox(width: 10),
              Expanded(
                child: ElevatedButton(
                  onPressed: !onDuty || accepting ? null : () => _accept(order),
                  child: Text(accepting ? 'Accepting…' : 'Accept job'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _activeCard(OrderModel order) {
    final status = switch (order.status) {
      'RIDER_ASSIGNED' => 'Assigned',
      'PICKUP' => 'Picked up',
      'IN_TRANSIT' => 'In transit',
      'DELIVERY' => 'Delivered',
      _ => order.statusLabel ?? order.status,
    };
    return _jobCard(
      onTap: () => _openOrder(order),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              Text('Order #${order.id}', style: const TextStyle(fontWeight: FontWeight.w700)),
              Text(status, style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.w600)),
            ],
          ),
          const SizedBox(height: 8),
          Text(order.customerName, style: Theme.of(context).textTheme.titleMedium),
          _stopLine(Icons.location_on_outlined, 'Drop-off', order.destinationAddress),
          const SizedBox(height: 12),
          Row(
            children: [
              Flexible(child: _paymentLabel(order)),
              const SizedBox(width: 8),
              const Expanded(
                child: Text('Open job', textAlign: TextAlign.end, style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.w700)),
              ),
              const Icon(Icons.chevron_right_rounded, color: AppColors.primary),
            ],
          ),
        ],
      ),
    );
  }

  Widget _completedSection() {
    if (_completedDays.isEmpty) {
      return ListView(physics: const AlwaysScrollableScrollPhysics(), children: const [
        SizedBox(height: 100),
        Center(child: Text('No completed or cancelled orders yet', style: TextStyle(color: AppColors.textMuted))),
      ]);
    }

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
      children: [
        // Overall summary
        Container(
          padding: const EdgeInsets.all(20),
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              colors: [AppColors.navy, Color(0xFF1e293b)],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
            ),
            borderRadius: BorderRadius.circular(18),
          ),
          child: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(color: AppColors.gold.withOpacity(0.2), borderRadius: BorderRadius.circular(12)),
                child: const Icon(Icons.check_circle, color: AppColors.gold, size: 28),
              ),
              const SizedBox(width: 16),
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Completed and cancelled', style: TextStyle(color: Colors.white70, fontSize: 13)),
                  Text(
                    '$_totalCompleted',
                    style: const TextStyle(color: Colors.white, fontSize: 28, fontWeight: FontWeight.w700),
                  ),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        const Text('By Date', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: AppColors.textDark)),
        const SizedBox(height: 8),

        ..._completedDays.map((day) {
          final expanded = _expandedDates.contains(day.date.hashCode);
          return Container(
            margin: const EdgeInsets.only(bottom: 10),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(14),
              boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.04), blurRadius: 6, offset: const Offset(0, 2))],
            ),
            child: Column(
              children: [
                InkWell(
                  borderRadius: BorderRadius.circular(14),
                  onTap: () {
                    setState(() {
                      final key = day.date.hashCode;
                      if (_expandedDates.contains(key)) {
                        _expandedDates.remove(key);
                      } else {
                        _expandedDates.add(key);
                      }
                    });
                  },
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                    child: Row(
                      children: [
                        Container(
                          width: 42,
                          height: 42,
                          decoration: BoxDecoration(
                            color: AppColors.greenBg,
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Center(
                            child: Text(
                              '${day.count}',
                              style: const TextStyle(fontWeight: FontWeight.w800, color: AppColors.green, fontSize: 16),
                            ),
                          ),
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(_formatDateTitle(day.date), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                              Text(
                                day.count == 1 ? '1 closed order' : '${day.count} closed orders',
                                style: const TextStyle(fontSize: 12, color: AppColors.textMuted),
                              ),
                            ],
                          ),
                        ),
                        Icon(expanded ? Icons.expand_less : Icons.expand_more, color: AppColors.textMuted),
                      ],
                    ),
                  ),
                ),
                if (expanded)
                  ...day.orders.map((o) => InkWell(
                        onTap: () => _openOrder(o),
                        child: Container(
                          width: double.infinity,
                          padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
                          child: Container(
                            padding: const EdgeInsets.all(12),
                            decoration: BoxDecoration(
                              color: AppColors.bg,
                              borderRadius: BorderRadius.circular(10),
                            ),
                            child: Row(
                              children: [
                                Text('#${o.id}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: Text(
                                    o.status == 'CANCELLED'
                                        ? '${o.customerName} · Cancelled · ${_paymentSummary(o)}${o.cancelReason == null ? "" : " · ${o.cancelReason}"}'
                                        : o.prepaidAmount > 0 && o.isCod
                                            ? '${o.customerName} · Online ${o.money(o.prepaidAmount)} · Cash ${o.money(o.codDue)}'
                                            : '${o.customerName} · ${_paymentSummary(o)}',
                                    style: const TextStyle(fontSize: 13),
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ),
                                const Icon(Icons.chevron_right, size: 18, color: AppColors.textMuted),
                              ],
                            ),
                          ),
                        ),
                      )),
              ],
            ),
          );
        }),
      ],
    );
  }

  void _updateTabSelection() {
    if (_selectedTab == _tab.index) return;
    setState(() => _selectedTab = _tab.index);
    unawaited(_loadAll(includeCompleted: _selectedTab == 0 || _selectedTab == 3));
  }

  Future<void> _toggleDuty() async {
    if (_changingDuty) return;
    setState(() => _changingDuty = true);
    try {
      await context.read<AuthProvider>().toggleStatus();
      if (mounted) unawaited(_loadAll(includeCompleted: false));
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(error.toString().replaceFirst('Exception: ', ''))),
        );
      }
    } finally {
      if (mounted) setState(() => _changingDuty = false);
    }
  }

  Widget _listHeading(String title, int count) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 8),
      child: Row(
        children: [
          Expanded(child: Text(title, style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700))),
          Text('$count ${count == 1 ? "job" : "jobs"}', style: const TextStyle(color: AppColors.textMuted)),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final onDuty = auth.rider?.isActive == true;

    return Scaffold(
      backgroundColor: AppColors.bg,
      appBar: AppBar(
        backgroundColor: AppColors.navy,
        titleSpacing: 12,
        title: const RiderProfileButton(),
        actions: [
          if (auth.rider != null)
            Padding(
              padding: const EdgeInsets.only(right: 4),
              child: FilterChip(
                label: Text(
                  onDuty ? 'Online' : 'Offline',
                  style: TextStyle(fontSize: 11, color: auth.rider!.isActive ? AppColors.navy : Colors.white),
                ),
                selected: auth.rider!.isActive,
                onSelected: _changingDuty ? null : (_) => _toggleDuty(),
                selectedColor: const Color(0xFFAFE8C7),
                backgroundColor: Colors.white24,
                checkmarkColor: AppColors.navy,
                side: BorderSide.none,
                visualDensity: VisualDensity.compact,
              ),
            ),
          IconButton(
            icon: const Icon(Icons.bar_chart_rounded, size: 22),
            tooltip: 'History',
            onPressed: () {
              Navigator.push(context, MaterialPageRoute(builder: (_) => const HistoryScreen()));
            },
          ),
          IconButton(
            icon: const Icon(Icons.logout, size: 20),
            onPressed: _signingOut ? null : () async {
              setState(() => _signingOut = true);
              try {
                await auth.logout();
              } finally {
                if (mounted) setState(() => _signingOut = false);
              }
            },
          ),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _selectedTab,
        onDestinationSelected: (index) {
          if (_tab.index == index) {
            unawaited(_loadAll(includeCompleted: index == 0 || index == 3));
          } else {
            _tab.animateTo(index);
          }
        },
        destinations: const [
          NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home_rounded), label: 'Home'),
          NavigationDestination(icon: Icon(Icons.inbox_outlined), selectedIcon: Icon(Icons.inbox_rounded), label: 'Available'),
          NavigationDestination(icon: Icon(Icons.local_shipping_outlined), selectedIcon: Icon(Icons.local_shipping_rounded), label: 'My Jobs'),
          NavigationDestination(icon: Icon(Icons.task_alt_outlined), selectedIcon: Icon(Icons.task_alt_rounded), label: 'Done'),
        ],
      ),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 760),
          child: TabBarView(
            controller: _tab,
            children: [
              _shiftHome(auth.user?.name, onDuty),
              _jobsTab(0, _orderList('Available jobs', _available, 'No jobs available right now', (order) => _availableCard(order, onDuty), offline: !onDuty)),
              _jobsTab(1, _orderList('My jobs', _matchingJobs(), 'No active jobs', _activeCard, searchable: _active.isNotEmpty)),
              _jobsTab(2, _completedSection()),
            ],
          ),
        ),
      ),
    );
  }

  Widget _shiftHome(String? riderName, bool onDuty) {
    final name = riderName?.trim();
    final hasError = _tabErrors.isNotEmpty;
    return RefreshIndicator(
      onRefresh: _loadAll,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(16),
        children: [
          DecoratedBox(
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [Color(0xFF102D29), Color(0xFF216659)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(24),
            ),
            child: Stack(
              children: [
                const Positioned(
                  right: 12,
                  bottom: 12,
                  child: ExcludeSemantics(
                    child: Icon(Icons.route_outlined, size: 104, color: Color(0x21FFFFFF)),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      DecoratedBox(
                        decoration: BoxDecoration(
                          color: const Color(0x22FFFFFF),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(Icons.circle, size: 8,
                                  color: onDuty ? const Color(0xFF96E7BB) : const Color(0xFFF6D986)),
                              const SizedBox(width: 6),
                              Text(onDuty ? 'On duty' : 'Off duty',
                                  style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600)),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 16),
                      Text(
                        name == null || name.isEmpty ? 'Welcome' : 'Welcome, $name',
                        style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                          color: Colors.white,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        onDuty ? 'You can accept jobs in your approved cities.' : 'Go online when you’re ready to accept jobs.',
                        style: const TextStyle(color: Color(0xFFDBECE8)),
                      ),
                      const SizedBox(height: 18),
                      FilledButton.icon(
                        style: FilledButton.styleFrom(
                          backgroundColor: const Color(0xFFF6D986),
                          foregroundColor: const Color(0xFF162F29),
                        ),
                        onPressed: onDuty
                            ? () => _tab.animateTo(_active.isNotEmpty ? 2 : 1)
                            : _changingDuty ? null : _toggleDuty,
                        icon: Icon(onDuty ? Icons.arrow_forward_rounded : Icons.power_settings_new),
                        label: Text(onDuty
                            ? (_active.isNotEmpty ? 'Open my jobs' : 'Find jobs')
                            : 'Go online'),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: Text('Jobs', style: Theme.of(context).textTheme.titleLarge),
          ),
          _shiftLink(
            tab: 2,
            dataIndex: 1,
            icon: Icons.local_shipping_outlined,
            title: 'My Jobs',
            subtitle: 'Open your assigned deliveries',
            count: _active.length,
          ),
          _shiftLink(
            tab: 1,
            dataIndex: 0,
            icon: Icons.inbox_outlined,
            title: 'Available jobs',
            subtitle: 'Find a job to accept',
            count: _available.length,
          ),
          _shiftLink(
            tab: 3,
            dataIndex: 2,
            icon: Icons.task_alt_outlined,
            title: 'Done',
            subtitle: 'Review completed and cancelled jobs',
            count: _totalCompleted,
          ),
          if (hasError)
            Align(
              alignment: Alignment.centerLeft,
              child: TextButton.icon(
                onPressed: _loadAll,
                icon: const Icon(Icons.refresh),
                label: const Text('Refresh job counts'),
              ),
            ),
        ],
      ),
    );
  }

  Widget _shiftLink({
    required int tab,
    required int dataIndex,
    required IconData icon,
    required String title,
    required String subtitle,
    required int count,
  }) {
    final loaded = _loadedTabs.contains(dataIndex);
    return Card(
      elevation: 0,
      margin: const EdgeInsets.only(bottom: 10),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: const BorderSide(color: AppColors.line),
      ),
      color: AppColors.card,
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 5),
        leading: Container(
          width: 44,
          height: 44,
          decoration: BoxDecoration(
            color: AppColors.greenBg,
            borderRadius: BorderRadius.circular(12),
          ),
          child: Icon(icon, color: AppColors.primary),
        ),
        title: Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
        subtitle: Text(subtitle),
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              constraints: const BoxConstraints(minWidth: 32),
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
              decoration: BoxDecoration(
                color: AppColors.bg,
                borderRadius: BorderRadius.circular(12),
              ),
              child: Text(
                loaded ? count.toString() : '—',
                textAlign: TextAlign.center,
                style: const TextStyle(fontWeight: FontWeight.w800, color: AppColors.primary),
              ),
            ),
            const SizedBox(width: 4),
            const Icon(Icons.chevron_right_rounded),
          ],
        ),
        onTap: () => _tab.animateTo(tab),
      ),
    );
  }

  List<OrderModel> _matchingJobs() {
    if (_jobQuery.isEmpty) return _active;
    final query = _jobQuery.toLowerCase().replaceFirst(RegExp(r'^#'), '');
    return _active.where((order) =>
      order.id.toString().contains(query) ||
      order.customerName.toLowerCase().contains(query) ||
      order.destinationAddress.toLowerCase().contains(query)
    ).toList();
  }

  Widget _orderList(
    String title, List<OrderModel> orders, String emptyMessage, Widget Function(OrderModel) card, {
    bool searchable = false, bool offline = false,
  }) {
    final headerItems = 1 + (searchable ? 1 : 0) + (offline ? 1 : 0);
    return ListView.builder(
      physics: const AlwaysScrollableScrollPhysics(),
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      padding: const EdgeInsets.symmetric(vertical: 10),
      itemCount: (orders.isEmpty ? 1 : orders.length) + headerItems,
      itemBuilder: (_, index) {
        if (index == 0) return _listHeading(title, orders.length);
        if (offline && index == 1) {
          return Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 10),
            child: Material(
              color: AppColors.greenBg,
              borderRadius: BorderRadius.circular(12),
              child: ListTile(
                title: const Text('You’re offline'),
                subtitle: const Text('Go online to accept a job.'),
                trailing: TextButton(onPressed: _changingDuty ? null : _toggleDuty, child: const Text('Go online')),
              ),
            ),
          );
        }
        if (searchable && index == headerItems - 1) {
          return Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
            child: TextField(
              controller: _jobSearch,
              onChanged: (value) => setState(() => _jobQuery = value.trim()),
              decoration: InputDecoration(
                labelText: 'Search my jobs',
                prefixIcon: const Icon(Icons.search_rounded),
                helperText: 'Order number, customer, or address',
                suffixIcon: _jobQuery.isEmpty ? null : IconButton(
                  tooltip: 'Clear search',
                  icon: const Icon(Icons.close_rounded),
                  onPressed: () {
                    _jobSearch.clear();
                    setState(() => _jobQuery = '');
                  },
                ),
              ),
            ),
          );
        }
        if (orders.isEmpty) {
          return Padding(
            padding: const EdgeInsets.symmetric(vertical: 36, horizontal: 16),
            child: Center(
              child: Text(
                searchable ? 'No jobs match your search' : emptyMessage,
                style: const TextStyle(color: AppColors.textMuted),
                textAlign: TextAlign.center,
              ),
            ),
          );
        }
        return card(orders[index - headerItems]);
      },
    );
  }

  Future<void> _accept(OrderModel order) async {
    if (!_accepting.add(order.id)) return;
    setState(() {});
    try {
      await context.read<AuthProvider>().api.acceptOrder(order.id);
      await _refreshInFlight;
      if (!mounted) return;
      setState(() => _available.removeWhere((item) => item.id == order.id));
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Order #${order.id} accepted'),
          action: SnackBarAction(label: 'My Jobs', onPressed: () => _tab.animateTo(2)),
        ),
      );
      await _loadAll();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(error.toString().replaceFirst('Exception: ', '')), backgroundColor: Colors.red),
      );
    } finally {
      if (mounted) setState(() => _accepting.remove(order.id));
    }
  }

  void _startLocationPulse() {
    _locationTimer?.cancel();
    _locationTimer = Timer.periodic(const Duration(seconds: 90), (_) {
      if (mounted && context.read<AuthProvider>().rider?.status == 'active') {
        _syncGps();
      }
    });
  }
}
