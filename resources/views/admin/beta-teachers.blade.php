@extends('layouts.app')

@section('content')
    <admin-beta-teachers :auth='@json($directoryAuth)'></admin-beta-teachers>
@endsection
