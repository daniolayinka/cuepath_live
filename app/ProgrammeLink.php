<?php

namespace App;

use App\Models\StudioState;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ProgrammeLink
{
    public static function address(StudioState $state): string
    {
        if (! $state->programme_alias || $state->alias_generation !== hash('sha256', $state->output_token)) {
            DB::transaction(function () use ($state) {
                $locked = StudioState::lockForUpdate()->findOrFail($state->id);
                $generation = hash('sha256', $locked->output_token);
                if (! $locked->programme_alias || $locked->alias_generation !== $generation) {
                    $email = User::findOrFail($locked->user_id)->email;
                    $prefix = substr(Str::slug(Str::beforeLast($email, '@')), 0, 80);
                    if ($prefix === '') {
                        $prefix = 'studio';
                    }
                    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
                    do {
                        $suffix = '';
                        for ($i = 0; $i < 6; $i++) {
                            $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                        }
                        $alias = $prefix.'-'.$suffix;
                    } while (DB::table('programme_link_names')->insertOrIgnore(['alias' => $alias]) === 0);
                    $locked->update(['programme_alias' => $alias, 'alias_generation' => $generation]);
                }
                $state->refresh();
            });
        }

        return route('programme.link', $state->programme_alias);
    }

    public static function closed(StudioState $state): bool
    {
        return $state->outputs_closed || (! $state->programme_stream_active && $state->outputs_until?->isPast());
    }

    public static function presence(StudioState $state): void
    {
        if (self::closed($state) || $state->outputs_until?->gt(now()->addMinutes(14)->addSeconds(45))) {
            return;
        }
        StudioState::whereKey($state->id)->where('outputs_closed', false)
            ->where(function ($query) {
                $query->whereNull('outputs_until')->orWhere('outputs_until', '>=', now())->orWhere('programme_stream_active', true);
            })->toBase()->update(['outputs_until' => now()->addMinutes(15)]);
    }

    public static function rendererUrl(StudioState $state, string $origin, array $options): string
    {
        return rtrim($origin, '/').URL::temporarySignedRoute('output', now()->addMinutes(5), ['token' => $state->output_token, ...$options], absolute: false);
    }

    public static function recording(StudioState $state): ?string
    {
        return Cache::get('programme-active-recording-'.$state->id);
    }

    public static function status(StudioState $state): array
    {
        return ['closed' => self::closed($state), 'has_live' => (bool) ($state->snapshot || $state->background || $state->ticker || ($state->logo_overlay['enabled'] ?? false)), 'stream' => $state->programme_stream_active ? $state->programme_stream['generation'] : null,
            'recording' => self::recording($state), 'operator' => $state->user_id];
    }
}
