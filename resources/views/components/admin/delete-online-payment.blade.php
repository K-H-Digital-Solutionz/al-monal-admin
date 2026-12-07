@props(['order'])

<x-admin.protected-delete :action="route('admin.payments.online.destroy', $order)"
    :title="'Delete online payment for order #' . $order->id . '?'"
    :description="$order->canResetOnlinePaymentToCash()
        ? 'The online entry and slip will be removed, and the order will return to cash due. This does not send a refund.'
        : 'The payment and slip will be removed from Online Payments. The original order amounts, delivery, and COD records will be preserved. This does not send a refund.'">
    {{ $slot }}
</x-admin.protected-delete>
