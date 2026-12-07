<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class StudioState extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $hidden = ['output_token'];

    protected function casts(): array
    {
        return ['ticker' => 'array', 'prepared_media' => 'array', 'snapshot' => 'array', 'background' => 'array', 'branding' => 'array', 'revision' => 'integer', 'fade_ms' => 'integer', 'reduced_motion' => 'boolean'];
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

    public function livePayload(): array
    {
        $payload = $this->only('snapshot', 'ticker', 'revision', 'fade_ms', 'reduced_motion');
        $payload['background'] = $this->mediaPayload($this->background);
        $payload['prepared_media'] = $this->mediaPayload($this->prepared_media);

        return $payload;
    }

    private function mediaPayload(?array $media): ?array
    {
        if (! $media) {
            return null;
        }
        if (($media['source'] ?? null) === 'r2') {
            $media['url'] = route('output.media', ['token' => $this->output_token, 'mediaAsset' => $media['id']]);
        }
        foreach ($media['metadata']['slides'] ?? [] as $index => $slide) {
            if ($slide['source'] === 'r2') {
                $media['metadata']['slides'][$index]['url'] = route('output.media', ['token' => $this->output_token, 'mediaAsset' => $slide['id']]);
            }
        }

        return $media;
    }

    public static function defaultBranding(): array
    {
        return ['name' => 'NewTribes Assembly', 'background' => '#172239', 'foreground' => '#FFFFFF', 'accent' => '#B89A5A', 'logo_id' => null];
    }
}
