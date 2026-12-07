@props(['action', 'title', 'description'])

<button type="button" {{ $attributes->class('btn btn-sm btn-outline-danger') }}
        data-bs-toggle="modal" data-bs-target="#protectedDeleteModal"
        data-delete-action="{{ $action }}" data-delete-title="{{ $title }}"
        data-delete-description="{{ $description }}">
    <x-admin.icon name="trash" /> {{ $slot }}
</button>

@once
    @push('modals')
        <div class="modal fade" id="protectedDeleteModal" tabindex="-1" aria-labelledby="protectedDeleteTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="POST">
                    @csrf
                    @method('DELETE')
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="protectedDeleteTitle"></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p id="protectedDeleteDescription"></p>
                        <label for="protectedDeletePassword" class="form-label">Current admin password</label>
                        <input type="password" class="form-control" id="protectedDeletePassword" name="current_password"
                               autocomplete="current-password" required>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Confirm deletion</button>
                    </div>
                </form>
            </div>
        </div>
    @endpush

    @push('scripts')
        <script>
            (() => {
                const modal = document.getElementById('protectedDeleteModal');
                const form = modal.querySelector('form');
                const password = document.getElementById('protectedDeletePassword');

                modal.addEventListener('show.bs.modal', event => {
                    const trigger = event.relatedTarget;
                    if (!trigger?.dataset.deleteAction) {
                        event.preventDefault();
                        return;
                    }
                    form.reset();
                    form.action = trigger.dataset.deleteAction;
                    document.getElementById('protectedDeleteTitle').textContent = trigger.dataset.deleteTitle;
                    document.getElementById('protectedDeleteDescription').textContent = trigger.dataset.deleteDescription;
                });
                modal.addEventListener('shown.bs.modal', () => password.focus());
                modal.addEventListener('hidden.bs.modal', () => form.reset());
            })();
        </script>
    @endpush
@endonce
