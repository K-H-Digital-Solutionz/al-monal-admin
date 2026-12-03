<span class="admin-status admin-status--{{ strtolower($status) }}">
    {{ $status === 'ORDER_CREATED' ? 'Awaiting rider' : Str::headline(strtolower($status)) }}
</span>
