@extends('rihla::layout')

@section('title', __('rihla::rihla.templates.title'))

@section('content')
    <div class="filter-bar">
        <a class="btn" href="{{ route('rihla.templates.create') }}">{{ __('rihla::rihla.templates.new') }}</a>
        <span class="hint">{{ __('rihla::rihla.templates.binding_hint') }}</span>
    </div>

    <table>
        <thead>
        <tr>
            <th>{{ __('rihla::rihla.templates.title_field') }}</th>
            <th>{{ __('rihla::rihla.templates.journey') }}</th>
            <th>{{ __('rihla::rihla.templates.step') }}</th>
            <th>{{ __('rihla::rihla.templates.type') }}</th>
            <th>{{ __('rihla::rihla.templates.actions') }}</th>
        </tr>
        </thead>
        <tbody>
        @forelse($templates as $template)
            <tr>
                <td>{{ $template->title }}</td>
                <td>{{ $template->journey ?? '—' }}</td>
                <td>{{ $template->step ?? '—' }}</td>
                <td><span class="badge {{ $template->type->value === 'encourage_continue' ? 'badge-started' : 'badge-todo' }}">{{ $template->type->label() }}</span></td>
                <td>
                    <a class="btn btn-plain" href="{{ route('rihla.templates.edit', $template) }}">{{ __('rihla::rihla.templates.edit') }}</a>
                    <form class="inline" method="post" action="{{ route('rihla.templates.destroy', $template) }}"
                          onsubmit="return confirm('{{ __('rihla::rihla.templates.confirm_delete') }}')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">{{ __('rihla::rihla.templates.delete') }}</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5">{{ __('rihla::rihla.templates.empty') }}</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
