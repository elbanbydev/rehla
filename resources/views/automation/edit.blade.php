@extends('rehla::layout')

@section('title', __('rehla::rehla.automation.edit'))

@section('content')
    <h1>{{ __('rehla::rehla.automation.edit') }}</h1>
    <form method="post" action="{{ route('rehla.automation.update', $rule->id) }}">
        @method('PUT')
        @csrf
        @include('rehla::automation._form')
        <button type="submit" class="btn">{{ __('rehla::rehla.templates.save') }}</button>
    </form>
@endsection
