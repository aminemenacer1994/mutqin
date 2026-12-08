@php
    /** @var \App\Models\User $menuUser */
    $menuUser = $menuUser ?? Auth::user();
@endphp
@if ($menuUser->showsAdminNavigation() && (! $teacherBetaEnforced || \App\Support\TeacherBeta::isBetaAdministrator($menuUser)))
<li>
    <a
        class="dropdown-item"
        href="{{ route('admin.dashboard') }}"
        role="menuitem"
    >
        <i class="bi bi-shield-check" aria-hidden="true"></i>
        <span>{{ __('ui.admin_dashboard') }}</span>
    </a>
</li>
@endif
@if ($menuUser->isTeacher() && ! $onParentWorkspace && ! ($teacherBetaEnforced && request()->routeIs('teacher.dashboard', 'teacher.onboarding')))
<li>
    <a
        class="dropdown-item"
        href="{{ route('teacher.dashboard') }}"
        role="menuitem"
    >
        <i class="bi bi-speedometer2" aria-hidden="true"></i>
        <span>{{ __('admin.dashboard') }}</span>
    </a>
</li>
@endif
@if (! $teacherBetaEnforced && \App\Support\ParentFeatures::enabled() && $menuUser->isParent())
<li>
    <a
        class="dropdown-item"
        href="{{ route('parent.dashboard') }}"
        role="menuitem"
    >
        <i class="bi bi-people" aria-hidden="true"></i>
        <span>{{ __('ui.parent_dashboard') }}</span>
    </a>
</li>
@endif
@unless ($teacherBetaEnforced)
@if (! $menuUser->isSuperAdmin() && $menuUser->billingSubscriptionTier() !== 'pro')
<li>
    <a class="dropdown-item" href="{{ route('pricing') }}" role="menuitem">
        <i class="bi bi-stars" aria-hidden="true"></i>
        <span>{{ __('ui.upgrade_your_plan') }}</span>
    </a>
</li>
@endif
@endunless
<li>
    <a class="dropdown-item" href="{{ route('profile.show') }}#subscription" role="menuitem">
        <i class="bi bi-person" aria-hidden="true"></i> <span>{{ __('ui.profile') }}</span>
    </a>
</li>
<li>
    <a class="dropdown-item" href="{{ $profilePhotoMenuUrl }}" role="menuitem">
        <i class="bi bi-camera" aria-hidden="true"></i>
        <span>{{ __('ui.profile_photo') }}</span>
    </a>
</li>
@unless ($teacherBetaEnforced)
<li>
    <a class="dropdown-item" href="{{ route('referrals') }}" role="menuitem">
        <i class="bi bi-gift" aria-hidden="true"></i> <span>{{ __('ui.invite_someone') }}</span>
    </a>
</li>
@endunless
<li>
    <button
        type="button"
        class="dropdown-item dropdown-item--feedback"
        role="menuitem"
        data-feedback-trigger="menu"
    >
        <i class="bi bi-chat-left-text" aria-hidden="true"></i>
        <span>{{ __('ui.send_feedback') }}</span>
    </button>
</li>
<li>
    <form method="POST" action="{{ route('logout') }}" id="{{ $logoutFormId ?? 'logoutForm' }}">
        @csrf
        <button type="submit" class="dropdown-item" role="menuitem">
            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
            <span data-i18n="logout">{{ __('ui.logout') }}</span>
        </button>
    </form>
</li>