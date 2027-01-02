<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'youtube_connection', 'google_photo_url', 'profile_photo_path'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected $attributes = ['is_active' => true, 'staff_access_version' => 0];

    public function profilePhotoUrl(): ?string
    {
        return $this->profile_photo_path
            ? route('profile.photo', ['v' => basename($this->profile_photo_path)], absolute: false)
            : $this->google_photo_url;
    }

    public function workspaceId(): int
    {
        return $this->account_owner_id ?? $this->id;
    }

    public function isOwner(): bool
    {
        return $this->account_owner_id === null;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'onboarding_required' => 'boolean',
            'studio_live_until' => 'datetime',
            'trial_eligible' => 'boolean',
            'trial_started_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'paid_until' => 'datetime',
            'account_owner_id' => 'integer',
            'password' => 'hashed',
            'youtube_connection' => 'encrypted:array',
            'staff_access_version' => 'integer',
            'session_version' => 'integer',
            'management_version' => 'integer',
            'complimentary_until' => 'datetime',
            'marketing_opt_in' => 'boolean',
            'marketing_opt_in_at' => 'datetime',
            'customer_tags' => 'array',
        ];
    }
}
