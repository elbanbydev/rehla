@extends('rehla::layout')

@section('title', __('rehla::rehla.automation.create'))

@section('content')
    <h1>{{ __('rehla::rehla.automation.create') }}</h1>
    <form method="post" action="{{ route('rehla.automation.store') }}">
        @csrf
        @include('rehla::automation._form')
        <button type="submit" class="btn">{{ __('rehla::rehla.templates.save') }}</button>
    </form>
@endsection
