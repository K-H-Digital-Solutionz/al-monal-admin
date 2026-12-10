import 'package:flutter/material.dart';

import '../../../core/theme/app_theme.dart';
import '../../../data/models/order_model.dart';

class ClosedOrderCard extends StatelessWidget {
  const ClosedOrderCard({
    super.key,
    required this.order,
    required this.onTap,
  });

  final OrderModel order;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final cancelled = order.status == 'CANCELLED';
    final hasSplitPayment = order.isCod && order.prepaidAmount > 0;
    final payment = order.isClear
        ? 'Paid online'
        : order.codCollected
            ? 'Cash collected'
            : 'COD pending';
    final statusColor = cancelled ? const Color(0xFF92382F) : AppColors.primary;

    return Material(
      color: AppColors.card,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: const BorderSide(color: AppColors.line),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        key: ValueKey('open-closed-order-${order.id}'),
        onTap: onTap,
        mouseCursor: SystemMouseCursors.click,
        hoverColor: AppColors.greenBg,
        focusColor: AppColors.greenBg,
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Order #${order.id}',
                      style: const TextStyle(
                        color: AppColors.primary,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      order.customerName,
                      style: const TextStyle(
                        color: AppColors.textDark,
                        fontSize: 16,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 6),
                    Wrap(
                      spacing: 10,
                      runSpacing: 4,
                      children: [
                        Text(
                          cancelled ? 'Cancelled' : 'Completed',
                          style: TextStyle(
                            color: statusColor,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        Text(payment,
                            style: const TextStyle(color: AppColors.textMuted)),
                      ],
                    ),
                    if (hasSplitPayment)
                      Text(
                        'Online ${order.money(order.prepaidAmount)} · Cash ${order.money(order.codDue)}',
                        style: const TextStyle(color: AppColors.textMuted),
                      ),
                    if (cancelled && order.cancelReason?.isNotEmpty == true)
                      Text(
                        order.cancelReason!,
                        style: const TextStyle(color: AppColors.textMuted),
                      ),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
                decoration: BoxDecoration(
                  color: AppColors.greenBg,
                  borderRadius: BorderRadius.circular(9),
                ),
                child: const Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text('View',
                        style: TextStyle(
                            color: AppColors.primary,
                            fontWeight: FontWeight.w700)),
                    Icon(Icons.chevron_right_rounded, color: AppColors.primary),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
