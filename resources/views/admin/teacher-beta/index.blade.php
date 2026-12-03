@extends('layouts.app')

@section('content')
    <admin-teacher-beta :auth='@json($betaAuth)'></admin-teacher-beta>
@endsection