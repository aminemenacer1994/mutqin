@extends('layouts.app')

@section('content')
    @if(app(\App\Services\TeacherBeta\TeacherActivity::class)->eligible(request()))
        <span hidden data-teacher-activity-page></span>
    @endif
    <beta-teacher-onboarding :initial='@json($onboarding)'></beta-teacher-onboarding>
@endsection
