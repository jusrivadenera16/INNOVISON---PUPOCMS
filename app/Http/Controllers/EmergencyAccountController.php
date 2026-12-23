<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\EmergencyAccount;
use App\Models\EmergencyPasswordChangeRequest;
use App\Models\User;
use App\Services\EmergencyAccountOtpService;
use App\Services\EmergencyTwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class EmergencyAccountController extends Controller
{
    public function index(Request $request, EmergencyTwoFactorService $twoFactor): View
    {
        $developer = $this->developer();
        abort_unless(Schema::hasTable('emergency_accounts') && Schema::hasTable('emergency_password_change_requests'), 503, 'Run database migrations to manage emergency accounts.');
        $verifiedAdd = $request->session()->get('emergency_add_verified');
        $verifiedAddEmail = is_array($verifiedAdd)
            && ($verifiedAdd['developer_id'] ?? null) === (int) $developer->getKey()
            && ($verifiedAdd['expires_at'] ?? 0) > now()->timestamp
                ? (string) ($verifiedAdd['email'] ?? '') : '';

        $primaryEmail = strtolower(trim((string) config('services.emergency.email', '')));
        $accounts = EmergencyAccount::query()->latest()->get();
        $accountNames = User::query()
            ->whereIn('email', $accounts->pluck('email')->push($primaryEmail)->filter()->all())
            ->get(['email', 'name', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $user) => [
                strtolower($user->email) => trim($user->name ?: ($user->first_name . ' ' . $user->last_name)),
            ]);

        return view('admin.emergency-accounts', [
            'primaryEmail' => $primaryEmail,
            'primaryRole' => (string) config('services.emergency.role', 'admin'),
            'accountNames' => $accountNames,
            'primaryAuthenticator' => $primaryEmail !== '' ? $twoFactor->authenticatorDetails($primaryEmail) : null,
            'accountAuthenticators' => $accounts->mapWithKeys(fn (EmergencyAccount $account) => [
                $account->getKey() => $twoFactor->authenticatorDetails($account->email),
            ]),
            'verifiedAddEmail' => $verifiedAddEmail,
            'accounts' => $accounts,
            'candidates' => User::query()
                ->whereIn('user_role', [User::ROLE_SUPERADMIN, 'super_admin'])
                ->where('status', 'active')
                ->where('email', '!=', $primaryEmail)
                ->whereNotIn('email', EmergencyAccount::query()->select('email'))
                ->orderBy('name')
                ->get(['id', 'name', 'first_name', 'last_name', 'email']),
            'requests' => EmergencyPasswordChangeRequest::query()
                ->with('account')
                ->where('status', 'pending')
                ->latest()
                ->get(),
        ]);
    }

    public function updateAuthenticatorName(Request $request, EmergencyTwoFactorService $twoFactor): RedirectResponse
    {
        $developer = $this->developer();
        $validated = $request->validate([
            'target' => ['required', 'string', 'regex:/^(primary|[1-9][0-9]*)$/'],
            'authenticator_name' => ['required', 'string', 'max:60'],
        ]);

        $target = $validated['target'];
        $account = $target === 'primary' ? null : EmergencyAccount::query()->findOrFail((int) $target);
        $email = $account?->email ?? strtolower(trim((string) config('services.emergency.email', '')));
        abort_if($email === '' || !$twoFactor->hasAuthenticator($email), 404);

        $twoFactor->nameAuthenticator($email, $validated['authenticator_name']);
        ActivityLog::create([
            'user_id' => $developer->getKey(),
            'user_name' => $developer->name ?: $developer->email,
            'user_role' => $developer->user_role,
            'action' => 'Named emergency authenticator',
            'module' => 'Emergency Accounts',
            'description' => 'Updated authenticator display name for ' . $email . '.',
            'subject_type' => $account ? EmergencyAccount::class : User::class,
            'subject_id' => $account?->getKey() ?? $developer->getKey(),
            'status_code' => 200,
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Authenticator name saved.')
            ->with('ea_modal', $target === 'primary' ? 'primaryModal' : 'manageAccount' . $target);
    }

    public function sendOtp(Request $request, EmergencyAccountOtpService $otp): RedirectResponse
    {
        $developer = $this->developer();
        $validated = $request->validate([
            'action' => ['required', 'in:add'],
            'target' => ['required', 'string', 'max:255'],
        ]);
        $target = strtolower(trim($validated['target']));

        validator(['email' => $target], ['email' => ['required', 'email', 'max:255']])->validate();
        abort_if($target === strtolower(trim((string) config('services.emergency.email', ''))), 422, 'The primary emergency email is already configured.');
        abort_if(EmergencyAccount::query()->where('email', $target)->exists(), 422, 'This emergency account already exists.');
        abort_unless(User::query()->where('email', $target)->whereIn('user_role', [User::ROLE_SUPERADMIN, 'super_admin'])->where('status', 'active')->exists(), 422, 'Select an active Super Admin from Account Access.');
        if ($request->hasSession()) {
            $request->session()->forget('emergency_add_verified');
        }

        if (!$otp->send((int) $developer->getKey(), 'add', $target, $target)) {
            $response = back()->withErrors(['otp' => 'Wait 45 seconds before requesting another code.'])
                ->with('ea_modal', 'addAccountModal');

            return $response->with('ea_add_stage', 'otp')->withInput(['target' => $target]);
        }

        return back()->with('success', 'Verification code sent to ' . $this->maskEmail($target) . '.')
            ->with('ea_modal', 'addAccountModal')
            ->with('ea_add_stage', 'otp')
            ->withInput(['target' => $target]);
    }

    public function verifyAddOtp(Request $request, EmergencyAccountOtpService $otp): RedirectResponse
    {
        $developer = $this->developer();
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'otp' => ['required', 'digits:6'],
        ]);
        $email = strtolower(trim($validated['email']));
        abort_unless(User::query()->where('email', $email)->whereIn('user_role', [User::ROLE_SUPERADMIN, 'super_admin'])->where('status', 'active')->exists(), 422, 'Select an active Super Admin from Account Access.');
        if (!$otp->verify((int) $developer->getKey(), 'add', $email, $validated['otp'])) {
            return back()->withErrors(['otp' => 'The code is invalid or expired.'])
                ->with('ea_add_stage', 'otp')->with('ea_modal', 'addAccountModal')->withInput(['target' => $email]);
        }

        $request->session()->put('emergency_add_verified', [
            'developer_id' => (int) $developer->getKey(),
            'email' => $email,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);

        return back()->with('success', 'Email verified. Set a temporary emergency password to finish adding this account.')
            ->with('ea_add_stage', 'password')->with('ea_modal', 'addAccountModal')->withInput(['target' => $email]);
    }

    public function store(Request $request): RedirectResponse
    {
        $developer = $this->developer();
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'max:255', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        $email = strtolower(trim($validated['email']));
        abort_if($email === strtolower(trim((string) config('services.emergency.email', ''))), 422, 'The primary emergency email is already configured.');
        abort_if(EmergencyAccount::query()->where('email', $email)->exists(), 422, 'This emergency account already exists.');
        abort_unless(User::query()->where('email', $email)->whereIn('user_role', [User::ROLE_SUPERADMIN, 'super_admin'])->where('status', 'active')->exists(), 422, 'Select an active Super Admin from Account Access.');
        $verifiedAdd = $request->session()->get('emergency_add_verified');
        if (!is_array($verifiedAdd) || ($verifiedAdd['developer_id'] ?? null) !== (int) $developer->getKey()
            || ($verifiedAdd['expires_at'] ?? 0) <= now()->timestamp
            || !hash_equals((string) ($verifiedAdd['email'] ?? ''), $email)) {
            return back()->withErrors(['otp' => 'Verify the selected email before setting an emergency password.'])
                ->withInput(['target' => $email])->with('ea_modal', 'addAccountModal');
        }

        $account = EmergencyAccount::create([
            'email' => $email,
            'password_hash' => Hash::make($validated['password']),
            'must_change_password' => true,
            'role' => User::ROLE_SUPERADMIN,
            'email_verified_at' => now(),
            'created_by' => $developer->getKey(),
        ]);
        $this->audit($developer, 'Emergency Account Added', $account);
        $request->session()->forget('emergency_add_verified');

        return redirect()->route('admin.emergency-accounts')->with('success', 'Emergency account added. The owner must replace the temporary password after the first MFA verification.');
    }

    public function destroy(EmergencyAccount $account, EmergencyTwoFactorService $twoFactor): RedirectResponse
    {
        $developer = $this->developer();
        DB::transaction(function () use ($account, $developer, $twoFactor): void {
            $twoFactor->removeAccountSecurity($account->email);
            $this->audit($developer, 'Emergency Account Deleted', $account);
            $account->delete();
        });

        return back()->with('success', 'Emergency access removed. The regular CareSync account remains active.');
    }

    public function requestPasswordChange(): RedirectResponse
    {
        $user = $this->currentUser();
        $account = $this->accountFor($user);
        abort_unless($account, 403);
        if ($account->passwordChangeRequests()->whereIn('status', ['pending', 'approved'])->where(function ($query) {
            $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
        })->exists()) {
            return back()->withErrors(['password_change' => 'A password-change request is already pending or approved.']);
        }

        $account->passwordChangeRequests()->create(['status' => 'pending']);
        $this->audit($user, 'Emergency Password Change Requested', $account);

        return back()->with('success', 'Request submitted. The developer must approve it before you can change your password.');
    }

    public function approve(EmergencyPasswordChangeRequest $changeRequest): RedirectResponse
    {
        $developer = $this->developer();
        abort_unless($changeRequest->status === 'pending', 409);

        $changeRequest->update([
            'status' => 'approved',
            'approved_by' => $developer->getKey(),
            'approved_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        $this->audit($developer, 'Emergency Password Change Approved', $changeRequest->account);
        try {
            Mail::raw('Your CareSync emergency password-change request was approved. Sign in and open Settings > Personal Information within 24 hours to verify your email and set a new password.',
                fn ($message) => $message->to($changeRequest->account->email)->subject('Emergency password change approved'));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return back()->with('success', 'Password-change request approved for 24 hours.');
    }

    public function reject(EmergencyPasswordChangeRequest $changeRequest): RedirectResponse
    {
        $developer = $this->developer();
        abort_unless($changeRequest->status === 'pending', 409);

        $changeRequest->update(['status' => 'rejected']);
        if ($changeRequest->account) {
            $this->audit($developer, 'Emergency Password Change Rejected', $changeRequest->account);
            try {
                Mail::raw('Your CareSync emergency password-change request was declined. Contact the system developer if you still need assistance.',
                    fn ($message) => $message->to($changeRequest->account->email)->subject('Emergency password change declined'));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return back()->with('success', 'Password-change request rejected.');
    }

    public function sendOwnOtp(Request $request, EmergencyAccountOtpService $otp): JsonResponse|RedirectResponse
    {
        $user = $this->currentUser();
        $account = $this->accountFor($user);
        abort_unless($account, 403);
        $changeRequest = $this->approvedRequest($account);
        abort_unless($changeRequest, 403);
        $request->session()->forget('managed_emergency_password_verified');
        if (!$otp->send((int) $user->getKey(), 'owner_change', (string) $changeRequest->getKey(), $account->email)) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Please wait before requesting another code.',
                    'retry_after' => $otp->cooldownRemaining((int) $user->getKey(), 'owner_change', (string) $changeRequest->getKey())], 429);
            }
            return back()->withErrors(['otp' => 'Wait 45 seconds before requesting another code.'])
                ->with('managed_password_modal', true);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Code sent to your emergency email.',
                'retry_after' => $otp->cooldownRemaining((int) $user->getKey(), 'owner_change', (string) $changeRequest->getKey())]);
        }
        return back()->with('success', 'Verification code sent to your emergency email.')
            ->with('managed_password_modal', true);
    }

    public function verifyOwnPasswordCode(Request $request, EmergencyAccountOtpService $otp, EmergencyTwoFactorService $twoFactor): JsonResponse
    {
        $user = $this->currentUser();
        $account = $this->accountFor($user);
        abort_unless($account, 403);
        $changeRequest = $this->approvedRequest($account);
        abort_unless($changeRequest, 403);
        $validated = $request->validate([
            'method' => ['required', 'in:email,totp'],
            'code' => ['required', 'digits:6'],
        ]);
        $valid = $validated['method'] === 'email'
            ? $otp->verify((int) $user->getKey(), 'owner_change', (string) $changeRequest->getKey(), $validated['code'])
            : $twoFactor->hasAuthenticator($account->email)
                && $twoFactor->verifyAuthenticator($account->email, $validated['code']);
        if (!$valid) {
            return response()->json(['success' => false, 'message' => 'The code is invalid, expired, or already used.'], 422);
        }

        $request->session()->put('managed_emergency_password_verified', [
            'user_id' => (int) $user->getKey(),
            'request_id' => (int) $changeRequest->getKey(),
            'email' => $account->email,
            'expires_at' => min(now()->addMinutes(5)->timestamp, $changeRequest->expires_at->timestamp),
        ]);

        return response()->json(['success' => true]);
    }

    public function cancelOwnPasswordChange(Request $request): JsonResponse
    {
        $request->session()->forget('managed_emergency_password_verified');

        return response()->json(['success' => true]);
    }

    public function updateOwnPassword(Request $request): RedirectResponse
    {
        $user = $this->currentUser();
        $account = $this->accountFor($user);
        abort_unless($account, 403);
        $changeRequest = $this->approvedRequest($account);
        abort_unless($changeRequest, 403);
        $verification = $request->session()->get('managed_emergency_password_verified');
        if (!is_array($verification)
            || (int) ($verification['user_id'] ?? 0) !== (int) $user->getKey()
            || (int) ($verification['request_id'] ?? 0) !== (int) $changeRequest->getKey()
            || !hash_equals($account->email, (string) ($verification['email'] ?? ''))
            || (int) ($verification['expires_at'] ?? 0) <= now()->timestamp) {
            $request->session()->forget('managed_emergency_password_verified');
            return back()->withErrors(['verification' => 'Verify your email or authenticator before changing the password.'])
                ->with('managed_password_modal', true);
        }
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', 'max:255', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if (!Hash::check($validated['current_password'], $account->password_hash)) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.'])
                ->with('managed_password_modal', true);
        }
        $account->update(['password_hash' => Hash::make($validated['password'])]);
        if ($request->session()->get('emergency_login_source') === 'database') {
            $request->session()->put('emergency_login_credential_fingerprint', hash('sha256', $account->password_hash));
        }
        $changeRequest->update(['status' => 'completed', 'completed_at' => now()]);
        $request->session()->forget('managed_emergency_password_verified');
        $this->audit($user, 'Emergency Password Changed', $account);
        $this->notifyPasswordChanged($account->email);

        return back()->with('success', 'Your emergency password has been changed.');
    }

    private function developer(): User
    {
        $user = $this->currentUser();
        $developerEmail = strtolower(trim((string) config('app.system_developer_email', '')));
        abort_unless($developerEmail !== '' && User::normalizeRole($user->user_role) === User::ROLE_SUPERADMIN
            && hash_equals($developerEmail, strtolower(trim((string) $user->email))), 403);

        return $user;
    }

    private function currentUser(): User
    {
        $user = Auth::guard('admin')->user() ?? Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function accountFor(User $user): ?EmergencyAccount
    {
        if (!Schema::hasTable('emergency_accounts')) {
            return null;
        }

        return EmergencyAccount::query()->where('email', strtolower(trim((string) $user->email)))->first();
    }

    private function approvedRequest(EmergencyAccount $account): ?EmergencyPasswordChangeRequest
    {
        return $account->passwordChangeRequests()->where('status', 'approved')->where('expires_at', '>', now())->latest()->first();
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return substr($local, 0, 1) . '***@' . $domain;
    }

    private function notifyPasswordChanged(string $email): void
    {
        try {
            Mail::raw('The password for your CareSync emergency account was changed. If you did not expect this, contact the system developer immediately.',
                fn ($message) => $message->to($email)->subject('Emergency account password changed'));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function audit(User $actor, string $action, EmergencyAccount $account): void
    {
        ActivityLog::create([
            'user_id' => $actor->getKey(),
            'user_name' => $actor->name ?: $actor->email,
            'user_role' => $actor->user_role,
            'action' => $action,
            'module' => 'Emergency Accounts',
            'description' => $action . ' for ' . $account->email . '.',
            'subject_type' => EmergencyAccount::class,
            'subject_id' => $account->getKey(),
            'status_code' => 200,
            'ip_address' => request()->ip(),
        ]);
    }
}
