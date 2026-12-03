@extends('rihla::layout')

@section('title', __('rihla::rihla.templates.edit'))

@section('content')
    <h1>{{ __('rihla::rihla.templates.edit') }}</h1>
    <form method="post" action="{{ route('rihla.templates.update', $template) }}">
        @csrf
        @method('PUT')
        @include('rihla::templates._form')
        <button type="submit" class="btn">{{ __('rihla::rihla.templates.save') }}</button>
    </form>
@endsection
