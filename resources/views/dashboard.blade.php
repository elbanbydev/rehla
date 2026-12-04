@extends('stepwise::layout')

@section('title', __('stepwise::stepwise.panel_title'))

@section('content')
    @if($journeys->keys() !== [])
        <div class="tabs">
            @foreach($journeys->keys() as $key)
                <a href="{{ route('stepwise.dashboard', ['journey' => $key, 'absent_days' => $days]) }}"
                   class="{{ $key === $journey ? 'active' : '' }}">{{ $journeys->label($key) }}</a>
            @endforeach
        </div>
    @endif

    <form method="get" action="{{ route('stepwise.dashboard') }}" class="filter-bar">
        <input type="hidden" name="journey" value="{{ $journey }}">
        <label for="absent_days">{{ __('stepwise::stepwise.filter_label') }}</label>
        <input type="number" id="absent_days" name="absent_days" min="0" max="3650" value="{{ $days }}">
        <span>{{ __('stepwise::stepwise.days_unit') }}</span>
        <button type="submit" class="btn">{{ __('stepwise::stepwise.filter_apply') }}</button>
        <span class="hint">{{ __('stepwise::stepwise.filter_hint') }}</span>
    </form>

    <table>
        <thead>
        <tr>
            <th>#</th>
            <th>{{ __('stepwise::stepwise.name_column') }}</th>
            @foreach($userColumns as $label)
                <th>{{ $label }}</th>
            @endforeach
            <th>{{ __('stepwise::stepwise.columns.completed') }}</th>
            <th>{{ __('stepwise::stepwise.columns.started') }}</th>
            <th>{{ __('stepwise::stepwise.columns.not_started') }}</th>
            <th>{{ __('stepwise::stepwise.last_visit') }}</th>
            <th>{{ __('stepwise::stepwise.last_followup') }}</th>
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
                <td>{{ $lastSeen[$user->getKey()] ?? null ? $lastSeen[$user->getKey()]->diffForHumans() : __('stepwise::stepwise.never_seen') }}</td>
                <td style="white-space: nowrap;">
                    {{ ($lastFollowUps[$user->getKey()] ?? null) !== null ? $lastFollowUps[$user->getKey()]->diffForHumans() : __('stepwise::stepwise.never_followup') }}
                    <button type="button" class="btn btn-plain btn-info" data-stepwise-history
                            data-user-id="{{ $user->getKey() }}"
                            data-user-name="{{ $user->getAttribute($nameAttribute) }}"
                            title="{{ __('stepwise::stepwise.history.title') }}">i</button>
                </td>
                <td>
                    @if($phones[$user->getKey()] !== null)
                        <button type="button" class="btn btn-wa" data-stepwise-wa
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
                            {{ __('stepwise::stepwise.whatsapp_button') }}
                        </button>
                    @else
                        <button type="button" class="btn" disabled title="{{ __('stepwise::stepwise.no_phone') }}">
                            {{ __('stepwise::stepwise.whatsapp_button') }}
                        </button>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($userColumns) + 7 }}">{{ __('stepwise::stepwise.empty_users') }}</td>
            </tr>
        @endforelse
        </tbody>
    </table>

    {{ $users->links() }}

    <div class="modal-overlay" id="stepwise-modal">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="stepwise-modal-title">
            <h2 id="stepwise-modal-title">{{ __('stepwise::stepwise.modal.title') }}</h2>
            <div id="stepwise-confirm" hidden>
                <p>{{ __('stepwise::stepwise.confirm.question') }}</p>
                <div class="field">
                    <label for="stepwise-confirm-message">{{ __('stepwise::stepwise.confirm.actual_text') }}</label>
                    <textarea id="stepwise-confirm-message"></textarea>
                </div>
                <div class="actions">
                    <button type="button" class="btn btn-plain" id="stepwise-confirm-no">{{ __('stepwise::stepwise.confirm.not_sent') }}</button>
                    <button type="button" class="btn btn-wa" id="stepwise-confirm-yes">{{ __('stepwise::stepwise.confirm.sent') }}</button>
                </div>
            </div>
            <div id="stepwise-compose">
            <dl>
                <dt>{{ __('stepwise::stepwise.modal.name') }}</dt>
                <dd id="stepwise-modal-name"></dd>
                <dt>{{ __('stepwise::stepwise.modal.number') }}</dt>
                <dd id="stepwise-modal-number" dir="ltr"></dd>
            </dl>
            <div class="followup-warning" id="stepwise-modal-warning" hidden></div>
            <div class="followup-warning" id="stepwise-modal-optout" hidden>
                <label><input type="checkbox" id="stepwise-optout-override"> {{ __('stepwise::stepwise.modal.optout_override') }}</label>
            </div>
            <div class="field">
                <label for="stepwise-modal-template">{{ __('stepwise::stepwise.modal.template') }}</label>
                <select id="stepwise-modal-template"></select>
            </div>
            <div class="field">
                <label for="stepwise-modal-message">{{ __('stepwise::stepwise.modal.message') }}</label>
                <textarea id="stepwise-modal-message"></textarea>
            </div>
            <div class="actions">
                <button type="button" class="btn btn-plain" id="stepwise-modal-cancel">{{ __('stepwise::stepwise.modal.cancel') }}</button>
                <button type="button" class="btn btn-wa" id="stepwise-modal-send">{{ __('stepwise::stepwise.modal.send') }}</button>
            </div>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="stepwise-history-modal">
        <div class="modal" role="dialog" aria-modal="true">
            <h2 id="stepwise-history-title"></h2>
            <div id="stepwise-history-body"></div>
            <div class="actions">
                <button type="button" class="btn btn-plain" id="stepwise-history-close">{{ __('stepwise::stepwise.history.close') }}</button>
            </div>
        </div>
    </div>

    <script id="stepwise-templates" type="application/json">{{ Illuminate\Support\Js::from($templates->map(static fn ($t) => ['id' => $t->id, 'title' => $t->title, 'content' => $t->content, 'type' => $t->type->value, 'step' => $t->step, 'journey' => $t->journey])->values()) }}</script>
    <script>
        (function () {
            'use strict';

            var templates = JSON.parse(document.getElementById('stepwise-templates').textContent);
            var overlay = document.getElementById('stepwise-modal');
            var nameEl = document.getElementById('stepwise-modal-name');
            var warningEl = document.getElementById('stepwise-modal-warning');
            var optoutEl = document.getElementById('stepwise-modal-optout');
            var optoutOverrideEl = document.getElementById('stepwise-optout-override');
            var sendButtonEl = document.getElementById('stepwise-modal-send');
            var optedOut = false;
            var numberEl = document.getElementById('stepwise-modal-number');
            var selectEl = document.getElementById('stepwise-modal-template');
            var messageEl = document.getElementById('stepwise-modal-message');
            var number = '';
            var currentName = '';
            var currentUserId = '';
            var pendingRecord = Promise.resolve(null);
            var composeEl = document.getElementById('stepwise-compose');
            var confirmEl = document.getElementById('stepwise-confirm');
            var confirmMessageEl = document.getElementById('stepwise-confirm-message');
            var storeUrl = @json(route('stepwise.follow-ups.store'));
            var historyUrl = @json(route('stepwise.follow-ups.index'));
            var confirmSent = @json($confirmSent);
            var confirmUrl = @json(route('stepwise.follow-ups.confirm', ['id' => '__ID__']));
            var csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
@php($stepwiseJsLabels = ['by' => __('stepwise::stepwise.history.by'), 'about' => __('stepwise::stepwise.history.about'), 'empty' => __('stepwise::stepwise.history.empty'), 'loading' => __('stepwise::stepwise.history.loading'), 'recent' => __('stepwise::stepwise.modal.recent_warning'), 'automatic' => __('stepwise::stepwise.history.automatic'), 'status' => ['sent' => __('stepwise::stepwise.history.status.sent'), 'opened' => __('stepwise::stepwise.history.status.opened'), 'not_sent' => __('stepwise::stepwise.history.status.not_sent'), 'queued' => __('stepwise::stepwise.history.status.queued'), 'failed' => __('stepwise::stepwise.history.status.failed'), 'simulated' => __('stepwise::stepwise.history.status.simulated'), 'cancelled' => __('stepwise::stepwise.history.status.cancelled')]])
            var labels = @json($stepwiseJsLabels);

            function fillSelect(selectedId) {
                selectEl.textContent = '';
                var placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = @json(__('stepwise::stepwise.modal.choose'));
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

            document.querySelectorAll('[data-stepwise-wa]').forEach(function (button) {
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

            document.getElementById('stepwise-modal-cancel').addEventListener('click', function () {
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

            document.getElementById('stepwise-modal-send').addEventListener('click', function () {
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

            document.getElementById('stepwise-confirm-yes').addEventListener('click', function () { settle('sent'); });
            document.getElementById('stepwise-confirm-no').addEventListener('click', function () { settle('not_sent'); });

            var historyOverlay = document.getElementById('stepwise-history-modal');
            var historyTitle = document.getElementById('stepwise-history-title');
            var historyBody = document.getElementById('stepwise-history-body');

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

            document.querySelectorAll('[data-stepwise-history]').forEach(function (button) {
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

            document.getElementById('stepwise-history-close').addEventListener('click', function () {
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
