@extends('stepwise::layout')

@section('title', __('stepwise::stepwise.templates.edit'))

@section('content')
    <h1>{{ __('stepwise::stepwise.templates.edit') }}</h1>
    <form method="post" action="{{ route('stepwise.templates.update', $template) }}">
        @csrf
        @method('PUT')
        @include('stepwise::templates._form')
        <button type="submit" class="btn">{{ __('stepwise::stepwise.templates.save') }}</button>
    </form>
@endsection
