@extends('rehla::layout')

@section('title', __('rehla::rehla.templates.edit'))

@section('content')
    <h1>{{ __('rehla::rehla.templates.edit') }}</h1>
    <form method="post" action="{{ route('rehla.templates.update', $template) }}">
        @csrf
        @method('PUT')
        @include('rehla::templates._form')
        <button type="submit" class="btn">{{ __('rehla::rehla.templates.save') }}</button>
    </form>
@endsection
