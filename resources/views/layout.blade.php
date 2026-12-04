<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('stepwise::stepwise.panel_title'))</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, "Segoe UI", Tahoma, sans-serif; background: #f6f7f9; color: #1f2937; }
        header { background: #111827; color: #f9fafb; padding: 0.75rem 1.5rem; display: flex; gap: 1rem; align-items: center; }
        header strong { margin-inline-end: 1rem; }
        header a { color: #d1d5db; text-decoration: none; font-size: 0.9rem; }
        header a:hover { color: #fff; }
        main { padding: 1.5rem; max-width: 1400px; margin: 0 auto; }
        table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 0.5rem; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.08); }
        th, td { padding: 0.6rem 0.75rem; text-align: start; border-bottom: 1px solid #e5e7eb; vertical-align: top; font-size: 0.9rem; }
        th { background: #f9fafb; font-weight: 600; white-space: nowrap; }
        .badge { display: inline-block; padding: 0.15rem 0.5rem; border-radius: 999px; font-size: 0.78rem; margin: 0.1rem; }
        .badge-done { background: #dcfce7; color: #166534; }
        .badge-started { background: #fef9c3; color: #854d0e; }
        .badge-todo { background: #f3f4f6; color: #6b7280; }
        .btn { display: inline-block; padding: 0.35rem 0.9rem; border-radius: 0.375rem; border: 1px solid transparent; background: #2563eb; color: #fff; font-size: 0.85rem; cursor: pointer; text-decoration: none; }
        .btn-wa { background: #16a34a; }
        .btn[disabled] { background: #d1d5db; cursor: not-allowed; }
        .btn-danger { background: #dc2626; }
        .btn-plain { background: #fff; color: #374151; border-color: #d1d5db; }
        form.inline { display: inline; }
        .filter-bar { display: flex; gap: 0.5rem; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; }
        .filter-bar input[type="number"] { width: 5rem; padding: 0.35rem 0.5rem; border: 1px solid #d1d5db; border-radius: 0.375rem; }
        .hint { color: #6b7280; font-size: 0.8rem; }
        .tabs { display: flex; gap: 0.5rem; margin-bottom: 1rem; flex-wrap: wrap; }
        .tabs a { padding: 0.3rem 0.8rem; border-radius: 999px; background: #e5e7eb; color: #374151; text-decoration: none; font-size: 0.85rem; }
        .tabs a.active { background: #111827; color: #fff; }
        .field { margin-bottom: 1rem; }
        .field label { display: block; font-weight: 600; font-size: 0.85rem; margin-bottom: 0.25rem; }
        .field input[type="text"], .field textarea, .field select { width: 100%; max-width: 40rem; padding: 0.45rem 0.6rem; border: 1px solid #d1d5db; border-radius: 0.375rem; font: inherit; }
        .errors { background: #fee2e2; color: #991b1b; padding: 0.6rem 0.9rem; border-radius: 0.375rem; margin-bottom: 1rem; font-size: 0.85rem; }
        .modal-overlay { position: fixed; inset: 0; background: rgba(17,24,39,0.5); display: none; align-items: center; justify-content: center; z-index: 50; }
        .modal-overlay.open { display: flex; }
        .modal { background: #fff; border-radius: 0.75rem; padding: 1.25rem 1.5rem; width: 32rem; max-width: 92vw; box-shadow: 0 20px 40px rgba(0,0,0,0.2); }
        .modal h2 { margin-top: 0; font-size: 1.1rem; }
        .modal dl { display: grid; grid-template-columns: auto 1fr; gap: 0.3rem 0.9rem; margin: 0 0 0.9rem; font-size: 0.9rem; }
        .modal dt { font-weight: 600; color: #6b7280; }
        .modal dd { margin: 0; }
        .modal textarea { width: 100%; min-height: 8rem; margin-top: 0.4rem; padding: 0.5rem; border: 1px solid #d1d5db; border-radius: 0.375rem; font: inherit; }
        .modal select { width: 100%; padding: 0.4rem; border: 1px solid #d1d5db; border-radius: 0.375rem; font: inherit; }
        .modal .actions { display: flex; gap: 0.5rem; justify-content: flex-end; margin-top: 1rem; }
        nav.pagination { margin-top: 1rem; }
        .btn-info { padding: 0.1rem 0.45rem; font-size: 0.75rem; border-radius: 999px; }
        .followup-item { border-bottom: 1px solid #e5e7eb; padding: 0.5rem 0; }
        .followup-item:last-child { border-bottom: 0; }
        .followup-meta { color: #6b7280; font-size: 0.78rem; margin-top: 0.15rem; }
        .followup-warning { background: #fef3c7; color: #92400e; border-radius: 6px; padding: 0.5rem 0.7rem; font-size: 0.85rem; margin-bottom: 0.7rem; }
        .followup-message { white-space: pre-wrap; font-size: 0.88rem; }
    </style>
</head>
<body>
<header>
    <strong>{{ __('stepwise::stepwise.panel_title') }}</strong>
    <a href="{{ route('stepwise.dashboard') }}">{{ __('stepwise::stepwise.nav_dashboard') }}</a>
    <a href="{{ route('stepwise.templates.index') }}">{{ __('stepwise::stepwise.nav_templates') }}</a>
    @if(config('stepwise.panel.automation_tab', true))
        <a href="{{ route('stepwise.automation.index') }}">{{ __('stepwise::stepwise.nav_automation') }}</a>
    @endif
</header>
<main>
    @yield('content')
</main>
</body>
</html>
