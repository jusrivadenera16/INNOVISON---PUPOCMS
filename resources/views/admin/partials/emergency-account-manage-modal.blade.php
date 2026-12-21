@php
    $configuredCount = $authenticator ? 1 : 0;
@endphp
<div class="ea-modal" id="{{ $modalId }}" aria-hidden="true">
    <section class="ea-dialog ea-dialog--manage" role="dialog" aria-modal="true" aria-labelledby="{{ $modalTitleId }}">
        <header class="ea-dialog-head">
            <div><h2 id="{{ $modalTitleId }}">Emergency Account Management</h2><p>Manage the account's emergency sign-in and security settings.</p></div>
            <button class="ea-close ea-sweep" type="button" data-ea-close aria-label="Close">×</button>
        </header>
        <div class="ea-dialog-body ea-manage-body">
            <div class="ea-manage-profile">
                <span class="ea-manage-avatar" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="7" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8H4Z"/></svg></span>
                <div><h3>{{ $accountTitle }}</h3><p>{{ $email }}</p><small>{{ $accountSubtitle }}</small></div>
                <span class="ea-badge">{{ $statusText }}</span>
            </div>

            <div class="ea-manage-section">
                <h3><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2 4 5v6c0 5 3.4 8.6 8 11 4.6-2.4 8-6 8-11V5l-8-3Z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg> Authenticators <span class="ea-manage-count">{{ $configuredCount }} Configured</span></h3>
                @if($authenticator)
                    <div class="ea-security-grid">
                        <div class="ea-security-card">
                            <span class="ea-security-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="8" cy="15" r="4"/><path d="m11 12 9-9 2 2-3 3 1.5 1.5-2 2L17 10l-3 3"/></svg></span>
                            <strong>{{ $authenticator['name'] ?: 'Name not recorded' }}</strong>
                            <small>Added {{ $authenticator['added_at']?->format('M d, Y') ?? 'date unavailable' }}</small>
                            <span class="ea-badge">Active</span>
                            @if(!$authenticator['name'])
                                <button class="ea-auth-name-link" type="button" data-ea-open="{{ $modalId }}AuthenticatorName">Set name</button>
                            @endif
                        </div>
                    </div>
                @else
                    <p class="ea-auth-empty">No authenticator has been set up for this account.</p>
                @endif
            </div>

            @if($removeModalId)
            <div class="ea-manage-section">
                <h3><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg> Account Actions</h3>
                    <button class="ea-manage-action ea-sweep" type="button" data-ea-open="{{ $removeModalId }}">
                        <span class="ea-manage-action-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M9 7V4h6v3m-9 0 1 14h10l1-14M10 11v6m4-6v6"/></svg></span>
                        <span class="ea-manage-action-copy"><strong>Remove Emergency Access</strong><small>Revoke this account's emergency sign-in only.</small></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                    </button>
            </div>
            @endif

            <p class="ea-manage-note"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 11v6m0-10h.01"/></svg><span>{{ $primary ? 'This environment-configured account cannot be deleted here. Its authenticator display name can be updated.' : 'These actions do not change the regular CareSync password or user account.' }}</span></p>
        </div>
    </section>
</div>
@if($authenticator && !$authenticator['name'])
    <div class="ea-modal" id="{{ $modalId }}AuthenticatorName" aria-hidden="true">
        <section class="ea-dialog ea-dialog--small" role="dialog" aria-modal="true" aria-labelledby="{{ $modalId }}AuthenticatorNameTitle">
            <header class="ea-dialog-head"><div><h2 id="{{ $modalId }}AuthenticatorNameTitle">Authenticator Name</h2><p>{{ $email }}</p></div><button class="ea-close ea-sweep" type="button" data-ea-close aria-label="Close">×</button></header>
            <form method="POST" action="{{ route('admin.emergency-accounts.authenticator-name') }}" class="ea-dialog-body">
                @csrf @method('PUT')
                <input type="hidden" name="target" value="{{ $authenticatorTarget }}">
                <p class="ea-note">Enter the name shown in the authenticator app. This changes only the display name.</p>
                <div class="ea-field"><label for="{{ $modalId }}AuthenticatorInput">Authenticator name</label><input id="{{ $modalId }}AuthenticatorInput" name="authenticator_name" type="text" maxlength="60" value="{{ $authenticator['name'] }}" placeholder="e.g., Google Authenticator" required></div>
                <button class="ea-btn ea-sweep" type="submit">Save Name</button>
            </form>
        </section>
    </div>
@endif
