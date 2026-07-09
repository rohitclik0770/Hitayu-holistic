<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string|null $img
 * @property string $name
 * @property string $email
 * @property string|null $password
 * @property string|null $remember_token
 * @property int|null $reporting_manager_id
 * @property int|null $failed_login_count
 * @property Carbon|null $locked_until
 * @property bool $is_active
 * @property int|null $deleted_by
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'img',
        'password',
        'reporting_manager_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
            'failed_login_count' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'reporting_manager_id');
    }

    /**
     * Walks reporting_manager_id upward from this user to the top of the
     * hierarchy (direct manager, their manager, and so on). Guards against a
     * cyclical reporting chain so a bad data entry can't loop forever.
     *
     * @return Collection<int, User>
     */
    public function managerChain(): Collection
    {
        $chain = collect();
        $seen = collect([$this->id]);
        $current = $this->reportingManager;

        while ($current instanceof self && ! $seen->contains($current->id)) {
            $chain->push($current);
            $seen->push($current->id);
            $current = $current->reportingManager;
        }

        return $chain;
    }

    /**
     * @return HasMany<UserPermission, $this>
     */
    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermission::class);
    }

    /**
     * @return HasMany<DeviceToken, $this>
     */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /**
     * @return HasOne<IvrAgentProfile, $this>
     */
    public function ivrAgentProfile(): HasOne
    {
        return $this->hasOne(IvrAgentProfile::class);
    }

    /**
     * @return HasOne<SupportStaff, $this>
     */
    public function supportStaffProfile(): HasOne
    {
        return $this->hasOne(SupportStaff::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function assignedOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'assigned_to');
    }

    /**
     * @return HasMany<OrderAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(OrderAssignment::class, 'assigned_to');
    }
}
