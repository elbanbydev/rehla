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
            <th>{{ __('rihla::rihla.last_followup') }}</th>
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
                <td style="white-space: nowrap;">
                    {{ ($lastFollowUps[$user->getKey()] ?? null) !== null ? $lastFollowUps[$user->getKey()]->diffForHumans() : __('rihla::rihla.never_followup') }}
                    <button type="button" class="btn btn-plain btn-info" data-rihla-history
                            data-user-id="{{ $user->getKey() }}"
                            data-user-name="{{ $user->getAttribute($nameAttribute) }}"
                            title="{{ __('rihla::rihla.history.title') }}">i</button>
                </td>
                <td>
                    @if($phones[$user->getKey()] !== null)
                        <button type="button" class="btn btn-wa" data-rihla-wa
                                data-user-id="{{ $user->getKey() }}"
                                @if ($warnWithinHours > 0 && ($lastFollowUps[$user->getKey()] ?? null) !== null && $lastFollowUps[$user->getKey()]->gt(now()->subHours($warnWithinHours)))
                                data-recent-followup="{{ $lastFollowUps[$user->getKey()]->diffForHumans() }}"
                                @endif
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
                <td colspan="{{ count($userColumns) + 7 }}">{{ __('rihla::rihla.empty_users') }}</td>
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
            <div class="followup-warning" id="rihla-modal-warning" hidden></div>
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

    <div class="modal-overlay" id="rihla-history-modal">
        <div class="modal" role="dialog" aria-modal="true">
            <h2 id="rihla-history-title"></h2>
            <div id="rihla-history-body"></div>
            <div class="actions">
                <button type="button" class="btn btn-plain" id="rihla-history-close">{{ __('rihla::rihla.history.close') }}</button>
            </div>
        </div>
    </div>

    <script id="rihla-templates" type="application/json">{{ Illuminate\Support\Js::from($templates->map(static fn ($t) => ['id' => $t->id, 'title' => $t->title, 'content' => $t->content, 'type' => $t->type->value, 'step' => $t->step, 'journey' => $t->journey])->values()) }}</script>
    <script>
        (function () {
            'use strict';

            var templates = JSON.parse(document.getElementById('rihla-templates').textContent);
            var overlay = document.getElementById('rihla-modal');
            var nameEl = document.getElementById('rihla-modal-name');
            var warningEl = document.getElementById('rihla-modal-warning');
            var numberEl = document.getElementById('rihla-modal-number');
            var selectEl = document.getElementById('rihla-modal-template');
            var messageEl = document.getElementById('rihla-modal-message');
            var number = '';
            var currentName = '';
            var currentUserId = '';
            var storeUrl = @json(route('rihla.follow-ups.store'));
            var historyUrl = @json(route('rihla.follow-ups.index'));
            var csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
@php($rihlaJsLabels = ['by' => __('rihla::rihla.history.by'), 'about' => __('rihla::rihla.history.about'), 'empty' => __('rihla::rihla.history.empty'), 'loading' => __('rihla::rihla.history.loading'), 'recent' => __('rihla::rihla.modal.recent_warning')])
            var labels = @json($rihlaJsLabels);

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
                    currentUserId = button.getAttribute('data-user-id') || '';
                    nameEl.textContent = currentName;
                    var recent = button.getAttribute('data-recent-followup');
                    warningEl.hidden = !recent;
                    warningEl.textContent = recent ? labels.recent + ' (' + recent + ')' : '';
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

                var selected = null;
                templates.forEach(function (template) {
                    if (String(template.id) === selectEl.value) {
                        selected = template;
                    }
                });

                try {
                    fetch(storeUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            user_id: currentUserId,
                            message: message,
                            template_id: selected ? selected.id : null,
                            journey: selected ? selected.journey : null,
                            step: selected ? selected.step : null
                        }),
                        keepalive: true
                    });
                } catch (error) { /* recording is best-effort; never block the admin */ }

                window.open('https://wa.me/' + number + '?text=' + encodeURIComponent(message), '_blank', 'noopener');
            });

            var historyOverlay = document.getElementById('rihla-history-modal');
            var historyTitle = document.getElementById('rihla-history-title');
            var historyBody = document.getElementById('rihla-history-body');

            function renderHistory(items) {
                historyBody.textContent = '';
                if (!items.length) {
                    historyBody.textContent = labels.empty;
                    return;
                }
                items.forEach(function (item) {
                    var row = document.createElement('div');
                    row.className = 'followup-item';
                    var message = document.createElement('div');
                    message.className = 'followup-message';
                    message.dir = 'auto';
                    message.textContent = item.message;
                    var meta = document.createElement('div');
                    meta.className = 'followup-meta';
                    meta.dir = 'auto';
                    var bits = [item.ago];
                    if (item.sender_name) {
                        bits.push(labels.by + ' ' + item.sender_name);
                    }
                    var about = item.template_title || item.step;
                    if (about) {
                        bits.push(labels.about + ': ' + about);
                    }
                    meta.textContent = bits.join(' · ');
                    row.appendChild(message);
                    row.appendChild(meta);
                    historyBody.appendChild(row);
                });
            }

            document.querySelectorAll('[data-rihla-history]').forEach(function (button) {
                button.addEventListener('click', function () {
                    historyTitle.textContent = button.getAttribute('data-user-name') || '';
                    historyBody.textContent = labels.loading;
                    historyOverlay.classList.add('open');
                    fetch(historyUrl + '?user_id=' + encodeURIComponent(button.getAttribute('data-user-id') || ''), {
                        headers: {'Accept': 'application/json'}
                    }).then(function (response) {
                        return response.ok ? response.json() : Promise.reject(new Error('failed'));
                    }).then(function (data) {
                        renderHistory(data.items || []);
                    }).catch(function () {
                        historyBody.textContent = labels.empty;
                    });
                });
            });

            document.getElementById('rihla-history-close').addEventListener('click', function () {
                historyOverlay.classList.remove('open');
            });

            historyOverlay.addEventListener('click', function (event) {
                if (event.target === historyOverlay) {
                    historyOverlay.classList.remove('open');
                }
            });
        })();
    </script>
@endsection
