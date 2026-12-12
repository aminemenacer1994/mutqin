@extends('layouts.app')

@section('content')
    <beta-teacher-onboarding :initial='@json($onboarding)'></beta-teacher-onboarding>
@endsection
