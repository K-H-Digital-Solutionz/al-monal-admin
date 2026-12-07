@props(['order'])

@if($order->deletionRequiresPassword())
    <x-admin.protected-delete :action="route('admin.orders.destroy', $order)"
        :title="'Delete order #' . $order->id . '?'"
        description="This permanently deletes the order and its payment details. This action does not send a refund."
        aria-label="Delete order {{ $order->id }}">
        Delete
    </x-admin.protected-delete>
@else
    <form method="POST" action="{{ route('admin.orders.destroy', $order) }}"
          onsubmit="return confirm('Permanently delete order #{{ $order->id }}?');">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete order {{ $order->id }}">
            <x-admin.icon name="trash" /> Delete
        </button>
    </form>
@endif
