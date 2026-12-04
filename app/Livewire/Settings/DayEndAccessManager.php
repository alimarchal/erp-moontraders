<?php

namespace App\Livewire\Settings;

use App\Models\Supplier;
use App\Models\User;
use App\Support\DayEnd\DayEndAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Spatie\Permission\PermissionRegistrar;

/**
 * The Access section of Settings → Day-end run (super admins only): which user may press which
 * button, and for which companies. Writes the user's own (direct) day-end permissions and their
 * ticked companies; permissions a user has through a role are shown, not changed here.
 */
class DayEndAccessManager extends Component
{
    /** User being given access, or null when the form is closed. */
    public ?string $userId = null;

    public bool $formOpen = false;

    /** @var list<string> */
    public array $permissions = [];

    /** @var list<string> */
    public array $supplierIds = [];

    public function mount(): void
    {
        $this->authorize('manage-day-end-access');
    }

    /**
     * Users who can use the page in any way, other than super admins.
     *
     * @return Collection<int, array{user: User, direct: list<string>, via_roles: list<string>, companies: Collection<int, string>}>
     */
    #[Computed]
    public function grants(): Collection
    {
        $names = array_keys(DayEndAccess::PERMISSIONS);
        $withCompanies = DB::table('day_end_user_suppliers')->pluck('user_id');

        return User::query()
            ->where('is_super_admin', '!=', 'Yes')
            ->whereDoesntHave('roles', fn ($query) => $query->where('name', 'super-admin'))
            ->where(fn ($query) => $query
                ->whereHas('permissions', fn ($q) => $q->whereIn('name', $names))
                ->orWhereHas('roles.permissions', fn ($q) => $q->whereIn('name', $names))
                ->orWhereIn('id', $withCompanies))
            ->with(['supplier', 'permissions', 'roles.permissions'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'user' => $user,
                'direct' => $user->permissions->pluck('name')->intersect($names)->values()->all(),
                'via_roles' => $user->roles->flatMap->permissions->pluck('name')->intersect($names)->unique()->values()->all(),
                'companies' => Supplier::whereKey(DayEndAccess::allowedSupplierIds($user) ?? [])->orderBy('supplier_name')->pluck('supplier_name'),
            ]);
    }

    /**
     * @return Collection<int|string, string>
     */
    #[Computed]
    public function suppliers(): Collection
    {
        return Supplier::query()->orderBy('supplier_name')->pluck('supplier_name', 'id');
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::query()->where('is_active', 'Yes')->where('is_super_admin', '!=', 'Yes')->with('supplier')->orderBy('name')->get();
    }

    public function render(): View
    {
        return view('livewire.settings.day-end-access-manager', [
            'definitions' => DayEndAccess::PERMISSIONS,
            'editingUser' => filled($this->userId) ? User::with('supplier')->find($this->userId) : null,
        ]);
    }

    public function open(?int $userId = null): void
    {
        $this->authorize('manage-day-end-access');

        $user = $userId ? User::findOrFail($userId) : null;

        $this->userId = $user ? (string) $user->id : null;
        $this->permissions = $user ? $user->permissions->pluck('name')->intersect(array_keys(DayEndAccess::PERMISSIONS))->values()->all() : ['day-end-view', 'day-end-run'];
        $this->supplierIds = $user ? array_map('strval', DayEndAccess::tickedSupplierIds($user)) : [];
        $this->formOpen = true;
        $this->resetValidation();
    }

    /**
     * Picking another user in the form loads what that user has.
     */
    public function updatedUserId(?string $userId): void
    {
        $user = filled($userId) ? User::find($userId) : null;

        if ($user) {
            $this->permissions = $user->permissions->pluck('name')->intersect(array_keys(DayEndAccess::PERMISSIONS))->values()->all() ?: ['day-end-view', 'day-end-run'];
            $this->supplierIds = array_map('strval', DayEndAccess::tickedSupplierIds($user));
        }
    }

    public function selectAllCompanies(bool $all): void
    {
        $this->supplierIds = $all ? $this->suppliers->keys()->map(fn ($id) => (string) $id)->all() : [];
    }

    public function save(): void
    {
        $this->authorize('manage-day-end-access');

        $this->validate([
            'userId' => ['required', Rule::exists('users', 'id')],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(array_keys(DayEndAccess::PERMISSIONS))],
            'supplierIds' => ['array'],
            'supplierIds.*' => [Rule::exists('suppliers', 'id')],
        ], [], ['userId' => 'user']);

        $user = User::findOrFail($this->userId);
        $chosen = collect($this->permissions);

        // Every other button needs the page itself.
        if ($chosen->isNotEmpty()) {
            $chosen->push('day-end-view');
        }

        $this->syncPermissions($user, $chosen->unique()->values()->all());
        DayEndAccess::syncSuppliers($user, $chosen->contains('day-end-all-companies') ? [] : array_map('intval', $this->supplierIds));

        $this->formOpen = false;
        unset($this->grants);
        session()->flash('access-saved', "Day-end access saved for {$user->name}.");
    }

    public function remove(int $userId): void
    {
        $this->authorize('manage-day-end-access');

        $user = User::findOrFail($userId);
        $this->syncPermissions($user, []);
        DayEndAccess::syncSuppliers($user, []);

        unset($this->grants);
        session()->flash('access-saved', "Day-end access taken away from {$user->name}.");
    }

    public function close(): void
    {
        $this->formOpen = false;
    }

    /**
     * Give exactly these day-end permissions directly, leaving every other permission alone.
     *
     * @param  list<string>  $names
     */
    private function syncPermissions(User $user, array $names): void
    {
        $all = array_keys(DayEndAccess::PERMISSIONS);
        $user->revokePermissionTo(array_values(array_intersect($user->permissions->pluck('name')->all(), array_diff($all, $names))));

        if ($names !== []) {
            $user->givePermissionTo($names);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
