@extends('layouts.app')

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..700&family=Newsreader:opsz,wght@6..72,400..650&display=swap" media="print" onload="this.media='all'">
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..700&family=Newsreader:opsz,wght@6..72,400..650&display=swap">
    </noscript>
    <script>
        window.mutqinLandingPreview = true;
        window.mutqinTeacherBetaPreview = @json(\App\Support\TeacherBeta::enforced(request()));
    </script>
    <style>
        body.m20-page:not(.mutqin-teacher-beta) .app-navbar {
            display: none;
        }
        body.mutqin-teacher-beta.m20-page .m20-header {
            position: relative;
            top: auto;
        }
    </style>
@endpush

@section('content')
    <div>
        <mutqin20-landing>
            @include('partials.seo-ssr-home')
        </mutqin20-landing>
    </div>
@endsection
