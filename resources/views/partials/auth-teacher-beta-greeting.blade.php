@php
    $arabic = $arabic ?? __('ui.auth_login_arabic');
@endphp
@if (\App\Support\TeacherBeta::enforced())
    <p class="auth-beta-badge">{{ __('ui.teacher_beta_badge') }}</p>
@endif
<p class="auth-greeting__arabic" lang="ar" dir="rtl">{{ $arabic }}</p>
<h1 class="auth-heading">{{ $heading }}</h1>
<p class="auth-lede">{{ $lede }}</p>
@if (\App\Support\TeacherBeta::enforced())
    <p class="auth-beta-notice" role="note">{{ __('ui.teacher_beta_login_notice') }}</p>
@endif