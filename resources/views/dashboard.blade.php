@extends('rihla::layout')

@section('title', __('rihla::rihla.panel_title'))

@section('content')
    @if($journeys->keys() !== [])
        <div class="tabs">
            @foreach($journeys->keys() as $key)
                <a href="{{ route('rihla.dashboard', ['journey' => $key, 'absent_days' => $days]) }}"
                   class="{{ $key === $journey ? 'active' : '' }}">{{ $journeys->label($key) }}</a>
            @endforeach
        </div>
    @endif

    <form method="get" action="{{ route('rihla.dashboard') }}" class="filter-bar">
        <input type="hidden" name="journey" value="{{ $journey }}">
        <label for="absent_days">{{ __('rihla::rihla.filter_label') }}</label>
        <input type="number" id="absent_days" name="absent_days" min="0" max="3650" value="{{ $days }}">
        <span>{{ __('rihla::rihla.days_unit') }}</span>
        <button type="submit" class="btn">{{ __('rihla::rihla.filter_apply') }}</button>
        <span class="hint">{{ __('rihla::rihla.filter_hint') }}</span>
    </form>

    <table>
        <thead>
        <tr>
            <th>#</th>
            <th>{{ __('rihla::rihla.name_column') }}</th>
            @foreach($userColumns as $label)
                <th>{{ $label }}</th>
            @endforeach
            <th>{{ __('rihla::rihla.columns.completed') }}</th>
            <th>{{ __('rihla::rihla.columns.started') }}</th>
            <th>{{ __('rihla::rihla.columns.not_started') }}</th>
            <th>{{ __('rihla::rihla.last_visit') }}</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        @forelse($users as $user)
            @php($summary = $summaries[$user->getKey()])
            <tr>
                <td>{{ $user->getKey() }}</td>
                <td>{{ $user->getAttribute($nameAttribute) }}</td>
                @foreach($userColumns as $attribute => $label)
                    <td>{{ $user->getAttribute($attribute) }}</td>
                @endforeach
                <td>
                    @foreach($summary->completedSteps as $step)
                        <span class="badge badge-done">{{ $steps[$step] ?? $step }}</span>
                    @endforeach
                </td>
                <td>
                    @foreach($summary->startedSteps as $step)
                        <span class="badge badge-started">{{ $steps[$step] ?? $step }}</span>
                    @endforeach
                </td>
                <td>
                    @foreach($summary->notStartedSteps as $step)
                        <span class="badge badge-todo">{{ $steps[$step] ?? $step }}</span>
                    @endforeach
                </td>
                <td>{{ $lastSeen[$user->getKey()] ?? null ? $lastSeen[$user->getKey()]->diffForHumans() : __('rihla::rihla.never_seen') }}</td>
                <td>
                    @if($phones[$user->getKey()] !== null)
                        <button type="button" class="btn btn-wa" data-rihla-wa
                                data-name="{{ $user->getAttribute($nameAttribute) }}"
                                data-number="{{ $phones[$user->getKey()] }}"
                                data-suggested="{{ $suggestions[$user->getKey()] ?? '' }}">
                            {{ __('rihla::rihla.whatsapp_button') }}
                        </button>
                    @else
                        <button type="button" class="btn" disabled title="{{ __('rihla::rihla.no_phone') }}">
                            {{ __('rihla::rihla.whatsapp_button') }}
                        </button>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($userColumns) + 6 }}">{{ __('rihla::rihla.empty_users') }}</td>
            </tr>
        @endforelse
        </tbody>
    </table>

    {{ $users->links() }}

    <div class="modal-overlay" id="rihla-modal">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="rihla-modal-title">
            <h2 id="rihla-modal-title">{{ __('rihla::rihla.modal.title') }}</h2>
            <dl>
                <dt>{{ __('rihla::rihla.modal.name') }}</dt>
                <dd id="rihla-modal-name"></dd>
                <dt>{{ __('rihla::rihla.modal.number') }}</dt>
                <dd id="rihla-modal-number" dir="ltr"></dd>
            </dl>
            <div class="field">
                <label for="rihla-modal-template">{{ __('rihla::rihla.modal.template') }}</label>
                <select id="rihla-modal-template"></select>
            </div>
            <div class="field">
                <label for="rihla-modal-message">{{ __('rihla::rihla.modal.message') }}</label>
                <textarea id="rihla-modal-message"></textarea>
            </div>
            <div class="actions">
                <button type="button" class="btn btn-plain" id="rihla-modal-cancel">{{ __('rihla::rihla.modal.cancel') }}</button>
                <button type="button" class="btn btn-wa" id="rihla-modal-send">{{ __('rihla::rihla.modal.send') }}</button>
            </div>
        </div>
    </div>

    <script id="rihla-templates" type="application/json">{{ Illuminate\Support\Js::from($templates->map(static fn ($t) => ['id' => $t->id, 'title' => $t->title, 'content' => $t->content, 'type' => $t->type->value, 'step' => $t->step])->values()) }}</script>
    <script>
        (function () {
            'use strict';

            var templates = JSON.parse(document.getElementById('rihla-templates').textContent);
            var overlay = document.getElementById('rihla-modal');
            var nameEl = document.getElementById('rihla-modal-name');
            var numberEl = document.getElementById('rihla-modal-number');
            var selectEl = document.getElementById('rihla-modal-template');
            var messageEl = document.getElementById('rihla-modal-message');
            var number = '';
            var currentName = '';

            function fillSelect(selectedId) {
                selectEl.textContent = '';
                var placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = @json(__('rihla::rihla.modal.choose'));
                selectEl.appendChild(placeholder);
                templates.forEach(function (template) {
                    var option = document.createElement('option');
                    option.value = String(template.id);
                    option.textContent = template.title;
                    if (String(template.id) === String(selectedId)) {
                        option.selected = true;
                    }
                    selectEl.appendChild(option);
                });
            }

            function syncMessage() {
                var found = null;
                templates.forEach(function (template) {
                    if (String(template.id) === selectEl.value) {
                        found = template;
                    }
                });
                messageEl.value = found ? found.content.split('{name}').join(currentName) : '';
            }

            document.querySelectorAll('[data-rihla-wa]').forEach(function (button) {
                button.addEventListener('click', function () {
                    number = button.getAttribute('data-number') || '';
                    currentName = button.getAttribute('data-name') || '';
                    nameEl.textContent = currentName;
                    numberEl.textContent = number;
                    fillSelect(button.getAttribute('data-suggested') || '');
                    syncMessage();
                    overlay.classList.add('open');
                });
            });

            selectEl.addEventListener('change', syncMessage);

            document.getElementById('rihla-modal-cancel').addEventListener('click', function () {
                overlay.classList.remove('open');
            });

            overlay.addEventListener('click', function (event) {
                if (event.target === overlay) {
                    overlay.classList.remove('open');
                }
            });

            document.getElementById('rihla-modal-send').addEventListener('click', function () {
                var message = messageEl.value;
                if (!number || !message) {
                    return;
                }
                window.open('https://wa.me/' + number + '?text=' + encodeURIComponent(message), '_blank', 'noopener');
            });
        })();
    </script>
@endsection
