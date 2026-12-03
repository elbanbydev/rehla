@extends('rehla::layout')

@section('title', __('rehla::rehla.panel_title'))

@section('content')
    @if($journeys->keys() !== [])
        <div class="tabs">
            @foreach($journeys->keys() as $key)
                <a href="{{ route('rehla.dashboard', ['journey' => $key, 'absent_days' => $days]) }}"
                   class="{{ $key === $journey ? 'active' : '' }}">{{ $journeys->label($key) }}</a>
            @endforeach
        </div>
    @endif

    <form method="get" action="{{ route('rehla.dashboard') }}" class="filter-bar">
        <input type="hidden" name="journey" value="{{ $journey }}">
        <label for="absent_days">{{ __('rehla::rehla.filter_label') }}</label>
        <input type="number" id="absent_days" name="absent_days" min="0" max="3650" value="{{ $days }}">
        <span>{{ __('rehla::rehla.days_unit') }}</span>
        <button type="submit" class="btn">{{ __('rehla::rehla.filter_apply') }}</button>
        <span class="hint">{{ __('rehla::rehla.filter_hint') }}</span>
    </form>

    <table>
        <thead>
        <tr>
            <th>#</th>
            <th>{{ __('rehla::rehla.name_column') }}</th>
            @foreach($userColumns as $label)
                <th>{{ $label }}</th>
            @endforeach
            <th>{{ __('rehla::rehla.columns.completed') }}</th>
            <th>{{ __('rehla::rehla.columns.started') }}</th>
            <th>{{ __('rehla::rehla.columns.not_started') }}</th>
            <th>{{ __('rehla::rehla.last_visit') }}</th>
            <th>{{ __('rehla::rehla.last_followup') }}</th>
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
                <td>{{ $lastSeen[$user->getKey()] ?? null ? $lastSeen[$user->getKey()]->diffForHumans() : __('rehla::rehla.never_seen') }}</td>
                <td style="white-space: nowrap;">
                    {{ ($lastFollowUps[$user->getKey()] ?? null) !== null ? $lastFollowUps[$user->getKey()]->diffForHumans() : __('rehla::rehla.never_followup') }}
                    <button type="button" class="btn btn-plain btn-info" data-rehla-history
                            data-user-id="{{ $user->getKey() }}"
                            data-user-name="{{ $user->getAttribute($nameAttribute) }}"
                            title="{{ __('rehla::rehla.history.title') }}">i</button>
                </td>
                <td>
                    @if($phones[$user->getKey()] !== null)
                        <button type="button" class="btn btn-wa" data-rehla-wa
                                data-user-id="{{ $user->getKey() }}"
                                @if ($warnWithinHours > 0 && ($lastFollowUps[$user->getKey()] ?? null) !== null && $lastFollowUps[$user->getKey()]->gt(now()->subHours($warnWithinHours)))
                                data-recent-followup="{{ $lastFollowUps[$user->getKey()]->diffForHumans() }}"
                                @endif
                                @if (isset($optedOut[$user->getKey()]))
                                data-opted-out="1"
                                @endif
                                data-name="{{ $user->getAttribute($nameAttribute) }}"
                                data-number="{{ $phones[$user->getKey()] }}"
                                data-suggested="{{ $suggestions[$user->getKey()] ?? '' }}">
                            {{ __('rehla::rehla.whatsapp_button') }}
                        </button>
                    @else
                        <button type="button" class="btn" disabled title="{{ __('rehla::rehla.no_phone') }}">
                            {{ __('rehla::rehla.whatsapp_button') }}
                        </button>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($userColumns) + 7 }}">{{ __('rehla::rehla.empty_users') }}</td>
            </tr>
        @endforelse
        </tbody>
    </table>

    {{ $users->links() }}

    <div class="modal-overlay" id="rehla-modal">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="rehla-modal-title">
            <h2 id="rehla-modal-title">{{ __('rehla::rehla.modal.title') }}</h2>
            <div id="rehla-confirm" hidden>
                <p>{{ __('rehla::rehla.confirm.question') }}</p>
                <div class="field">
                    <label for="rehla-confirm-message">{{ __('rehla::rehla.confirm.actual_text') }}</label>
                    <textarea id="rehla-confirm-message"></textarea>
                </div>
                <div class="actions">
                    <button type="button" class="btn btn-plain" id="rehla-confirm-no">{{ __('rehla::rehla.confirm.not_sent') }}</button>
                    <button type="button" class="btn btn-wa" id="rehla-confirm-yes">{{ __('rehla::rehla.confirm.sent') }}</button>
                </div>
            </div>
            <div id="rehla-compose">
            <dl>
                <dt>{{ __('rehla::rehla.modal.name') }}</dt>
                <dd id="rehla-modal-name"></dd>
                <dt>{{ __('rehla::rehla.modal.number') }}</dt>
                <dd id="rehla-modal-number" dir="ltr"></dd>
            </dl>
            <div class="followup-warning" id="rehla-modal-warning" hidden></div>
            <div class="followup-warning" id="rehla-modal-optout" hidden>
                <label><input type="checkbox" id="rehla-optout-override"> {{ __('rehla::rehla.modal.optout_override') }}</label>
            </div>
            <div class="field">
                <label for="rehla-modal-template">{{ __('rehla::rehla.modal.template') }}</label>
                <select id="rehla-modal-template"></select>
            </div>
            <div class="field">
                <label for="rehla-modal-message">{{ __('rehla::rehla.modal.message') }}</label>
                <textarea id="rehla-modal-message"></textarea>
            </div>
            <div class="actions">
                <button type="button" class="btn btn-plain" id="rehla-modal-cancel">{{ __('rehla::rehla.modal.cancel') }}</button>
                <button type="button" class="btn btn-wa" id="rehla-modal-send">{{ __('rehla::rehla.modal.send') }}</button>
            </div>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="rehla-history-modal">
        <div class="modal" role="dialog" aria-modal="true">
            <h2 id="rehla-history-title"></h2>
            <div id="rehla-history-body"></div>
            <div class="actions">
                <button type="button" class="btn btn-plain" id="rehla-history-close">{{ __('rehla::rehla.history.close') }}</button>
            </div>
        </div>
    </div>

    <script id="rehla-templates" type="application/json">{{ Illuminate\Support\Js::from($templates->map(static fn ($t) => ['id' => $t->id, 'title' => $t->title, 'content' => $t->content, 'type' => $t->type->value, 'step' => $t->step, 'journey' => $t->journey])->values()) }}</script>
    <script>
        (function () {
            'use strict';

            var templates = JSON.parse(document.getElementById('rehla-templates').textContent);
            var overlay = document.getElementById('rehla-modal');
            var nameEl = document.getElementById('rehla-modal-name');
            var warningEl = document.getElementById('rehla-modal-warning');
            var optoutEl = document.getElementById('rehla-modal-optout');
            var optoutOverrideEl = document.getElementById('rehla-optout-override');
            var sendButtonEl = document.getElementById('rehla-modal-send');
            var optedOut = false;
            var numberEl = document.getElementById('rehla-modal-number');
            var selectEl = document.getElementById('rehla-modal-template');
            var messageEl = document.getElementById('rehla-modal-message');
            var number = '';
            var currentName = '';
            var currentUserId = '';
            var pendingRecord = Promise.resolve(null);
            var composeEl = document.getElementById('rehla-compose');
            var confirmEl = document.getElementById('rehla-confirm');
            var confirmMessageEl = document.getElementById('rehla-confirm-message');
            var storeUrl = @json(route('rehla.follow-ups.store'));
            var historyUrl = @json(route('rehla.follow-ups.index'));
            var confirmSent = @json($confirmSent);
            var confirmUrl = @json(route('rehla.follow-ups.confirm', ['id' => '__ID__']));
            var csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
@php($rehlaJsLabels = ['by' => __('rehla::rehla.history.by'), 'about' => __('rehla::rehla.history.about'), 'empty' => __('rehla::rehla.history.empty'), 'loading' => __('rehla::rehla.history.loading'), 'recent' => __('rehla::rehla.modal.recent_warning'), 'automatic' => __('rehla::rehla.history.automatic'), 'status' => ['sent' => __('rehla::rehla.history.status.sent'), 'opened' => __('rehla::rehla.history.status.opened'), 'not_sent' => __('rehla::rehla.history.status.not_sent'), 'queued' => __('rehla::rehla.history.status.queued'), 'failed' => __('rehla::rehla.history.status.failed'), 'simulated' => __('rehla::rehla.history.status.simulated'), 'cancelled' => __('rehla::rehla.history.status.cancelled')]])
            var labels = @json($rehlaJsLabels);

            function fillSelect(selectedId) {
                selectEl.textContent = '';
                var placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = @json(__('rehla::rehla.modal.choose'));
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

            document.querySelectorAll('[data-rehla-wa]').forEach(function (button) {
                button.addEventListener('click', function () {
                    number = button.getAttribute('data-number') || '';
                    currentName = button.getAttribute('data-name') || '';
                    currentUserId = button.getAttribute('data-user-id') || '';
                    composeEl.hidden = false;
                    confirmEl.hidden = true;
                    nameEl.textContent = currentName;
                    var recent = button.getAttribute('data-recent-followup');
                    optedOut = button.getAttribute('data-opted-out') === '1';
                    optoutEl.hidden = !optedOut;
                    optoutOverrideEl.checked = false;
                    sendButtonEl.disabled = optedOut;
                    warningEl.hidden = !recent;
                    warningEl.textContent = recent ? labels.recent + ' (' + recent + ')' : '';
                    numberEl.textContent = number;
                    fillSelect(button.getAttribute('data-suggested') || '');
                    syncMessage();
                    overlay.classList.add('open');
                });
            });

            selectEl.addEventListener('change', syncMessage);

            document.getElementById('rehla-modal-cancel').addEventListener('click', function () {
                overlay.classList.remove('open');
            });

            overlay.addEventListener('click', function (event) {
                if (event.target === overlay) {
                    overlay.classList.remove('open');
                }
            });

            optoutOverrideEl.addEventListener('change', function () {
                sendButtonEl.disabled = optedOut && !optoutOverrideEl.checked;
            });

            document.getElementById('rehla-modal-send').addEventListener('click', function () {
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

                pendingRecord = fetch(storeUrl, {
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
                        step: selected ? selected.step : null,
                        override_opt_out: optedOut && optoutOverrideEl.checked
                    })
                }).then(function (response) {
                    return response.ok ? response.json() : null;
                }).then(function (data) {
                    return data && data.id ? data.id : null;
                }).catch(function () {
                    return null;
                });

                window.open('https://wa.me/' + number + '?text=' + encodeURIComponent(message), '_blank', 'noopener');

                if (!confirmSent) {
                    pendingRecord.then(function () {
                        window.location.reload();
                    });
                    return;
                }

                confirmMessageEl.value = message;
                composeEl.hidden = true;
                confirmEl.hidden = false;
            });

            function settle(outcome) {
                var text = confirmMessageEl.value;
                pendingRecord.then(function (id) {
                    if (id === null) {
                        overlay.classList.remove('open');
                        return null;
                    }
                    return fetch(confirmUrl.replace('__ID__', id), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({outcome: outcome, message: text})
                    }).then(function () {
                        window.location.reload();
                    });
                }).catch(function () {
                    overlay.classList.remove('open');
                });
            }

            document.getElementById('rehla-confirm-yes').addEventListener('click', function () { settle('sent'); });
            document.getElementById('rehla-confirm-no').addEventListener('click', function () { settle('not_sent'); });

            var historyOverlay = document.getElementById('rehla-history-modal');
            var historyTitle = document.getElementById('rehla-history-title');
            var historyBody = document.getElementById('rehla-history-body');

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
                    var bits = [item.ago, labels.status[item.status] || item.status];
                    if (item.source === 'automation') {
                        bits.push(labels.automatic);
                    }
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

            document.querySelectorAll('[data-rehla-history]').forEach(function (button) {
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

            document.getElementById('rehla-history-close').addEventListener('click', function () {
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
