<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Traits\UserTracking;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;
use Spatie\QueryBuilder\AllowedFilter;

class User extends Authenticatable
{
    // The User model requires these traits
    use HasApiTokens, HasRoles, LogsActivity, UserTracking;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'designation',
        'supplier_id',
        'default_warehouse_id',
        'email',
        'password',
        'is_super_admin',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName) => "User has been {$eventName}");
    }

    /**
     * Get the user's initials.
     */
    public function initials(): string
    {
        return collect(explode(' ', $this->name))
            ->map(fn ($segment) => mb_substr($segment, 0, 1))
            ->join('');
    }

    /**
     * Super admins and the "admin" role are not tied to one company.
     */
    public function isTicketAdmin(): bool
    {
        return $this->is_super_admin === 'Yes' || $this->hasRole(['super-admin', 'admin']);
    }

    /**
     * Whether the user may work with every supplier's data; anyone else only sees their own company.
     */
    public function hasAllSupplierAccess(): bool
    {
        return $this->isTicketAdmin();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * The warehouse picked for this user on new GRNs and GRN imports.
     */
    public function defaultWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'default_warehouse_id');
    }

    public static function getAllowedFilters(): array
    {
        return [
            'name',
            'email',
            'designation',
            AllowedFilter::exact('supplier_id'),
            'is_super_admin',
            'is_active',
            AllowedFilter::scope('role'),
            'created_at',
            // One box for the list page: name, email or designation.
            AllowedFilter::callback('search', function ($query, $value): void {
                $value = trim((string) $value);
                if ($value === '') {
                    return;
                }
                // LOWER() keeps the match case-insensitive on MySQL and PostgreSQL alike.
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($value)).'%';
                $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(designation) LIKE ?', [$like]));
            }),
            // access=none: can sign in but has no role, no permission and is not a super admin.
            AllowedFilter::callback('access', function ($query, $value): void {
                if ($value === 'none') {
                    $query->doesntHave('roles')->doesntHave('permissions')->where('is_super_admin', '!=', 'Yes');
                }
            }),
        ];
    }

    public static function getAllowedSorts(): array
    {
        return [
            'name',
            'email',
            'designation',
            'created_at',
        ];
    }

    public static function getAllowedIncludes(): array
    {
        return [
            'roles',
            'permissions',
            'supplier',
        ];
    }
}
