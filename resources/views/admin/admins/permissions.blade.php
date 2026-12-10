@php
    $selected = (array) old('permissions', $selectedPermissions);
@endphp
<div class="col-12" id="workspace-permissions">
    <div class="admin-permissions-heading">
        <div>
            <h3 class="h5 mb-1">Workspace access</h3>
            <p class="text-muted small mb-0">Choose sidebar pages and the actions available on each page.</p>
        </div>
        <output class="admin-permissions-count" id="workspace-page-count" aria-live="polite" hidden></output>
    </div>
    <div class="admin-permissions-list">
        @foreach(config('admin_access.sections') as $page => $section)
            <fieldset data-permission-section class="admin-permission-section">
                <legend class="admin-permission-title">
                    <x-admin.icon :name="$section['icon']" /> {{ $section['label'] }}
                </legend>
                <div class="admin-permission-options">
                    <label class="admin-permission-choice fw-semibold">
                        <input type="checkbox" name="permissions[]" value="{{ $page }}" data-permission-page
                            aria-label="Show {{ $section['label'] }} in sidebar" @checked(in_array($page, $selected, true))>
                        <span>Show in sidebar</span>
                    </label>
                    @if(count($section['actions'] ?? []) > 1)
                        <label class="admin-permission-choice admin-permission-bulk fw-semibold" data-permission-bulk-label hidden>
                            <input type="checkbox" data-permission-bulk aria-label="All actions for {{ $section['label'] }}">
                            <span>All actions</span>
                        </label>
                    @endif
                    @if(!empty($section['actions']))
                        <div class="admin-permission-actions">
                            @foreach($section['actions'] as $action => $label)
                                <label class="admin-permission-choice">
                                    <input type="checkbox" name="permissions[]" value="{{ $action }}" data-permission-action
                                        @checked(in_array($action, $selected, true))>
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
            </fieldset>
        @endforeach
    </div>
</div>

@push('scripts')
<script>
    (() => {
        const workspace = document.getElementById('workspace-permissions');
        const count = document.getElementById('workspace-page-count');
        const pages = [...workspace.querySelectorAll('[data-permission-page]')];
        const sections = pages.map(page => {
            const section = page.closest('[data-permission-section]');
            return {
                page,
                actions: [...section.querySelectorAll('[data-permission-action]')],
                bulk: section.querySelector('[data-permission-bulk]'),
            };
        });

        function updatePermissions() {
            for (const { page, actions, bulk } of sections) {
                for (const action of actions) {
                    action.disabled = !page.checked;
                }

                if (bulk) {
                    const selected = page.checked ? actions.filter(action => action.checked).length : 0;
                    bulk.checked = selected === actions.length;
                    bulk.indeterminate = selected > 0 && selected < actions.length;
                    bulk.closest('[data-permission-bulk-label]').hidden = false;
                }
            }

            const total = pages.filter(page => page.checked).length;
            count.textContent = total === 1 ? '1 sidebar page' : total + ' sidebar pages';
            count.hidden = false;
        }

        for (const { page, actions, bulk } of sections) {
            bulk?.addEventListener('change', () => {
                if (bulk.checked) page.checked = true;
                for (const action of actions) action.checked = bulk.checked;
            });
        }

        workspace.addEventListener('change', updatePermissions);
        updatePermissions();
    })();
</script>
@endpush
