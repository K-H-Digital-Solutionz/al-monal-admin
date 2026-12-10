import 'dart:async';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/theme/app_theme.dart';
import '../../../data/models/order_model.dart';
import '../../../data/remote/api_service.dart' show ExtraPaymentRequired;
import '../../auth/application/auth_provider.dart';

class OrderDetailScreen extends StatefulWidget {
  final int orderId;
  final OrderModel? preview;
  final VoidCallback? onChanged;

  const OrderDetailScreen({super.key, required this.orderId, this.preview, this.onChanged});

  @override
  State<OrderDetailScreen> createState() => _OrderDetailScreenState();
}

class _OrderDetailScreenState extends State<OrderDetailScreen> {
  OrderModel? _order;
  bool _loading = true;
  bool _actionLoading = false;
  String? _error;
  Timer? _refreshTimer;
  bool _refreshing = false;
  int _loadVersion = 0;

  @override
  void initState() {
    super.initState();
    _load();
    _refreshTimer = Timer.periodic(const Duration(seconds: 15), (_) {
      if (!mounted || _loading || _actionLoading || _refreshing ||
          WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed ||
          ModalRoute.of(context)?.isCurrent != true) {
        return;
      }
      unawaited(_load(background: true));
    });
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    super.dispose();
  }

  void _showMsg(String msg, {bool error = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).hideCurrentSnackBar();
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(msg),
        backgroundColor: error ? Colors.red.shade700 : AppColors.green,
        behavior: SnackBarBehavior.floating,
        margin: const EdgeInsets.fromLTRB(16, 0, 16, 90),
        duration: const Duration(seconds: 3),
      ),
    );
  }

  Future<void> _load({bool background = false}) async {
    final version = ++_loadVersion;
    if (background) {
      _refreshing = true;
    } else {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final order = await context.read<AuthProvider>().api.getOrder(widget.orderId);
      if (!mounted || version != _loadVersion || (background && _actionLoading)) return;
      setState(() {
        _order = order;
        _error = null;
        _loading = false;
      });
    } catch (e) {
      if (!mounted || version != _loadVersion || background) return;
      setState(() {
        _error = e.toString().replaceFirst('Exception: ', '');
        _loading = false;
      });
    } finally {
      if (background) _refreshing = false;
    }
  }

  Future<void> _doAction(String action) async {
    final o = _order;
    if (o != null && (action == 'delivery' || action == 'confirm_delivery')) {
      final paid = o.paymentType == 'clear' || o.codCollected;
      if (!paid) {
        await _choosePayment(o);
        return;
      }
    }
    setState(() => _actionLoading = true);
    try {
      final res = await context.read<AuthProvider>().api.updateOrderStatus(widget.orderId, action);
      if (!mounted) return;
      _showMsg(res['message'] ?? 'Updated');
      widget.onChanged?.call();
      await _load();
    } catch (e) {
      if (!mounted) return;
      _showMsg(e.toString().replaceFirst('Exception: ', ''), error: true);
    } finally {
      if (mounted) setState(() => _actionLoading = false);
    }
  }

  Future<void> _cancelOrder() async {
    final reasons = _order?.cancelReasons ?? const <String, String>{};
    if (reasons.isEmpty) {
      _showMsg('Cancellation reasons are unavailable. Refresh the order.', error: true);
      return;
    }
    final notes = TextEditingController();
    String? code;
    final result = await showDialog<({String code, String notes})>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: const Text('Cancel order?'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String>(
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Cancellation reason'),
                  items: reasons.entries.map((reason) => DropdownMenuItem(
                    value: reason.key,
                    child: Text(reason.value, overflow: TextOverflow.ellipsis),
                  )).toList(),
                  onChanged: (value) => update(() => code = value),
                ),
                TextField(
                  controller: notes,
                  maxLines: 3,
                  maxLength: 440,
                  decoration: const InputDecoration(labelText: 'Notes (optional)'),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('Keep order')),
            TextButton(
              onPressed: code == null
                  ? null
                  : () => Navigator.pop(dialogContext, (code: code!, notes: notes.text.trim())),
              child: const Text('Cancel order'),
            ),
          ],
        ),
      ),
    );
    notes.dispose();
    if (!mounted || result == null) return;
    setState(() => _actionLoading = true);
    try {
      final res = await context.read<AuthProvider>().api.cancelOrder(widget.orderId, reasonCode: result.code, notes: result.notes);
      if (!mounted) return;
      widget.onChanged?.call();
      _showMsg(res['message'] ?? 'Cancelled');
      Navigator.pop(context);
    } catch (e) {
      if (!mounted) return;
      _showMsg(e.toString().replaceFirst('Exception: ', ''), error: true);
    } finally {
      if (mounted) setState(() => _actionLoading = false);
    }
  }


  Future<void> _markOnline({required bool split}) async {
    final order = _order;
    if (order == null || _actionLoading) return;
    var amountText = order.prepaidAmount > 0 ? order.prepaidAmount.toStringAsFixed(2) : '';
    XFile? slip;
    var pickingSlip = false;
    String? slipError;
    final amount = await showDialog<double>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, update) {
          Future<void> pickSlip(ImageSource source) async {
            update(() {
              pickingSlip = true;
              slipError = null;
            });
            try {
              final file = await ImagePicker().pickImage(
                source: source,
                imageQuality: 75,
                maxWidth: 1600,
              );
              if (context.mounted && file != null) update(() => slip = file);
            } catch (_) {
              if (context.mounted) {
                update(() {
                  slipError = source == ImageSource.camera
                      ? 'Could not open the camera.'
                      : 'Could not open the image picker.';
                });
              }
            } finally {
              if (context.mounted) update(() => pickingSlip = false);
            }
          }

          final amount = split ? double.tryParse(amountText) : order.total;
          final valid = amount != null && amount.isFinite && amount > 0 &&
              amount >= order.prepaidAmount &&
              (!split || (amount < order.total && RegExp(r'^\d+(\.\d{1,2})?$').hasMatch(amountText)));
          return AlertDialog(
            title: Text(split ? 'Split Payment' : 'Slip / Online'),
            content: SizedBox(
              width: 420,
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    _moneyRow('Order total', order.money(order.total), bold: true),
                    const SizedBox(height: 14),
                    if (split) ...[
                      TextFormField(
                        initialValue: amountText,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: InputDecoration(
                          labelText: 'Total paid by slip (${order.currency})',
                          helperText: 'Enter a portion less than the order total.',
                        ),
                        onChanged: (value) => update(() => amountText = value.trim()),
                      ),
                      const SizedBox(height: 14),
                      _moneyRow('Cash to collect', valid ? order.money(order.total - amount) : '—', bold: true),
                    ] else
                      _moneyRow('Paid online in full', order.money(order.total)),
                    const SizedBox(height: 8),
                    OutlinedButton.icon(
                      icon: const Icon(Icons.attach_file),
                      label: const Text('Attach slip (optional)'),
                      onPressed: pickingSlip ? null : () => pickSlip(ImageSource.gallery),
                    ),
                    OutlinedButton.icon(
                      icon: const Icon(Icons.photo_camera_outlined),
                      label: const Text('Take Photo'),
                      onPressed: pickingSlip ? null : () => pickSlip(ImageSource.camera),
                    ),
                    if (slip != null)
                      Text('Attached: ${slip!.name}', overflow: TextOverflow.ellipsis),
                    if (slipError != null)
                      Text(slipError!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
                  ],
                ),
              ),
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('Cancel')),
              FilledButton(
                onPressed: valid && !pickingSlip ? () => Navigator.pop(dialogContext, amount) : null,
                child: const Text('Save payment'),
              ),
            ],
          );
        },
      ),
    );
    if (!mounted || amount == null) return;

    setState(() => _actionLoading = true);
    try {
      final res = await context.read<AuthProvider>().api.markOnlinePayment(widget.orderId, amount: amount, slip: slip);
      if (!mounted) return;
      _showMsg(res['message'] ?? 'Online payment recorded');
      widget.onChanged?.call();
      await _load();
    } catch (e) {
      if (!mounted) return;
      _showMsg(e.toString().replaceFirst('Exception: ', ''), error: true);
    } finally {
      if (mounted) setState(() => _actionLoading = false);
    }
  }

  Future<void> _editOrder() async {
    final o = _order;
    if (o == null) return;

    // Local editable rows: name, price, qty
    final rows = o.items
        .map((it) => {
              'name': TextEditingController(text: it.name),
              'price': TextEditingController(text: it.unitPrice.toStringAsFixed(2)),
              'qty': TextEditingController(text: '${it.quantity}'),
            })
        .toList();
    if (rows.isEmpty) {
      rows.add({
        'name': TextEditingController(),
        'price': TextEditingController(text: '0'),
        'qty': TextEditingController(text: '1'),
      });
    }
    final shippingCtrl = TextEditingController(text: o.shipping.toStringAsFixed(2));

    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(16))),
      builder: (ctx) {
        return StatefulBuilder(
          builder: (ctx, setModal) {
            double liveTotal() {
              double sub = 0;
              for (final r in rows) {
                final price = double.tryParse((r['price'] as TextEditingController).text) ?? 0;
                final qty = int.tryParse((r['qty'] as TextEditingController).text) ?? 0;
                sub += price * qty;
              }
              final ship = double.tryParse(shippingCtrl.text) ?? 0;
              return sub + ship;
            }

            return Padding(
              padding: EdgeInsets.only(
                left: 16,
                right: 16,
                top: 16,
                bottom: MediaQuery.of(ctx).viewInsets.bottom + 16,
              ),
              child: SizedBox(
                height: MediaQuery.of(ctx).size.height * 0.75,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Text('Edit Items', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 4),
                    Text('Customer / address cannot be changed', style: TextStyle(fontSize: 12, color: Colors.grey.shade600)),
                    const SizedBox(height: 12),
                    Expanded(
                      child: ListView(
                        children: [
                          ...List.generate(rows.length, (i) {
                            final r = rows[i];
                            return Container(
                              margin: const EdgeInsets.only(bottom: 12),
                              padding: const EdgeInsets.all(12),
                              decoration: BoxDecoration(
                                border: Border.all(color: Colors.grey.shade200),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: Column(
                                children: [
                                  TextField(
                                    controller: r['name'] as TextEditingController,
                                    decoration: const InputDecoration(labelText: 'Item name', border: OutlineInputBorder(), isDense: true),
                                    onChanged: (_) => setModal(() {}),
                                  ),
                                  const SizedBox(height: 8),
                                  Row(
                                    children: [
                                      Expanded(
                                        child: TextField(
                                          controller: r['price'] as TextEditingController,
                                          keyboardType: const TextInputType.numberWithOptions(decimal: true),
                                          decoration: const InputDecoration(labelText: 'Price', border: OutlineInputBorder(), isDense: true),
                                          onChanged: (_) => setModal(() {}),
                                        ),
                                      ),
                                      const SizedBox(width: 8),
                                      Expanded(
                                        child: TextField(
                                          controller: r['qty'] as TextEditingController,
                                          keyboardType: TextInputType.number,
                                          decoration: const InputDecoration(labelText: 'Qty', border: OutlineInputBorder(), isDense: true),
                                          onChanged: (_) => setModal(() {}),
                                        ),
                                      ),
                                      if (rows.length > 1)
                                        IconButton(
                                          onPressed: () {
                                            setModal(() {
                                              (r['name'] as TextEditingController).dispose();
                                              (r['price'] as TextEditingController).dispose();
                                              (r['qty'] as TextEditingController).dispose();
                                              rows.removeAt(i);
                                            });
                                          },
                                          icon: const Icon(Icons.delete_outline, color: Colors.red),
                                        ),
                                    ],
                                  ),
                                ],
                              ),
                            );
                          }),
                          TextButton.icon(
                            onPressed: () {
                              setModal(() {
                                rows.add({
                                  'name': TextEditingController(),
                                  'price': TextEditingController(text: '0'),
                                  'qty': TextEditingController(text: '1'),
                                });
                              });
                            },
                            icon: const Icon(Icons.add),
                            label: const Text('Add item'),
                          ),
                          const SizedBox(height: 8),
                          TextField(
                            controller: shippingCtrl,
                            keyboardType: const TextInputType.numberWithOptions(decimal: true),
                            decoration: const InputDecoration(labelText: 'Shipping', border: OutlineInputBorder()),
                            onChanged: (_) => setModal(() {}),
                          ),
                          const SizedBox(height: 12),
                          Text(
                            'Total: ${o.currency} ${liveTotal().toStringAsFixed(2)}',
                            style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: AppColors.navy),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 12),
                    ElevatedButton(
                      onPressed: () => Navigator.pop(ctx, true),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.navy,
                        foregroundColor: Colors.white,
                        padding: const EdgeInsets.symmetric(vertical: 14),
                      ),
                      child: const Text('Save items'),
                    ),
                    TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
                  ],
                ),
              ),
            );
          },
        );
      },
    );

    if (saved != true) {
      for (final r in rows) {
        (r['name'] as TextEditingController).dispose();
        (r['price'] as TextEditingController).dispose();
        (r['qty'] as TextEditingController).dispose();
      }
      shippingCtrl.dispose();
      return;
    }

    final itemsPayload = <Map<String, dynamic>>[];
    for (final r in rows) {
      final name = (r['name'] as TextEditingController).text.trim();
      final price = double.tryParse((r['price'] as TextEditingController).text) ?? 0;
      final qty = int.tryParse((r['qty'] as TextEditingController).text) ?? 1;
      if (name.isEmpty) continue;
      itemsPayload.add({'name': name, 'unit_price': price, 'quantity': qty < 1 ? 1 : qty});
    }
    final shipping = double.tryParse(shippingCtrl.text) ?? 0;

    for (final r in rows) {
      (r['name'] as TextEditingController).dispose();
      (r['price'] as TextEditingController).dispose();
      (r['qty'] as TextEditingController).dispose();
    }
    shippingCtrl.dispose();

    if (itemsPayload.isEmpty) {
      _showMsg('At least 1 item required', error: true);
      return;
    }

    await _submitItemEdit(itemsPayload, shipping);
  }

  Future<void> _submitItemEdit(
    List<Map<String, dynamic>> itemsPayload,
    double shipping, {
    String? extraMethod,
    XFile? slip,
  }) async {
    setState(() => _actionLoading = true);
    try {
      final data = <String, dynamic>{
        'shipping': shipping,
        'items': itemsPayload,
        if (extraMethod != null) 'extra_payment_method': extraMethod,
      };
      await context.read<AuthProvider>().api.updateOrder(
            widget.orderId,
            data,
            slip: slip,
          );
      if (!mounted) return;
      _showMsg('Items updated');
      widget.onChanged?.call();
      await _load();
    } on ExtraPaymentRequired catch (e) {
      if (!mounted) return;
      setState(() => _actionLoading = false);
      final choice = await showModalBottomSheet<String>(
        context: context,
        builder: (ctx) => SafeArea(
          child: Wrap(
            children: [
              ListTile(
                title: Text(
                  'Extra ${e.currency} ${e.extraAmount.toStringAsFixed(2)}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                subtitle: const Text('Payment already received. How to collect extra?'),
              ),
              ListTile(
                leading: const Icon(Icons.payments),
                title: const Text('Collect extra as COD'),
                onTap: () => Navigator.pop(ctx, 'cod'),
              ),
              ListTile(
                leading: const Icon(Icons.receipt_long),
                title: const Text('Online + slip photo'),
                onTap: () => Navigator.pop(ctx, 'online'),
              ),
              ListTile(
                leading: const Icon(Icons.close),
                title: const Text('Cancel'),
                onTap: () => Navigator.pop(ctx),
              ),
            ],
          ),
        ),
      );
      if (choice == 'cod') {
        await _submitItemEdit(itemsPayload, shipping, extraMethod: 'cod');
      } else if (choice == 'online') {
        final source = await showModalBottomSheet<ImageSource>(
          context: context,
          builder: (ctx) => SafeArea(
            child: Wrap(
              children: [
                ListTile(leading: const Icon(Icons.camera_alt), title: const Text('Camera'), onTap: () => Navigator.pop(ctx, ImageSource.camera)),
                ListTile(leading: const Icon(Icons.photo_library), title: const Text('Gallery'), onTap: () => Navigator.pop(ctx, ImageSource.gallery)),
              ],
            ),
          ),
        );
        if (source == null) return;
        final file = await ImagePicker().pickImage(source: source, imageQuality: 75, maxWidth: 1600);
        if (file == null) return;
        await _submitItemEdit(itemsPayload, shipping, extraMethod: 'online', slip: file);
      }
    } catch (e) {
      if (!mounted) return;
      _showMsg(e.toString().replaceFirst('Exception: ', ''), error: true);
    } finally {
      if (mounted) setState(() => _actionLoading = false);
    }
  }


  Future<void> _collectCod() async {
    final order = _order;
    if (order == null || order.codDue <= 0 || _actionLoading) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Confirm cash collection'),
        content: Text('Confirm that you received ${order.money(order.codDue)} in cash for order #${order.id}.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Cash received')),
        ],
      ),
    );
    if (!mounted || confirmed != true) return;

    setState(() => _actionLoading = true);
    try {
      final res = await context.read<AuthProvider>().api.collectCod(widget.orderId);
      if (!mounted) return;
      _showMsg(res['message'] ?? 'COD collected');
      widget.onChanged?.call();
      await _load();
    } catch (e) {
      if (!mounted) return;
      _showMsg(e.toString().replaceFirst('Exception: ', ''), error: true);
    } finally {
      if (mounted) setState(() => _actionLoading = false);
    }
  }

  Future<void> _call(String phone) async {
    final uri = Uri.parse('tel:$phone');
    if (await canLaunchUrl(uri)) await launchUrl(uri);
  }

  bool _validCoord(double? lat, double? lng) {
    if (lat == null || lng == null) return false;
    if (lat.abs() < 0.0001 && lng.abs() < 0.0001) return false;
    if (lat.abs() > 90 || lng.abs() > 180) return false;
    return true;
  }

  Future<void> _openMapsWithOrigin(double? lat, double? lng, String address, {bool navigate = false}) async {
    final rider = context.read<AuthProvider>().rider;
    await _openMaps(
      lat,
      lng,
      address,
      navigate: navigate,
      originLat: rider?.lastLat,
      originLng: rider?.lastLng,
    );
  }

  Future<void> _openMaps(
    double? lat,
    double? lng,
    String address, {
    bool navigate = false,
    double? originLat,
    double? originLng,
  }) async {
    final encoded = Uri.encodeComponent(address);
    final candidates = <Uri>[];
    if (lat != null && lng != null) {
      if (navigate) {
        final dest = '$lat,$lng';
        if (originLat != null && originLng != null) {
          candidates.add(Uri.parse(
            'https://www.google.com/maps/dir/?api=1&origin=$originLat,$originLng&destination=$dest&travelmode=driving',
          ));
        }
        candidates.add(Uri.parse(
          'https://www.google.com/maps/dir/?api=1&destination=$dest&travelmode=driving',
        ));
        candidates.add(Uri.parse('google.navigation:q=$lat,$lng&mode=d'));
      }
      candidates.add(Uri.parse('https://www.google.com/maps/search/?api=1&query=$lat,$lng'));
      candidates.add(Uri.parse('geo:$lat,$lng?q=$lat,$lng($encoded)'));
    } else {
      candidates.add(Uri.parse('https://www.google.com/maps/search/?api=1&query=$encoded'));
      candidates.add(Uri.parse('geo:0,0?q=$encoded'));
    }
    for (final uri in candidates) {
      try {
        if (await launchUrl(uri, mode: LaunchMode.externalApplication)) return;
      } catch (_) {}
    }
    if (mounted) {
      _showMsg('Could not open Maps', error: true);
    }
  }

  String _badgeLabel(String status) {
    switch (status) {
      case 'COMPLETED':
        return 'Completed';
      case 'ORDER_CREATED':
        return 'Available';
      case 'RIDER_ASSIGNED':
        return 'Assigned';
      case 'PICKUP':
        return 'Pickup';
      case 'IN_TRANSIT':
        return 'In Transit';
      case 'DELIVERY':
        return 'Delivery';
      default:
        return status.replaceAll('_', ' ');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.bg,
      appBar: AppBar(
        backgroundColor: AppColors.navy,
        title: Text('Order #${widget.orderId}'),
        actions: [
          IconButton(
            tooltip: 'Refresh order',
            onPressed: _loading || _actionLoading ? null : () => _load(),
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 720),
          child: _loading || _error != null ? _buildPreview() : _buildBody(),
        ),
      ),
    );
  }

  Widget _buildPreview() {
    final summary = _order ?? widget.preview;
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        if (summary != null)
          Card(
            child: ListTile(
              title: Text(summary.customerName),
              subtitle: Text(summary.destinationAddress),
              trailing: Text(summary.money(summary.total)),
            ),
          ),
        const SizedBox(height: 12),
        if (_loading)
          const LinearProgressIndicator()
        else ...[
          Text(_error ?? 'Could not load order details.'),
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton(onPressed: _load, child: const Text('Retry')),
          ),
        ],
      ],
    );
  }

  Widget _buildBody() {
    final o = _order!;
    return Column(
      children: [
        Expanded(
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              _jobSummary(o),
              const SizedBox(height: 12),
              _routeCard(o),
              const SizedBox(height: 12),

              // Customer
              _card(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        const Text('Customer Info', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                        const Spacer(),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Text(o.customerName, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16)),
                    const SizedBox(height: 4),
                    Text(o.customerPhone, style: const TextStyle(color: AppColors.textMuted)),
                    if (o.customerNotes != null && o.customerNotes!.isNotEmpty) ...[
                      const SizedBox(height: 4),
                      Text(o.customerNotes!, style: TextStyle(color: Colors.grey.shade600, fontSize: 13)),
                    ],
                    const SizedBox(height: 12),
                    SizedBox(
                      width: double.infinity,
                      child: OutlinedButton.icon(
                        onPressed: () => _call(o.customerPhone),
                        icon: const Icon(Icons.phone, size: 18),
                        label: const Text('Call Customer'),
                        style: OutlinedButton.styleFrom(
                          foregroundColor: AppColors.navy,
                          side: const BorderSide(color: AppColors.navy),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),

              // Payment + Items
              _card(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        const Text('Order & Payment', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                        const Spacer(),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          decoration: BoxDecoration(
                            color: o.isClear ? AppColors.greenBg : const Color(0xFFFEF3C7),
                            borderRadius: BorderRadius.circular(20),
                          ),
                          child: Text(
                            o.isClear ? 'Paid online' : (o.prepaidAmount > 0 ? 'Split payment' : 'COD'),
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                              color: o.isClear ? AppColors.green : const Color(0xFFB45309),
                            ),
                          ),
                        ),
                      ],
                    ),
                    if (o.items.isNotEmpty) ...[
                      const SizedBox(height: 12),
                      ...o.items.map(
                        (it) => Padding(
                          padding: const EdgeInsets.only(bottom: 10),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(it.name, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                                    Text(
                                      '${o.money(it.unitPrice)} × ${it.quantity}',
                                      style: const TextStyle(fontSize: 12, color: AppColors.textMuted),
                                    ),
                                  ],
                                ),
                              ),
                              Text(o.money(it.lineTotal), style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                            ],
                          ),
                        ),
                      ),
                      const Divider(),
                      _moneyRow(
                        'Subtotal · ${o.items.fold<int>(0, (s, i) => s + i.quantity)} items',
                        o.money(o.subtotal),
                      ),
                      _moneyRow('Shipping', o.money(o.shipping)),
                      const SizedBox(height: 4),
                      _moneyRow('Total', o.money(o.total), bold: true),
                      if (o.prepaidAmount > 0) ...[
                        _moneyRow('Paid online', o.money(o.prepaidAmount)),
                        _moneyRow('Cash portion', o.money(o.codDue)),
                      ],
                    ] else ...[
                      const SizedBox(height: 8),
                      Text('Total: ${o.money(o.total)}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    ],
                    if (o.isCod) ...[
                      const SizedBox(height: 12),
                      if (o.codCollected)
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: AppColors.greenBg,
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: const Text(
                            'COD amount collected ✓',
                            style: TextStyle(color: AppColors.green, fontWeight: FontWeight.w600),
                          ),
                        )
                      else if (_canEditOrCancel(o) && o.codDue > 0)
                        _paymentActions(
                          o,
                          onCash: _actionLoading ? null : _collectCod,
                          onOnline: _actionLoading ? null : () => _markOnline(split: false),
                          onSplit: _actionLoading ? null : () => _markOnline(split: true),
                        ),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: 12),

              if (o.statusHistory != null && o.statusHistory!.isNotEmpty)
                _card(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Status History', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                      const SizedBox(height: 12),
                      ...o.statusHistory!.map(
                        (h) => Padding(
                          padding: const EdgeInsets.only(bottom: 12),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Container(
                                width: 8,
                                height: 8,
                                margin: const EdgeInsets.only(top: 5),
                                decoration: const BoxDecoration(color: AppColors.navy, shape: BoxShape.circle),
                              ),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      h.status.replaceAll('_', ' '),
                                      style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                                    ),
                                    if (h.notes != null)
                                      Text(h.notes!, style: TextStyle(fontSize: 12, color: Colors.grey.shade600)),
                                    if (h.createdAt != null)
                                      Text(h.createdAt!, style: TextStyle(fontSize: 11, color: Colors.grey.shade400)),
                                  ],
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),

              // Edit / Cancel — scroll with content (not fixed)
              if (_canEditOrCancel(o)) ...[
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: _actionLoading ? null : _editOrder,
                        icon: const Icon(Icons.edit_outlined, size: 18),
                        label: const Text('Edit Items'),
                        style: OutlinedButton.styleFrom(
                          foregroundColor: AppColors.navy,
                          side: BorderSide(color: Colors.grey.shade300),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                          padding: const EdgeInsets.symmetric(vertical: 12),
                        ),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: _actionLoading ? null : _cancelOrder,
                        icon: const Icon(Icons.cancel_outlined, size: 18),
                        label: const Text('Cancel'),
                        style: OutlinedButton.styleFrom(
                          foregroundColor: Colors.red,
                          side: const BorderSide(color: Color(0xFFFECACA)),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                          padding: const EdgeInsets.symmetric(vertical: 12),
                        ),
                      ),
                    ),
                  ],
                ),
              ],

              const SizedBox(height: 12),
            ],
          ),
        ),

        if (o.nextAction != null)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
            decoration: BoxDecoration(
              color: Colors.white,
              border: const Border(top: BorderSide(color: AppColors.line)),
            ),
            child: SafeArea(
              child: SizedBox(
                height: 54,
                child: ElevatedButton(
                  onPressed: _actionLoading ? null : () => _doAction(o.nextAction!.action),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.navy,
                    foregroundColor: Colors.white,
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                  ),
                  child: _actionLoading
                      ? const SizedBox(
                          width: 24,
                          height: 24,
                          child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                        )
                      : Text(
                          o.nextAction!.action == 'accept'
                              ? 'Accept order'
                              : (o.nextAction!.action == 'delivery' && o.isCod && !o.codCollected)
                                  ? 'Choose payment'
                                  : o.nextAction!.label,
                          style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
                        ),
                ),
              ),
            ),
          ),
      ],
    );
  }

  Widget _jobSummary(OrderModel order) {
    final payment = order.isClear
        ? 'Paid online'
        : order.codCollected
            ? 'Cash collected'
            : order.status == 'CANCELLED'
                ? 'Order cancelled'
                : 'Cash to collect';
    return _card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 8,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text('Order #${order.id}', style: Theme.of(context).textTheme.titleLarge),
              _statusChip(order.status),
            ],
          ),
          const SizedBox(height: 12),
          _moneyRow(payment, order.isCod && !order.codCollected && order.status != 'CANCELLED'
              ? order.money(order.codDue)
              : order.money(order.total), bold: true),
          if (order.status == 'CANCELLED' && order.cancelReason?.isNotEmpty == true)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(order.cancelReason!, style: const TextStyle(color: AppColors.textMuted)),
            ),
        ],
      ),
    );
  }

  Future<void> _choosePayment(OrderModel order) async {
    final method = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text('Choose payment', style: Theme.of(sheetContext).textTheme.titleLarge),
              const SizedBox(height: 12),
              _moneyRow('Order total', order.money(order.total)),
              if (order.prepaidAmount > 0)
                _moneyRow('Recorded online', order.money(order.prepaidAmount)),
              _moneyRow('Cash to collect', order.money(order.codDue), bold: true),
              const SizedBox(height: 16),
              _paymentActions(
                order,
                onCash: () => Navigator.pop(sheetContext, 'cash'),
                onOnline: () => Navigator.pop(sheetContext, 'online'),
                onSplit: () => Navigator.pop(sheetContext, 'split'),
              ),
            ],
          ),
        ),
      ),
    );
    if (!mounted || method == null) return;
    if (method == 'cash') {
      await _collectCod();
    } else {
      await _markOnline(split: method == 'split');
    }
  }

  Widget _paymentActions(
    OrderModel order, {
    required VoidCallback? onCash,
    required VoidCallback? onOnline,
    required VoidCallback? onSplit,
  }) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ElevatedButton.icon(
          onPressed: order.codDue > 0 ? onCash : null,
          icon: const Icon(Icons.payments_outlined),
          label: Text('Collect COD · ${order.money(order.codDue)}'),
        ),
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            OutlinedButton.icon(onPressed: onOnline, icon: const Icon(Icons.receipt_long_outlined), label: const Text('Slip / Online')),
            OutlinedButton.icon(onPressed: order.codDue >= 0.01 ? onSplit : null, icon: const Icon(Icons.call_split_rounded), label: const Text('Split Payment')),
          ],
        ),
      ],
    );
  }

  Widget _routeCard(OrderModel order) {
    return _card(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Delivery route', style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 8),
          _routeStop(
            icon: Icons.trip_origin,
            label: 'Pickup',
            address: order.pickupAddress,
            onTap: () => _openMaps(order.pickupLat, order.pickupLng, order.pickupAddress),
          ),
          const Divider(height: 1),
          _routeStop(
            icon: Icons.location_on_outlined,
            label: 'Drop-off',
            address: order.destinationAddress,
            onTap: () => _openMapsWithOrigin(
              order.destinationLat, order.destinationLng, order.destinationAddress, navigate: true,
            ),
          ),
          if (order.distanceToDestinationKm != null)
            Text('${order.distanceLabel} straight-line to drop-off',
              style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
        ],
      ),
    );
  }

  Widget _routeStop({
    required IconData icon,
    required String label,
    required String address,
    required VoidCallback onTap,
  }) {
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Icon(icon),
      title: Text(label),
      subtitle: Text(address),
      trailing: const Icon(Icons.directions_outlined),
      onTap: onTap,
    );
  }

  // Edit/Cancel only before Confirm Delivery (not after DELIVERY / COMPLETED)
  bool _canEditOrCancel(OrderModel o) {
    return o.status == 'RIDER_ASSIGNED'
        || o.status == 'PICKUP'
        || o.status == 'IN_TRANSIT';
  }

  Widget _moneyRow(String label, String value, {bool bold = false}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(
        children: [
          Expanded(
            child: Text(
              label,
              style: TextStyle(
                fontSize: 13,
                color: bold ? AppColors.textDark : AppColors.textMuted,
                fontWeight: bold ? FontWeight.w700 : FontWeight.w400,
              ),
            ),
          ),
          Text(
            value,
            style: TextStyle(
              fontSize: 13,
              fontWeight: bold ? FontWeight.w800 : FontWeight.w600,
              color: bold ? AppColors.navy : AppColors.textDark,
            ),
          ),
        ],
      ),
    );
  }

  Widget _statusChip(String status) {
    final isDone = status == 'COMPLETED';
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: isDone ? AppColors.greenBg : AppColors.grayBadge,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        _badgeLabel(status),
        style: TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: isDone ? AppColors.green : AppColors.textMuted,
        ),
      ),
    );
  }

  Widget _card({Key? key, required Widget child}) {
    return Container(
      key: key,
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppColors.line),
      ),
      child: child,
    );
  }
}
