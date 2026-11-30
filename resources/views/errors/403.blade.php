@extends('errors.layout')
@section('code', '403')
@section('title', 'Access denied')
@section('message')
{{ $exception->getMessage() ?: 'You do not have permission to open this page.' }}
@endsection
