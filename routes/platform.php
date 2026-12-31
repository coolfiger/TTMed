<?php

use App\Livewire\Platform\Auth\Login as PlatformLogin;
use App\Livewire\Platform\Auth\ForgotPassword as PlatformForgotPassword;
use App\Livewire\Platform\Auth\ResetPassword as PlatformResetPassword;
use App\Livewire\Platform\Dashboard\PlatformDashboard;
use App\Livewire\Platform\Tenants\TenantForm;
use App\Livewire\Platform\Tenants\TenantList;
use App\Livewire\Platform\Tenants\TenantShow;
use App\Livewire\Platform\Tenants\TenantUserForm;
use App\Livewire\Platform\Plans\PlanList;
use App\Livewire\Platform\Plans\PlanForm;
use App\Livewire\Platform\Users\PlatformUserList;
use App\Livewire\Platform\Users\PlatformUserForm;
use App\Livewire\Platform\Users\MedicalCentreUserList;
use Illuminate\Support\Facades\Route;

// All platform routes are scoped to the platform subdomain so they
// do not collide with tenant routes on other subdomains.
$platformDomain = config('tenancy.platform_subdomain', 'platform') . '.' . config('tenancy.domain', 'ttmed.app');

Route::domain($platformDomain)->group(function () {

Route::get('/', fn () => redirect()->route('platform.login'));

// Website free-trial and demo forms (public; see SignupController)
Route::get('/signup/config', [\App\Http\Controllers\Platform\SignupController::class, 'config'])->middleware('throttle:60,1')->name('signup.config');
Route::post('/signup', [\App\Http\Controllers\Platform\SignupController::class, 'store'])->middleware('throttle:signups')->name('signup.store');

Route::prefix('platform')->name('platform.')->group(function () {

    // Guest routes
    Route::middleware(['guest:platform', 'throttle:10,1'])->group(function () {
        Route::get('/login',           PlatformLogin::class)->name('login');
        Route::get('/forgot-password', PlatformForgotPassword::class)->name('password.request');
        Route::get('/reset-password',  PlatformResetPassword::class)->name('password.reset');
    });

    // Authenticated platform admin routes
    Route::middleware('auth:platform')->group(function () {
        Route::get('/dashboard', PlatformDashboard::class)->name('dashboard');
        Route::get('/logout', function () {
            auth()->guard('platform')->logout();
            session()->invalidate();
            session()->regenerateToken();
            return redirect()->route('platform.login');
        })->name('logout');

        // Tenants
        Route::get('/tenants',               TenantList::class)->name('tenants.index');
        Route::get('/tenants/create',        TenantForm::class)->name('tenants.create');
        Route::get('/tenants/{uuid}',        TenantShow::class)->name('tenants.show');
        Route::get('/tenants/{uuid}/edit',   TenantForm::class)->name('tenants.edit');

        // Tenant user management (platform admin managing users within a medical centre)
        Route::get('/tenants/{tenantUuid}/users/create',       TenantUserForm::class)->name('tenants.users.create');
        Route::get('/tenants/{tenantUuid}/users/{userId}/edit', TenantUserForm::class)->name('tenants.users.edit');

        // Subscription plans
        Route::get('/plans',              PlanList::class)->name('plans.index');
        Route::get('/plans/create',       PlanForm::class)->name('plans.create');
        Route::get('/plans/{uuid}/edit',  PlanForm::class)->name('plans.edit');

        // Platform users (platform admins)
        Route::get('/users',              PlatformUserList::class)->name('users.index');
        Route::get('/users/create',       PlatformUserForm::class)->name('users.create');
        Route::get('/users/{id}/edit',    PlatformUserForm::class)->name('users.edit');

        // Medical centre users (staff across all tenants)
        Route::get('/centre-users',       MedicalCentreUserList::class)->name('centre-users.index');

        // Website sign-ups (free trials and demo requests)
        Route::get('/signups',            \App\Livewire\Platform\Signups\SignupList::class)->name('signups.index');
        Route::get('/signups/{uuid}',     \App\Livewire\Platform\Signups\SignupShow::class)->name('signups.show');

        // Insurance claim form library (shared with every centre)
        Route::get('/claim-forms',                         \App\Livewire\Platform\ClaimForms\ClaimFormList::class)->name('claim-forms.index');
        Route::get('/claim-forms/{id}',                    \App\Livewire\Platform\ClaimForms\ClaimFormShow::class)->name('claim-forms.show')->whereNumber('id');
        Route::post('/claim-forms/{form}/versions',        [\App\Http\Controllers\Platform\ClaimFormFileController::class, 'upload'])->name('claim-forms.upload')->whereNumber('form');
        Route::get('/claim-forms/versions/{id}/boxes',     \App\Livewire\Platform\ClaimForms\ClaimFormMapper::class)->name('claim-forms.map')->whereNumber('id');
        Route::get('/claim-forms/versions/{revision}/file/{which?}', [\App\Http\Controllers\Platform\ClaimFormFileController::class, 'file'])->name('claim-forms.file')->whereNumber('revision')->whereIn('which', ['original', 'fill']);
        Route::get('/claim-forms/versions/{revision}/test-print', [\App\Http\Controllers\Platform\ClaimFormFileController::class, 'testPrint'])->name('claim-forms.test')->whereNumber('revision');

        // Platform settings (super admins)
        Route::get('/settings',           \App\Livewire\Platform\Settings\PlatformSettingsPage::class)->name('settings');

        // My profile
        Route::get('/profile', PlatformUserForm::class)->name('profile');
    });
});

}); // end Route::domain($platformDomain)
