@php
    /** @var \App\Models\User $menuUser */
    $menuUser = $menuUser ?? Auth::user();
@endphp
@if ($menuUser->showsAdminNavigation() && (! $teacherBetaEnforced || \App\Support\TeacherBeta::isBetaAdministrator($menuUser)))
    <a class="nav-link {{ request()->routeIs('admin.*') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
        <i class="bi bi-shield-check nav-link-icon" aria-hidden="true"></i>
        <span class="nav-link-copy">
            <strong>{{ __('ui.admin_dashboard') }}</strong>
        </span>
        <i class="bi bi-chevron-right nav-link-chevron" aria-hidden="true"></i>
    </a>
@endif
@if ($menuUser->isTeacher() && ! $onParentWorkspace && ! ($teacherBetaEnforced && request()->routeIs('teacher.dashboard', 'teacher.onboarding')))
    <a class="nav-link {{ request()->routeIs('teacher.dashboard', 'teacher.onboarding') ? 'active' : '' }}" href="{{ route('teacher.dashboard') }}">
        <i class="bi bi-speedometer2 nav-link-icon" aria-hidden="true"></i>
        <span class="nav-link-copy">
            <strong>{{ $teacherBetaEnforced ? __('ui.teacher_beta_workspace_nav') : __('admin.dashboard') }}</strong>
        </span>
        <i class="bi bi-chevron-right nav-link-chevron" aria-hidden="true"></i>
    </a>
@endif
@if (! $teacherBetaEnforced && \App\Support\ParentFeatures::enabled() && $menuUser->isParent())
    <a class="nav-link {{ request()->routeIs('parent.dashboard') ? 'active' : '' }}" href="{{ route('parent.dashboard') }}">
        <i class="bi bi-people nav-link-icon" aria-hidden="true"></i>
        <span class="nav-link-copy">
            <strong>{{ __('ui.parent_dashboard') }}</strong>
        </span>
        <i class="bi bi-chevron-right nav-link-chevron" aria-hidden="true"></i>
    </a>
@endif
@unless ($teacherBetaEnforced)
    @if (! $menuUser->isSuperAdmin() && $menuUser->billingSubscriptionTier() !== 'pro')
        <a class="nav-link nav-link--upgrade {{ request()->routeIs('pricing') ? 'active' : '' }}" href="{{ route('pricing') }}">
            <i class="bi bi-stars nav-link-icon" aria-hidden="true"></i>
            <span class="nav-link-copy">
                <strong>{{ __('ui.upgrade_your_plan') }}</strong>
            </span>
            <i class="bi bi-chevron-right nav-link-chevron" aria-hidden="true"></i>
        </a>
    @endif
@endunless
<a class="nav-link {{ request()->routeIs('profile.*') ? 'active' : '' }}" href="{{ route('profile.show') }}">
    <i class="bi bi-person nav-link-icon" aria-hidden="true"></i>
    <span class="nav-link-copy">
        <strong>{{ __('ui.profile') }}</strong>
        <small>{{ $menuUser->isAdmin() ? __('profile.account_settings_desc_admin') : __('profile.account_settings_desc') }}</small>
    </span>
    <i class="bi bi-chevron-right nav-link-chevron" aria-hidden="true"></i>
</a>
<a class="nav-link" href="{{ $profilePhotoMenuUrl }}">
    <i class="bi bi-camera nav-link-icon" aria-hidden="true"></i>
    <span class="nav-link-copy">
        <strong>{{ __('ui.profile_photo') }}</strong>
    </span>
    <i class="bi bi-chevron-right nav-link-chevron" aria-hidden="true"></i>
</a>
@unless ($teacherBetaEnforced)
    <a class="nav-link {{ request()->routeIs('referrals') ? 'active' : '' }}" href="{{ route('referrals') }}">
        <i class="bi bi-gift nav-link-icon" aria-hidden="true"></i>
        <span class="nav-link-copy">
            <strong>{{ __('ui.invite_someone') }}</strong>
        </span>
        <i class="bi bi-chevron-right nav-link-chevron" aria-hidden="true"></i>
    </a>
@endunless
<button type="button" class="nav-link mobile-nav-feedback" data-feedback-trigger="menu">
    <i class="bi bi-chat-left-text nav-link-icon" aria-hidden="true"></i>
    <span class="nav-link-copy">
        <strong>{{ __('ui.send_feedback') }}</strong>
    </span>
</button>
<form method="POST" action="{{ route('logout') }}" class="mobile-nav-logout-form">
    @csrf
    <button type="submit" class="nav-link mobile-nav-logout">
        <i class="bi bi-box-arrow-right nav-link-icon" aria-hidden="true"></i>
        <span class="nav-link-copy">
            <strong data-i18n="logout">{{ __('ui.logout') }}</strong>
        </span>
    </button>
</form>