<?php

namespace App\Http\Controllers;

use App\Enums\DealStatus;
use App\Enums\EngineerType;
use App\Enums\FollowUpKind;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\EngineerHold;
use App\Models\User;
use App\Notifications\InstallNotice;
use App\Support\Activity;
use App\Support\Districts;
use App\Support\Uploader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index()
    {
        return view('users.index', [
            'sellers' => User::pickList('sellers'),
            'users' => User::whereNull('removed_at')
                ->when(! Auth::user()->can('team'), fn ($q) => $q->where('role', Role::Sales))
                ->withCount(['soldDeals', 'installs', 'soldDeals as handover_count' => fn ($q) => $q->where('status', '!=', DealStatus::Cancelled)
                    ->where(fn ($q) => $q->whereIn('status', DealStatus::open())->orWhereColumn('paid_total', '<', 'total'))])->orderByRaw('left_on IS NOT NULL')->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('users.form', ['user' => (new User)->forceFill(['role' => Role::Sales, 'is_active' => true]), 'profile' => false]);
    }

    public function store(Request $request)
    {
        $this->fill(new User, $this->validated($request), $request);

        return $this->done('Team member added.', route('users.index'));
    }

    public function edit(User $user)
    {
        $this->guardRank($user);

        return view('users.form', ['user' => $user, 'profile' => false]);
    }

    public function update(Request $request, User $user)
    {
        $this->guardRank($user);
        $data = $this->validated($request, $user);
        if ($user->id === Auth::id() && ($data['role'] !== $user->role->value || ! $request->boolean('is_active') || $request->input('job_status') === 'left')) {
            return $this->failed('You cannot change your own role or switch off your own account.');
        }
        if ($request->input('job_status') === 'left' && ! $user->left_on && ($open = $user->installs()->open()->count() + $user->assignments()->pending()->count())) {
            return $this->failed("{$user->name} has {$open} open ".str('install')->plural($open).' or offers. Give them to someone else first.');
        }
        $this->fill($user, $data, $request);

        return $this->done('Team member saved.', route('users.index'));
    }

    public function destroy(User $user)
    {
        $this->guardRank($user);
        if ($user->id === Auth::id()) {
            return $this->failed('You cannot delete your own account.');
        }
        // Work still running has to go to someone else first.
        $open = $user->installs()->open()->count() + $user->assignments()->pending()->count();
        if ($open) {
            return $this->failed("{$user->name} has {$open} open ".str('install')->plural($open).' or offers. Give them to someone else first.');
        }

        // Past work on record keeps the row (and the name in history); the person leaves every list and cannot sign in.
        if ($user->soldDeals()->exists() || $user->installs()->exists() || $user->assignments()->exists() || $user->claims()->exists()) {
            EngineerHold::where('engineer_id', $user->id)->whereNull('deal_id')->delete();
            $user->forceFill(['is_active' => false, 'removed_at' => now(), 'permissions' => null, 'remember_token' => null])->save();
            Activity::log('user.removed', "Removed {$user->name} from the team (past work kept)", $user, label: $user->name);

            return $this->done("{$user->name} is removed. Their past work keeps their name.", route('users.index'));
        }
        EngineerHold::where('engineer_id', $user->id)->delete();
        Uploader::delete($user->avatar);
        $user->delete();

        return $this->done('Team member deleted.', route('users.index'));
    }

    /** The superadmin switches anyone's sign in on or off; EnsureActive signs them out on their next click. */
    public function toggleActive(User $user)
    {
        abort_if($user->removed_at !== null, 404);
        if ($user->id === Auth::id()) {
            return $this->failed('You cannot switch off your own account.');
        }
        if ($user->left_on) {
            return $this->failed($user->name.' has left the job. Change that on their profile first.');
        }
        $user->forceFill(['is_active' => ! $user->is_active])->save();
        Activity::log('user.active', ($user->is_active ? 'Switched on' : 'Switched off').' the account of '.$user->name, $user, label: $user->name);

        return response()->json(['value' => $user->is_active]);
    }

    /**
     * Someone left: their open sales and sales with money still owed go to a
     * colleague, who follows them up from now on. Installed and paid sales
     * keep their name for the record.
     */
    /**
     * A salesperson added from the sale form when the requirement names someone new.
     * They get no sign in: an admin can give them a real email and password under Team.
     */
    public function quickSeller(Request $request)
    {
        abort_unless(in_array(Role::Sales, $request->user()->grantableRoles(), true), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('users', 'name')->whereNull('removed_at')],
            'phone' => ['nullable', 'string', 'max:40'],
        ], ['name.unique' => 'Someone on the team already has this name. Pick them from the list.']);

        $name = trim($data['name']);
        $seller = new User([
            'name' => $name,
            'phone' => $data['phone'] ?? null,
            'email' => (Str::slug($name) ?: 'seller').'.'.Str::lower(Str::random(6)).'@staff.local',
            'password' => Str::random(40),
        ]);
        $seller->forceFill(['role' => Role::Sales, 'is_active' => false])->save();

        return response()->json(['id' => $seller->id, 'name' => $seller->name, 'message' => "{$seller->name} added as a salesperson."]);
    }

    public function handover(Request $request, User $user)
    {
        abort_unless(Auth::user()->manages($user) || Auth::user()->is_superadmin, 403);
        $data = $request->validate([
            'to' => ['required', 'integer', Rule::exists(User::class, 'id')->where(fn ($q) => $q->whereIn('id', User::query()->sellers()->select('id'))), Rule::notIn([$user->id])],
        ]);
        $to = User::findOrFail($data['to']);
        $sales = Deal::where('sold_by', $user->id)->where('status', '!=', DealStatus::Cancelled)
            ->where(fn ($q) => $q->whereIn('status', DealStatus::open())->orWhereColumn('paid_total', '<', 'total'))
            ->get(['id', 'reference', 'sold_by']);
        if ($sales->isEmpty()) {
            return $this->failed($user->name.' has no open sale or due to hand over.');
        }

        DB::transaction(function () use ($sales, $user, $to) {
            foreach ($sales as $deal) {
                $deal->forceFill(['sold_by' => $to->id])->save();
                $deal->followUps()->make(['kind' => FollowUpKind::System, 'body' => "Handed over from {$user->name} to {$to->name}."])
                    ->forceFill(['user_id' => Auth::id()])->save();
            }
        });
        Activity::log('user.handover', "Handed {$sales->count()} sales of {$user->name} to {$to->name}", $user, label: $user->name);
        if ($to->isNot(Auth::user())) {
            $to->notify(new InstallNotice('sale', null, "{$sales->count()} ".str('sale')->plural($sales->count())." of {$user->name} are yours now.", 'Open sales and sales with due. From '.Auth::user()->name.'.'));
        }

        return $this->done("{$sales->count()} ".str('sale')->plural($sales->count())." handed to {$to->name}.");
    }

    /**
     * A removed account stays removed, and nobody changes the account (or the
     * password) of someone with more permissions than they have.
     */
    private function guardRank(User $user): void
    {
        abort_if($user->removed_at !== null, 404);
        abort_unless(Auth::user()->manages($user), 403);
    }

    public function profile()
    {
        return view('users.form', ['user' => Auth::user(), 'profile' => true]);
    }

    public function updateProfile(Request $request)
    {
        // Viewing as someone is for looking, not for changing their sign in.
        abort_if($request->session()->has(ImpersonationController::SESSION_KEY), 403);
        $user = Auth::user();
        $this->fill($user, $this->validated($request, $user, true), $request, true);

        return $this->done('Profile updated.');
    }

    protected function validated(Request $request, ?User $user = null, bool $profile = false): array
    {
        return $request->validate([
            // Two people with one name cannot be told apart in the engineer and seller lists.
            'name' => ['required', 'max:120', Rule::unique('users', 'name')->whereNull('removed_at')->ignore($user?->id)],
            'designation' => 'nullable|string|max:80',
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user?->id)],
            'phone' => 'nullable|max:40',
            'area' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:500',
            'emergency_contact' => 'nullable|string|max:60',
            'bkash_number' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'nid_number' => ['nullable', 'regex:/^\d{10,17}$/'],
            'joined_on' => 'nullable|date|before_or_equal:today',
            'role' => $profile ? 'nullable' : ['required', Rule::enum(Role::class)->only(Auth::user()->grantableRoles())],
            'job_status' => ['nullable', Rule::in(['working', 'left'])],
            'engineer_type' => ['nullable', Rule::enum(EngineerType::class)],
            'service_districts' => ['nullable', 'array', 'max:64'],
            'service_districts.*' => ['string', Rule::in(Districts::all())],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            // Email is the sign in: changing it, like the password, needs the current password.
            'current_password' => $profile
                ? [Rule::requiredIf(fn () => filled($request->input('password')) || $request->input('email') !== $user?->email), 'nullable', 'current_password']
                : 'nullable',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);
    }

    protected function fill(User $user, array $data, Request $request, bool $profile = false): void
    {
        $user->fill([
            'name' => $data['name'],
            'designation' => $profile ? $user->designation : ($data['designation'] ?? null),
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'area' => $data['area'] ?? null,
            'address' => $data['address'] ?? null,
            'emergency_contact' => $data['emergency_contact'] ?? null,
            'bkash_number' => $data['bkash_number'] ?? null,
            'joined_on' => $profile ? $user->joined_on : ($data['joined_on'] ?? null),
        ]);
        // The NID is never shown again, so a blank field keeps the stored number.
        if (filled($data['nid_number'] ?? null)) {
            $user->nid_number = $data['nid_number'];
        }
        if (! $profile) {
            $user->role = $data['role'];
            $left = $request->input('job_status') === 'left';
            if ($left && ! $user->left_on) {
                Activity::log('user.left', "{$user->name} left the job", $user->exists ? $user : null, label: $user->name);
            }
            $user->left_on = $left ? ($user->left_on ?? today()) : null;
            $user->is_active = ! $left && $request->boolean('is_active');
            // Only engineers have a type, and only freelancers keep a district list.
            $user->engineer_type = $data['role'] === Role::Engineer->value ? ($data['engineer_type'] ?? null) : null;
            $user->service_districts = $user->engineer_type === EngineerType::Freelance
                ? (array_values(array_unique($data['service_districts'] ?? [])) ?: null)
                : null;
        }
        if (! empty($data['password'])) {
            $user->password = $data['password'];
            // Signed in elsewhere with the old password: those sessions end (EnsureActive); this one carries on.
            $user->setRememberToken(Str::random(60));
            if ($user->is(Auth::user())) {
                request()->session()->put('pw_'.$user->id, substr(hash('sha256', (string) $user->password), 0, 16));
            }
        }
        if ($request->hasFile('avatar')) {
            Uploader::delete($user->avatar);
            $user->avatar = Uploader::store($request->file('avatar'), 'users');
        }
        $user->save();
        // The new remember token would end this device's sign in once the session runs out: hand it the new one.
        if (! empty($data['password']) && $user->is(Auth::user()) && ! request()->session()->has(ImpersonationController::SESSION_KEY)) {
            Auth::login($user, true);
        }
    }
}
