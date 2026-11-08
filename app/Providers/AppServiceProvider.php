<?php

namespace App\Providers;

use App\Enums\ClaimStatus;
use App\Enums\DealStatus;
use App\Enums\Permission;
use App\Http\Controllers\ImpersonationController;
use App\Models\Deal;
use App\Models\ExpenseClaim;
use App\Models\InstallAssignment;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Model::preventLazyLoading(! $this->app->isProduction());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()->uncompromised()
            : Password::min(10)->letters()->mixedCase()->numbers());

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Sign in, sign out and failed attempts go into the activity report. "Sign in as" writes its own lines.
        Event::listen(Login::class, function (Login $event) {
            if (! request()->routeIs('users.impersonate', 'impersonate.stop')) {
                Activity::log('auth.login', 'Signed in', $event->user, label: $event->user->name, actor: $event->user);
            }
        });
        Event::listen(Logout::class, function (Logout $event) {
            if ($event->user) {
                Activity::log('auth.logout', 'Signed out', $event->user, label: $event->user->name, actor: $event->user);
            }
        });
        Event::listen(Failed::class, function (Failed $event) {
            $email = Str::limit((string) ($event->credentials['email'] ?? ''), 120);
            Activity::log('auth.failed', 'Failed sign in attempt for '.$email, label: $email, actor: null);
        });

        // Hides what a view-only account cannot do; EnsureViewOnly is what actually stops it.
        Gate::before(fn (User $user, string $ability) => $user->isViewOnly()
            && in_array($ability, ['create', 'update', 'delete', 'changeStatus', 'followUp', 'recordPayment', 'respondToAssignment', 'review'], true) ? false : null);

        // Changes per person per minute: generous for real work, a wall for scripts. Reading pages is not limited.
        RateLimiter::for('writes', fn (Request $request) => $request->isMethodSafe()
            ? Limit::none()
            : Limit::perMinute(90)->by('writes:'.($request->user()?->id ?? $request->ip())));

        // One gate per permission: can('team'), can:settings and so on. 'manage' is the office pages.
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }
        Gate::define('manage', fn (User $user) => $user->hasPermission(Permission::OfficePages));
        // Payments, reports and the sales team: the office, or whoever runs the sales staff.
        Gate::define('sales-pages', fn (User $user) => $user->hasPermission(Permission::OfficePages) || $user->hasPermission(Permission::SalesTeam));
        Gate::define('superadmin', fn (User $user) => $user->is_superadmin);
        // The Team pages: everyone with Team, or the sales staff part of them with Sales staff.
        Gate::define('people', fn (User $user) => $user->hasPermission(Permission::Team) || $user->hasPermission(Permission::SalesTeam));
        Gate::define('manage-person', fn (User $user, User $person) => $user->manages($person));
        // View the CRM as an active colleague who cannot manage the team, never from inside another session.
        Gate::define('impersonate', fn (User $user, User $target) => $user->hasPermission(Permission::Impersonate)
            && ! session()->has(ImpersonationController::SESSION_KEY)
            && ! $target->is_superadmin
            && ! $target->hasPermission(Permission::Team)
            && $user->covers($target)
            && $target->is_active
            && $target->removed_at === null
            && ! $user->is($target));

        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            $impersonatorId = session(ImpersonationController::SESSION_KEY);
            $view->with('impersonator', $impersonatorId ? User::find($impersonatorId, ['id', 'name']) : null);
            $view->with('navBadges', $user ? [
                // Only today's installs: planned for today, or under way.
                'installations' => Deal::visibleTo($user)
                    ->where(fn ($q) => $q->where('status', DealStatus::InProgress)
                        ->orWhere(fn ($q) => $q->whereIn('status', [DealStatus::Scheduled, DealStatus::Pending])->whereDate('install_date', today())))
                    ->count(),
                'my-work' => $user->isEngineer()
                    ? InstallAssignment::pending()->where('engineer_id', $user->id)->whereHas('deal', fn ($q) => $q->open())->count()
                    : 0,
                'expenses' => $user->runsInstalls()
                    ? ExpenseClaim::where('status', ClaimStatus::Submitted)->where('user_id', '!=', $user->id)->count()
                    : 0,
            ] : []);
            $view->with('unreadNotices', $user ? $user->unreadNotifications()->count() : 0);
        });
    }
}
