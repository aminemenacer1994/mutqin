@php
    $arabic = $arabic ?? __('ui.auth_login_arabic');
@endphp
@if (\App\Support\TeacherBeta::enforced())
    <p class="auth-beta-badge" style="margin: 0 0 1.35rem;">{{ __('ui.teacher_beta_badge') }}</p>
@endif
<p class="auth-greeting__arabic" lang="ar" dir="rtl" @if (\App\Support\TeacherBeta::enforced()) style="margin-top: 0.35rem;" @endif>{{ $arabic }}</p>
<h1 class="auth-heading">{{ $heading }}</h1>
<p class="auth-lede">{{ $lede }}</p>
@if (\App\Support\TeacherBeta::enforced())
    <p class="auth-beta-notice" role="note">{{ __('ui.teacher_beta_login_notice') }}</p>
@endif