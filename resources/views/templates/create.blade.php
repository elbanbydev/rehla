@extends('stepwise::layout')

@section('title', __('stepwise::stepwise.templates.create'))

@section('content')
    <h1>{{ __('stepwise::stepwise.templates.create') }}</h1>
    <form method="post" action="{{ route('stepwise.templates.store') }}">
        @csrf
        @include('stepwise::templates._form')
        <button type="submit" class="btn">{{ __('stepwise::stepwise.templates.save') }}</button>
    </form>
@endsection
