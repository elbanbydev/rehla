@extends('stepwise::layout')

@section('title', __('stepwise::stepwise.automation.create'))

@section('content')
    <h1>{{ __('stepwise::stepwise.automation.create') }}</h1>
    <form method="post" action="{{ route('stepwise.automation.store') }}">
        @csrf
        @include('stepwise::automation._form')
        <button type="submit" class="btn">{{ __('stepwise::stepwise.templates.save') }}</button>
    </form>
@endsection
