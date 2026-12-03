@extends('rihla::layout')

@section('title', __('rihla::rihla.templates.create'))

@section('content')
    <h1>{{ __('rihla::rihla.templates.create') }}</h1>
    <form method="post" action="{{ route('rihla.templates.store') }}">
        @csrf
        @include('rihla::templates._form')
        <button type="submit" class="btn">{{ __('rihla::rihla.templates.save') }}</button>
    </form>
@endsection
