@extends('rehla::layout')

@section('title', __('rehla::rehla.templates.create'))

@section('content')
    <h1>{{ __('rehla::rehla.templates.create') }}</h1>
    <form method="post" action="{{ route('rehla.templates.store') }}">
        @csrf
        @include('rehla::templates._form')
        <button type="submit" class="btn">{{ __('rehla::rehla.templates.save') }}</button>
    </form>
@endsection
