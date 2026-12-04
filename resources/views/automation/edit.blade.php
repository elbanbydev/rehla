@extends('stepwise::layout')

@section('title', __('stepwise::stepwise.automation.edit'))

@section('content')
    <h1>{{ __('stepwise::stepwise.automation.edit') }}</h1>
    <form method="post" action="{{ route('stepwise.automation.update', $rule->id) }}">
        @method('PUT')
        @csrf
        @include('stepwise::automation._form')
        <button type="submit" class="btn">{{ __('stepwise::stepwise.templates.save') }}</button>
    </form>
@endsection
