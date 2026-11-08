<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Lets an administrator use the CRM as a staff member sees it, then come back
 * without signing in again. The administrator's id stays in the session.
 */
class ImpersonationController extends Controller
{
    public const SESSION_KEY = 'impersonator_id';

    public function start(Request $request, User $user)
    {
        Gate::authorize('impersonate', $user);

        $admin = $request->user();
        Log::notice('Impersonation started', ['admin' => $admin->id, 'as' => $user->id, 'ip' => $request->ip()]);
        Activity::log('impersonate.start', 'Started viewing the CRM as '.$user->name, $user, label: $user->name, actor: $admin);

        // Login first: it rotates the session id; the marker then goes into the new session.
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $admin->id);

        return $this->done('You are now viewing the CRM as '.$user->name.'.', route('dashboard'));
    }

    public function stop(Request $request)
    {
        $adminId = $request->session()->pull(self::SESSION_KEY);
        $admin = $adminId ? User::find($adminId) : null;
        abort_unless($admin?->hasPermission(Permission::Impersonate) && $admin->is_active, 403);

        Log::notice('Impersonation stopped', ['admin' => $admin->id, 'was' => $request->user()?->id, 'ip' => $request->ip()]);
        Activity::log('impersonate.stop', 'Stopped viewing as '.$request->user()?->name, $request->user(), label: $request->user()?->name, actor: $admin);

        Auth::login($admin);
        $request->session()->regenerate();

        return $this->done('Back to your own account.', route('users.index'));
    }
}
