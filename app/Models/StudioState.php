<?php

namespace App\Models;

use App\StudioAudioSettings;
use App\WorkspaceAccess;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StudioState extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $attributes = ['revision' => 0];

    protected $hidden = ['output_token', 'programme_stream'];

    protected function casts(): array
    {
        return ['outputs_until' => 'datetime', 'outputs_closed' => 'boolean', 'prepared_bible_editions' => 'array', 'programme_stream' => 'encrypted:array', 'logo_overlay' => 'array', 'audio' => 'array', 'companion_cursor' => 'array', 'ticker' => 'array', 'prepared_media' => 'array', 'snapshot' => 'array', 'background' => 'array', 'branding' => 'array', 'revision' => 'integer', 'fade_ms' => 'integer', 'reduced_motion' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $state): void {
            $state->outputs_until ??= now()->addMinutes(15);
        });
        static::saved(function (self $state): void {
            if ($state->wasChanged('background') && ($state->background['kind'] ?? null) !== 'live_input' && (($state->getRawOriginal('background') && str_contains($state->getRawOriginal('background'), 'live_input')) || $state->background === null)) {
                if (Schema::hasTable('studio_input_sessions')) {
                    StudioInputSession::where('studio_state_id', $state->id)->update(['live_input_id' => null]);
                }
            }
        });
    }

    public static function forUser(?User $user = null, bool $lock = false): self
    {
        $user ??= auth()->user();
        abort_unless($user && $user->is_active, 403);
        $state = static::where('user_id', $user->id)->first();
        if (! $state) {
            $legacy = $user->isOwner() ? static::whereNull('user_id')->where('id', 1)->first() : null;
            if ($legacy) {
                $legacy->update(['user_id' => $user->id]);
                $state = $legacy;
            } else {
                $branding = static::where('user_id', $user->workspaceId())->value('branding') ?? static::defaultBranding();
                $state = static::firstOrCreate(['user_id' => $user->id], ['output_token' => Str::random(64), 'branding' => $branding]);
            }
        }

        return $lock ? static::lockForUpdate()->findOrFail($state->id) : $state;
    }

    public static function worshipAppearance(User $user, array $config): array
    {
        $background = static::where('user_id', $user->workspaceId())->value('branding')['worship_background'] ?? null;
        if ($background !== null) {
            $config['background'] = $background;
        }

        return $config;
    }

    public function openOutputsForLive(): void
    {
        $this->outputs_closed = false;
        $this->output_closing_at = null;
        $this->outputs_until = now()->addMinutes(15);
    }

    public function livePayload(): array
    {
        $payload = $this->only('snapshot', 'logo_overlay', 'ticker', 'revision', 'fade_ms', 'reduced_motion');
        $payload['background'] = $this->mediaPayload($this->background);
        $payload['prepared_media'] = $this->mediaPayload($this->prepared_media);
        $payload['audio'] = app(StudioAudioSettings::class)->payload($this);

        return app(WorkspaceAccess::class)->filterOutput(User::find($this->user_id), $payload);
    }

    private function mediaPayload(?array $media): ?array
    {
        if (! $media) {
            return null;
        }
        if (($media['kind'] ?? null) === 'live_input') {
            $session = StudioInputSession::where('studio_state_id', $this->id)->where('generation', $media['input_generation'] ?? '')->first();
            $media['expires_at'] = $session?->lease_expires_at?->getTimestampMs();
            if (! $session?->lease_expires_at?->isFuture()) {
                $media['status'] = 'interrupted';
            }
        }
        if (($media['source'] ?? null) === 'r2') {
            $media['url'] = route('output.media', ['token' => $this->output_token, 'mediaAsset' => $media['id']]);
        }
        foreach ($media['metadata']['slides'] ?? [] as $index => $slide) {
            if (($slide['source'] ?? null) === 'r2') {
                $media['metadata']['slides'][$index]['url'] = route('output.media', ['token' => $this->output_token, 'mediaAsset' => $slide['id']]);
            }
        }

        if (($media['kind'] ?? null) === 'presentation') {
            foreach ($media['metadata']['assets'] ?? [] as $ref => $image) {
                $media['metadata']['assets'][$ref]['url'] = route('output.word-image', ['token' => $this->output_token, 'mediaAsset' => $media['id'], 'ref' => $ref]);
            }
        }

        return $media;
    }

    public static function defaultBranding(): array
    {
        return ['name' => 'CuePath', 'background' => '#0f2b6a', 'foreground' => '#FFFFFF', 'accent' => '#9db202', 'logo_id' => null];
    }
}
