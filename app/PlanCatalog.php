<?php

namespace App;

use Illuminate\Support\Facades\DB;

class PlanCatalog
{
    public const FEATURES = ['song', 'lower_third', 'excerpt', 'ticker', 'video', 'file', 'transcribe', 'team', 'companion', 'branding'];

    /** @return array<string, mixed> */
    public function find(string $slug = 'paid'): array
    {
        $record = DB::table('billing_plans')->where('slug', $slug)->first();
        if ($record) {
            return [...(array) $record, 'monthly_amount' => (int) $record->monthly_amount, 'annual_amount' => (int) $record->annual_amount,
                'storage_bytes' => (int) $record->storage_bytes, 'additional_members' => (int) $record->additional_members,
                'active' => (bool) $record->active, 'public' => (bool) $record->public, 'version' => (int) $record->version,
                'features' => array_values(array_diff(json_decode($record->features, true, flags: JSON_THROW_ON_ERROR), ['bible']))];
        }
        abort_unless($slug === 'paid', 422, 'This plan is unavailable.');

        return ['slug' => 'paid', 'name' => 'CuePath Studio', 'monthly_amount' => (int) config('billing.prices.monthly'),
            'annual_amount' => (int) config('billing.prices.annual'), 'storage_bytes' => (int) config('billing.storage_bytes'),
            'additional_members' => (int) config('billing.additional_members'), 'features' => self::FEATURES,
            'active' => true, 'public' => true, 'version' => 0];
    }

    /** @return array<int, array<string, mixed>> */
    public function all(bool $publicOnly = false): array
    {
        $slugs = DB::table('billing_plans')->pluck('slug')->all();
        $slugs = array_unique(['paid', ...$slugs]);
        $plans = array_map(fn (string $slug): array => $this->find($slug), $slugs);

        return array_values(array_filter($plans, fn (array $plan): bool => ! $publicOnly || ($plan['active'] && $plan['public'])));
    }

    /** @return array{monthly:int, annual:int} */
    public function prices(string $slug = 'paid'): array
    {
        $plan = $this->find($slug);

        return ['monthly' => $plan['monthly_amount'], 'annual' => $plan['annual_amount']];
    }

    public function kobo(string|int|float $amount): int
    {
        $parts = explode('.', (string) $amount, 2);

        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
    }
}
